<?php

namespace App\Http\Controllers;

use App\Helpers\PinHelper;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Electricity\FlutterwaveElectricity;
use App\Services\Electricity\ElectricityPricing;
use App\Services\Electricity\ElectricityPurchaseService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ElectricityController extends Controller
{
    public function __construct(
        private FlutterwaveElectricity $api,
        private ElectricityPricing $pricing,
        private ElectricityPurchaseService $purchases,
    ) {
    }

    public function showElectricityPlans()
    {
        return view('users.electricity', [
            'plans'  => $this->pricedPlans(),
            'wallet' => Wallet::where('user_id', auth()->id())->first(),
        ]);
    }

    public function getPackages(Request $request)
    {
        $request->validate(['electricCompany' => 'required|string|max:10']);

        $company = collect($this->pricedPlans())->firstWhere('code', $request->electricCompany);

        return response()->json([
            'status'   => (bool) $company,
            'packages' => $company['products'] ?? [],
            'message'  => $company ? 'Packages retrieved' : 'No packages found for this provider.',
        ]);
    }

    public function verifyElectricityMeter(Request $request)
    {
        $data = $request->validate([
            'electricCompany' => 'required|string|max:20',
            'meterNo'         => ['required', 'string', 'regex:/^[A-Za-z0-9-]{5,30}$/'],
            'meterType'       => 'required|string|max:40',
        ]);

        if (!$found = $this->api->find($data['electricCompany'], $data['meterType'])) {
            return $this->fail('Please choose a valid electricity company and meter type.');
        }

        $check = $this->api->verifyMeter($found['product'], $data['meterNo']);

        if ($check['ok']) {
            return response()->json([
                'status'        => true,
                'message'       => 'Verification successful',
                'customer_name' => $check['name'],
                'meter_number'  => $data['meterNo'],
            ]);
        }

        return response()->json([
            'status'  => false,
            'message' => $check['invalid']
                ? 'Invalid meter number. Please check the number, company and meter type.'
                : 'We could not verify the meter right now. Please try again shortly.',
        ], $check['invalid'] ? 400 : 503);
    }

    public function purchase(Request $request)
    {
        $data = $request->validate([
            'electricCompany' => 'required|string|max:20',
            'package'         => 'required|string|max:40',
            'meterNumber'     => ['required', 'string', 'regex:/^[A-Za-z0-9-]{5,30}$/'],
            'phoneNo'         => ['required', 'string', 'regex:/^0\d{10}$/'],
            'amount'          => ['required', 'numeric', 'decimal:0,2'],
            'client_token'    => 'required|uuid',
            'pin'             => 'required|digits:4',
        ], [
            'phoneNo.regex' => 'Please enter a valid 11-digit phone number starting with 0.',
        ]);

        try {
            PinHelper::verifyPin($data['pin']);
        } catch (ValidationException $e) {
            return $this->fail($e->validator->errors()->first('pin'), 400);
        }

        // A repeated submission shows the first order; it is never sent twice.
        $existing = Transaction::where('reference', $this->purchases->reference($request->user(), $data['client_token']))->first();
        if ($existing) {
            return $this->result($existing);
        }

        if (!$this->serviceAvailable()) {
            return $this->fail('Electricity is temporarily unavailable. Please try again shortly.', 503);
        }

        if (!$found = $this->api->find($data['electricCompany'], $data['package'])) {
            return $this->fail('Please choose a valid electricity company and meter type.');
        }

        ['company' => $company, 'product' => $product] = $found;

        // "amount" is what the customer pays. Our charge is inside it.
        $total = round((float) $data['amount'], 2);
        $percent = $this->pricing->percentFor($company['code'], $product['type']);
        $limits = $this->pricing->priceLimits($product['min'], $product['max'], $percent);

        if ($total < $limits['min'] || $total > $limits['max']) {
            return $this->amountError($limits);
        }

        ['meter' => $meterAmount, 'fee' => $fee] = $this->pricing->split($total, $percent);

        // Check the meter again before taking any money.
        $check = $this->api->verifyMeter($product, $data['meterNumber']);

        if (!$check['ok']) {
            return $check['invalid']
                ? $this->fail('Invalid meter number. Please check the number, company and meter type.')
                : $this->fail('We could not verify the meter right now. Please try again shortly.', 503);
        }

        if (($check['min'] > 0 && $meterAmount < $check['min']) || ($check['max'] > 0 && $meterAmount > $check['max'])) {
            return $this->amountError($this->pricing->priceLimits(
                $check['min'] > 0 ? $check['min'] : $product['min'],
                $check['max'] > 0 ? $check['max'] : $product['max'],
                $percent
            ));
        }

        $transaction = $this->purchases->purchase($request->user(), [
            'token'        => $data['client_token'],
            'company_name' => $company['name'],
            'product'      => $product,
            'meter'        => $data['meterNumber'],
            'phone'        => $data['phoneNo'],
            'amount'       => $meterAmount,
            'fee'          => $fee,
            'percent'      => $percent,
        ]);

        if (!$transaction) {
            $balance = (float) (Wallet::where('user_id', auth()->id())->value('balance') ?? 0);

            return $this->fail('Insufficient wallet balance. You need ₦' . number_format($total, 2) . ', you have ₦' . number_format($balance, 2) . '.');
        }

        return $this->result($transaction);
    }

    private function amountError(array $limits)
    {
        return $this->fail('Amount must be between ₦' . number_format($limits['min']) . ' and ₦' . number_format($limits['max']) . '.');
    }

    public function purchaseStatus(string $reference)
    {
        $transaction = Transaction::where('reference', $reference)
            ->where('user_id', auth()->id())
            ->where('type', 'electricity')
            ->first();

        return $transaction
            ? $this->result($this->purchases->reconcile($transaction))
            : $this->fail('Electricity purchase was not found.', 404);
    }

    public function renderSuccessPartial(Request $request)
    {
        $data = $request->validate([
            'title'   => 'required|string|max:255',
            'message' => 'required|string|max:1000',
            'details' => 'sometimes|array',
        ]);

        return view('partials.success', [
            'title'   => $data['title'],
            'message' => $data['message'],
            'details' => $data['details'] ?? [],
        ])->render();
    }

    /** The catalogue as customers see it: limits include our charge, and nothing about the supplier is sent. */
    private function pricedPlans(): array
    {
        $rates = $this->pricing->rates();

        return array_map(fn (array $company) => [
            'code'     => $company['code'],
            'name'     => $company['name'],
            'products' => array_map(fn (array $product) => ['id' => $product['id'], 'type' => $product['type']]
                + $this->pricing->priceLimits(
                    $product['min'],
                    $product['max'],
                    $this->pricing->percentFor($company['code'], $product['type'], $rates)
                ), $company['products']),
        ], $this->api->catalog());
    }

    private function serviceAvailable(): bool
    {
        if (!$this->api->configured() || !Service::where('slug', 'electricity')->value('is_active')) {
            return false;
        }

        $provider = $this->pricing->existingProvider();

        return !$provider || $provider->status !== 'inactive';
    }

    private function result(Transaction $transaction)
    {
        $details = $this->purchases->details($transaction);
        $balance = (float) (Wallet::where('user_id', $transaction->user_id)->value('balance') ?? 0);
        $failed = $transaction->status === 'failed';

        $message = match ($transaction->status) {
            'success' => $this->successMessage($details),
            'failed'  => 'The purchase could not be completed. Your money has been returned to your wallet.',
            default   => 'Your order is being processed. Check your transaction history for the token.',
        };

        return response()->json([
            'status'  => !$failed,
            'state'   => $transaction->status,
            'message' => $message,
            'data'    => [
                'transaction_id' => $transaction->reference,
                'order_id'       => '',
                'token'          => $details['token'] ?? '',
                'meter_number'   => $transaction->recipient,
                'amount'         => (float) $transaction->amount,
                'new_balance'    => $balance,
            ],
        ], $failed ? 400 : 200);
    }

    private function successMessage(array $details): string
    {
        return ($details['meter_type'] ?? '') === 'Prepaid' && empty($details['token'])
            ? 'Electricity purchase successful. Your token will appear in your transaction history shortly.'
            : 'Electricity purchase successful.';
    }

    private function fail(string $message, int $status = 400)
    {
        return response()->json(['status' => false, 'state' => 'failed', 'message' => $message], $status);
    }
}
