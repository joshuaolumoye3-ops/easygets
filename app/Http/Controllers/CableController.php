<?php

namespace App\Http\Controllers;

use App\Helpers\PinHelper;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Services\FlutterwaveCableCatalog;
use App\Services\FlutterwaveCablePurchaseService;

class CableController extends Controller
{
    public function purchase(Request $request, FlutterwaveCablePurchaseService $purchases)
    {
        $validated = $request->validate([
            'network' => ['required', 'string', 'in:dstv,gotv,startimes,showmax'],
            'package' => ['required', 'string', 'max:70', 'regex:/^BIL[0-9]+_[A-Za-z0-9_-]+$/'],
            'smartcardNumber' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'phoneNumber' => ['required', 'string', 'regex:/^0\d{10}$/'],
            'pin' => ['required', 'digits:4'],
            'client_token' => ['required', 'uuid'],
            'use_referral_balance' => ['sometimes', 'boolean'],
        ]);

        try {
            PinHelper::verifyPin($validated['pin']);
        } catch (ValidationException $exception) {
            return response()->json([
                'status' => false,
                'success' => false,
                'status_code' => 'failed',
                'message' => $exception->validator->errors()->first('pin') ?? 'Invalid PIN.',
                'error_type' => 'pin_validation',
            ], 422);
        }

        $result = $purchases->purchase(
            $request->user(),
            $validated['network'],
            $validated['package'],
            $validated['smartcardNumber'],
            $validated['phoneNumber'],
            (bool) ($validated['use_referral_balance'] ?? false),
            $validated['client_token']
        );

        return response()->json([
            'status' => $result['success'],
            'success' => $result['success'],
            'status_code' => $result['status'],
            'message' => $result['message'],
            'data' => $result['data'],
        ], $result['http']);
    }

    public function purchaseStatus(Request $request, string $reference, FlutterwaveCablePurchaseService $purchases)
    {
        if (!preg_match('/^CABLE_' . (int) $request->user()->id . '_[a-f0-9]{32}$/D', $reference)) {
            return response()->json([
                'status' => false,
                'success' => false,
                'status_code' => 'not_found',
                'message' => 'Cable purchase was not found.',
            ], 404);
        }

        $result = $purchases->sync($request->user(), $reference);

        return response()->json([
            'status' => $result['success'],
            'success' => $result['success'],
            'status_code' => $result['status'],
            'message' => $result['message'],
            'data' => $result['data'],
        ], $result['http']);
    }

    public function showCableTV(FlutterwaveCableCatalog $catalog)
    {
        $catalogResult = $catalog->plans();
        // The live service is "cabletv"; "cable" is kept for databases seeded that way.
        $service = \App\Models\Service::whereIn('slug', ['cabletv', 'cable'])->orderByDesc('slug')->first();
        $provider = $service
            ? Provider::firstOrCreate(
                ['api_identifier' => 'flutterwave-cable'],
                ['service_id' => $service->id, 'name' => 'Flutterwave Cable TV']
            )
            : null;

        if ($catalogResult['ok'] && $provider) {
            foreach ($catalogResult['plans'] as $plan) {
                $product = Product::firstOrNew([
                    'provider_id' => $provider->id,
                    'product_code' => $plan['product_code'],
                ]);

                if (!$product->exists) {
                    $product->fill([
                        'product_sno' => $plan['biller_code'],
                        'product_id' => $plan['item_code'],
                        'name' => $plan['name'],
                        'category' => strtoupper($plan['provider']),
                        'api_price' => $plan['api_price'],
                        'client_price' => $plan['api_price'],
                        'is_active' => true,
                    ])->save();
                } else {
                    $product->fill([
                        'product_sno' => $plan['biller_code'],
                        'product_id' => $plan['item_code'],
                        'name' => $plan['name'],
                        'category' => strtoupper($plan['provider']),
                        'api_price' => $plan['api_price'],
                    ]);

                    // Keep the same margin when the cost changes, so we never sell below cost.
                    if ($product->client_price === null) {
                        $product->client_price = $plan['api_price'];
                    } elseif ($product->isDirty('api_price')) {
                        $margin = max(0, (float) $product->client_price - (float) $product->getOriginal('api_price'));
                        $product->client_price = round($plan['api_price'] + $margin, 2);
                    }
                    if ($product->isDirty()) {
                        $product->save();
                    }
                }
            }
        }

        $products = $provider
            ? Product::where('provider_id', $provider->id)->where('is_active', true)->get()->keyBy('product_code')
            : collect();

        $structured = [];
        if ($catalogResult['ok']) {
            foreach ($catalogResult['plans'] as $plan) {
                $product = $products->get($plan['product_code']);
                if (!$product || (float) $product->client_price <= 0) {
                    continue;
                }

                $providerName = match ($plan['provider']) {
                    'dstv' => 'DStv',
                    'gotv' => 'GOtv',
                    'startimes' => 'Startimes',
                    'showmax' => 'Showmax',
                    default => ucfirst($plan['provider']),
                };

                $structured[$providerName] ??= [['ID' => $plan['provider'], 'PRODUCT' => []]];
                $structured[$providerName][0]['PRODUCT'][] = [
                    'PACKAGE_ID' => $plan['product_code'],
                    'PACKAGE_NAME' => $plan['name'],
                    'PACKAGE_AMOUNT' => (float) $product->client_price,
                ];
            }
        }

        return view('users.cabletv', [
            'plans' => $structured,
            'wallet' => Wallet::where('user_id', auth()->id())->first(),
            'catalogUnavailable' => !$catalogResult['ok'],
        ]);
    }

    public function verifySmartcard(Request $request, FlutterwaveCablePurchaseService $purchases)
    {
        $validated = $request->validate([
            'smartCardNo' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'package' => ['required', 'string', 'max:70', 'regex:/^BIL[0-9]+_[A-Za-z0-9_-]+$/'],
        ]);

        $result = $purchases->validateCustomer($validated['package'], $validated['smartCardNo']);

        return response()->json([
            'status' => $result['ok'],
            'message' => $result['message'],
            'customer_name' => $result['customer_name'],
        ], $result['ok'] ? 200 : 422);
    }
}