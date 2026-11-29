<?php

namespace App\Http\Controllers;

use App\Helpers\DemmyPayHelper;
use App\Helpers\PinHelper;
use App\Helpers\ReferralBalanceHelper;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\FlutterwaveAirtimePurchaseService;

class AirtimeController extends Controller
{
    public function show()
    {
        $wallet = Wallet::where('user_id', auth()->id())->first();
        return view('users.airtime', compact('wallet'));
    }

    public function recharge(Request $request, FlutterwaveAirtimePurchaseService $purchases)
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:50', 'max:50000'],
            'network' => ['required', 'string', 'in:01,02,03,04'],
            'recipient' => ['required', 'string', 'regex:/^(?:0[789][01][0-9]{8}|\+?234[789][01][0-9]{8})$/'],
            'pin' => ['required', 'digits:4'],
            'client_token' => ['required', 'uuid'],
            'use_referral_balance' => ['sometimes', 'boolean'],
        ]);

        try {
            PinHelper::verifyPin($validated['pin']);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'status' => 'failed',
                'message' => $exception->validator->errors()->first('pin') ?? 'Invalid PIN. Please try again.',
                'error_type' => 'pin_validation',
            ], 422);
        }

        $result = $purchases->purchase(
            $request->user(),
            $validated['network'],
            $validated['recipient'],
            round((float) $validated['amount'], 2),
            (bool) ($validated['use_referral_balance'] ?? false),
            $validated['client_token']
        );

        return response()->json($result, $result['http']);
    }

    public function purchaseStatus(Request $request, string $reference, FlutterwaveAirtimePurchaseService $purchases)
    {
        if (!preg_match('/^AIRTIME_' . (int) $request->user()->id . '_[a-f0-9]{32}$/D', $reference)) {
            return response()->json([
                'success' => false,
                'status' => 'not_found',
                'message' => 'Airtime purchase was not found.',
            ], 404);
        }

        $result = $purchases->sync($request->user(), $reference);
        return response()->json($result, $result['http']);
    }

    private function rechargeOld(Request $request)
    {
        $validated = $request->validate([
            'amount'    => 'required|numeric|min:50|max:50000',
            'network'   => 'required|string|in:mtn,glo,airtel,9mobile',
            'recipient' => 'required|string|min:8|max:15',
            'pin'       => 'required|string|size:4',
        ]);

        try {
            // ── Verify PIN ────────────────────────────────────────────────────
            PinHelper::verifyPin($validated['pin']);

            $amount    = (float) $validated['amount'];
            $network   = strtolower($validated['network']);
            $recipient = DemmyPayHelper::normalizeNigerianPhone($validated['recipient']);
            if (!$recipient) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid recipient phone number.',
                ], 400);
            }

            // ── Legacy provider API call ───────────────────────────────────────
            $response = DemmyPayHelper::legacyBuyAirtime($network, $amount, $recipient);

            $apiSuccess = DemmyPayHelper::isSuccessful($response);

            // ── Save transaction record ───────────────────────────────────────
            $transaction = Transaction::create([
                'reference'          => $response['reference'] ?? null,
                'user_id'            => Auth::id(),
                'type'               => 'airtime',
                'channel'            => 'Legacy',
                'provider'           => $network,
                'phone'              => $recipient,
                'amount'             => $amount,
                'status'             => $apiSuccess ? 'success' : 'failed',
                'response'           => json_encode($response),
            ]);

            if ($apiSuccess) {
                // ── Deduct from wallet ───────────────────────────────────────────
                $wallet = Wallet::where('user_id', Auth::id())->first();
                $wallet->decrement('balance', $amount);

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Airtime recharge successful!',
                    'data'    => [
                        'transaction_reference' => $transaction->reference,
                        'recipient'             => $recipient,
                        'amount'                => $amount,
                        'formatted_amount'      => '₦' . number_format($amount, 2),
                        'new_balance'           => $wallet->balance,
                        'formatted_balance'     => '₦' . number_format($wallet->balance, 2),
                    ],
                    'transaction_id' => $transaction->id,
                ]);
            }

            // ── API failed — do not deduct ────────────────────────────────────
            DB::rollBack();

            $errorMessage = $response['detail']
                ?? $response['message']
                ?? $response['error']
                ?? 'Airtime purchase failed. Your funds were not deducted.';

            return response()->json([
                'success'           => false,
                'message'           => $errorMessage,
                'error_code'        => $response['status'] ?? 'unknown',
                'provider_response' => $response,
            ], 400);

        } catch (ValidationException $e) {
            DB::rollBack();

            $pinError = $e->validator->errors()->first('pin');
            if ($pinError) {
                return response()->json([
                    'success'    => false,
                    'message'    => $pinError,
                    'error_type' => 'pin_validation',
                ], 422);
            }

            return response()->json([
                'success'    => false,
                'message'    => 'Validation failed. Please check your input.',
                'error_type' => 'validation',
            ], 422);

        } catch (\Exception $e) {
            DB::rollBack();

            \Log::error('Legacy airtime purchase error', [
                'user_id'   => auth()->id(),
                'error'     => $e->getMessage(),
                'file'      => $e->getFile(),
                'line'      => $e->getLine(),
            ]);

            return response()->json([
                'success'    => false,
                'message'    => 'An error occurred while processing your request. Your funds were not deducted.',
                'error_type' => 'system_error',
            ], 500);
        }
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
}