<?php

namespace App\Services;

use App\Helpers\DemmyPayHelper;
use App\Helpers\ReferralBalanceHelper;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FlutterwaveCablePurchaseService
{
    public function __construct(
        private FlutterwaveClient $flutterwave,
        private FlutterwaveCableCatalog $catalog
    ) {}

    public function validateCustomer(string $productCode, string $smartcard): array
    {
        $smartcard = trim($smartcard);
        if ($smartcard === '' || strlen($smartcard) > 64 || ! preg_match('/^[A-Za-z0-9_-]+$/D', $smartcard)) {
            return ['ok' => false, 'message' => 'Invalid smartcard/IUC number.', 'customer_name' => null];
        }

        $plan = $this->catalog->findPlan($productCode);
        if (! $plan) {
            return ['ok' => false, 'message' => 'The selected cable package is unavailable.', 'customer_name' => null];
        }

        $validated = $this->flutterwave->validateBillCustomer($plan['item_code'], $smartcard, $plan['biller_code']);
        if (! $validated['ok'] || ! is_array($validated['data'])) {
            Log::warning('Cable smartcard check refused', [
                'item_code' => $plan['item_code'],
                'http' => $validated['http'],
                'message' => $validated['message'],
            ]);

            return ['ok' => false, 'message' => 'We could not verify this smartcard/IUC number.', 'customer_name' => null];
        }

        $data = $validated['data'];
        $customerName = trim((string) ($data['name'] ?? $data['customer_name'] ?? ''));
        $responseCode = strtoupper((string) ($data['response_code'] ?? ''));
        $valid = $customerName !== ''
            && ! str_contains(strtoupper($customerName), 'INVALID')
            && ($responseCode === '' || $responseCode === '00');

        return [
            'ok' => $valid,
            'message' => $valid ? 'Verification successful.' : 'Invalid smartcard/IUC number.',
            'customer_name' => $valid ? $customerName : null,
        ];
    }

    public function purchase(
        User $user,
        string $provider,
        string $productCode,
        string $smartcard,
        string $phone,
        bool $useReferral,
        string $clientToken
    ): array {
        $provider = strtolower(trim($provider));
        $smartcard = trim($smartcard);
        if ($smartcard === '' || strlen($smartcard) > 64 || ! preg_match('/^[A-Za-z0-9_-]+$/D', $smartcard)) {
            return $this->result(false, 'failed', 'Invalid smartcard/IUC number.', 422);
        }

        $recipient = DemmyPayHelper::normalizeNigerianPhone($phone);
        if (! $recipient) {
            return $this->result(false, 'failed', 'Please enter a valid Nigerian phone number.', 422);
        }

        if (strlen($clientToken) !== 36 || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $clientToken)) {
            return $this->result(false, 'failed', 'Invalid purchase request token.', 422);
        }

        $plan = $this->catalog->findPlan($productCode);
        if (! $plan || $plan['provider'] !== $provider) {
            return $this->result(false, 'failed', 'The selected cable package is unavailable for that provider.', 422);
        }

        $customerValidation = $this->validateCustomer($productCode, $smartcard);
        if (! $customerValidation['ok']) {
            return $this->result(false, 'failed', $customerValidation['message'], 422);
        }

        $reference = 'CABLE_'.$user->id.'_'.str_replace('-', '', $clientToken);

        try {
            $reservation = DB::transaction(function () use ($user, $provider, $plan, $smartcard, $recipient, $useReferral, $reference) {
                $existing = Transaction::where('reference', $reference)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    return ['existing' => $this->existingResult($existing)];
                }

                $providerRecord = Provider::where('api_identifier', 'flutterwave-cable')->first();
                if (! $providerRecord) {
                    return ['error' => $this->result(false, 'failed', 'The cable TV service is not configured.', 503)];
                }

                $product = Product::where('provider_id', $providerRecord->id)
                    ->where('product_code', $plan['product_code'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();
                if (! $product || (float) $product->client_price <= 0) {
                    return ['error' => $this->result(false, 'failed', 'This cable package is not currently available.', 422)];
                }
                if (abs((float) $product->api_price - (float) $plan['api_price']) >= 0.01) {
                    return ['error' => $this->result(false, 'failed', 'The package price has changed. Refresh the packages and try again.', 409)];
                }

                $amount = round((float) $product->client_price, 2);
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
                $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
                if (! $lockedUser || ! $wallet) {
                    return ['error' => $this->result(false, 'failed', 'Your wallet could not be accessed.', 500)];
                }

                $split = $useReferral && ReferralBalanceHelper::isEligible($lockedUser)
                    ? ReferralBalanceHelper::calculate($lockedUser, $wallet, $amount)
                    : [
                        'referral_deduction' => 0.0,
                        'wallet_deduction' => $amount,
                        'can_proceed' => (float) $wallet->balance >= $amount,
                        'shortfall' => max(0, round($amount - (float) $wallet->balance, 2)),
                    ];

                if (! $split['can_proceed']) {
                    return ['error' => $this->result(false, 'failed', 'Insufficient wallet balance for this cable package.', 422, [
                        'required_amount' => $amount,
                        'wallet_balance' => (float) $wallet->balance,
                        'shortfall' => (float) $split['shortfall'],
                    ])];
                }

                $deducted = ReferralBalanceHelper::apply($lockedUser, $wallet, $amount);
                $transaction = Transaction::create([
                    'reference' => $reference,
                    'user_id' => $lockedUser->id,
                    'type' => 'cable',
                    'channel' => 'Flutterwave',
                    'provider' => strtoupper($provider),
                    'phone' => $recipient,
                    'recipient' => $recipient,
                    'amount' => $amount,
                    'status' => 'pending',
                    'description' => 'Flutterwave cable purchase: '.$plan['name'],
                    'balance_after' => (float) $wallet->fresh()->balance,
                    'response' => [
                        'flutterwave_biller_code' => $plan['biller_code'],
                        'flutterwave_item_code' => $plan['item_code'],
                        'flutterwave_tx_ref' => null,
                        'provider_status' => 'submitting',
                        'provider' => strtoupper($provider),
                        'package_name' => $plan['name'],
                        'smartcard' => $smartcard,
                        'recipient' => $recipient,
                        'referral_deducted' => (float) $deducted['referral_deduction'],
                        'wallet_deducted' => (float) $deducted['wallet_deduction'],
                    ],
                ]);

                return ['transaction_id' => $transaction->id];
            }, 3);

            if (isset($reservation['existing'])) {
                return $reservation['existing'];
            }
            if (isset($reservation['error'])) {
                return $reservation['error'];
            }

            $providerResult = $this->flutterwave->createBillPayment(
                $plan['biller_code'],
                $plan['item_code'],
                $smartcard,
                (float) $plan['api_price'],
                $reference,
                null,
                'NG'
            );

            $accepted = $providerResult['ambiguous'] || ($providerResult['pending'] ?? false);

            if (! $providerResult['ok'] && ! $accepted) {
                Log::error('Cable payment not accepted', [
                    'reference' => $reference,
                    'http' => $providerResult['http'],
                    'message' => $providerResult['message'],
                ]);
            }

            $providerData = is_array($providerResult['data'] ?? null) ? $providerResult['data'] : [];
            $providerReference = (string) ($providerData['tx_ref'] ?? '');
            $this->saveProviderReference($user, $reference, $providerReference, $providerResult);

            $providerStatus = $providerResult['ok']
                ? $this->statusByMerchantReference($reference)
                : ($accepted ? 'pending' : 'failed');

            if ($providerStatus === 'pending' && $providerReference !== '') {
                $statusResult = $this->flutterwave->billPaymentStatus($providerReference);
                $providerStatus = $this->statusFrom($statusResult['data'] ?? null);
            }

            return $this->finalizeReservation($user, $reference, $providerStatus);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $existing = Transaction::where('reference', $reference)->where('user_id', $user->id)->first();
                if ($existing) {
                    return $this->existingResult($existing);
                }
            }

            Log::error('Flutterwave cable reservation failed', [
                'user_id' => $user->id,
                'reference' => $reference,
                'error_type' => class_basename($exception),
            ]);

            return $this->result(false, 'failed', 'We could not start this cable purchase. Please try again.', 500);
        } catch (\Throwable $exception) {
            Log::error('Flutterwave cable purchase failed unexpectedly', [
                'user_id' => $user->id,
                'reference' => $reference,
                'error_type' => class_basename($exception),
            ]);

            return $this->result(false, 'failed', 'We could not confirm this purchase. Check its status before trying again.', 500);
        }
    }

    public function sync(User $user, string $reference): array
    {
        $transaction = Transaction::where('reference', $reference)
            ->where('user_id', $user->id)
            ->where('type', 'cable')
            ->where('channel', 'Flutterwave')
            ->first();

        if (! $transaction) {
            return $this->result(false, 'not_found', 'Cable purchase was not found.', 404);
        }
        if ($transaction->status !== 'pending') {
            return $this->existingResult($transaction);
        }

        $providerStatus = $this->statusByMerchantReference($reference);
        if ($providerStatus === 'pending') {
            $providerTxRef = (string) ($transaction->response['flutterwave_tx_ref'] ?? '');
            if ($providerTxRef !== '') {
                $status = $this->flutterwave->billPaymentStatus($providerTxRef);
                $providerStatus = $this->statusFrom($status['data'] ?? null);
            }
        }

        if ($providerStatus === 'pending') {
            return $this->result(true, 'processing', 'Your cable TV purchase is still being processed.', 202, [
                'transaction_reference' => $reference,
            ]);
        }

        return $this->finalizeReservation($user, $reference, $providerStatus);
    }

    /** A bill notice from Flutterwave, already checked to carry our secret hash. */
    public function applyNotice(User $user, string $reference, string $status): void
    {
        $transaction = Transaction::where('reference', $reference)
            ->where('user_id', $user->id)
            ->where('type', 'cable')
            ->where('channel', 'Flutterwave')
            ->first();
        $status = $this->statusFrom(['status' => $status]);

        if ($transaction && $transaction->status === 'pending' && $status !== 'pending') {
            $this->finalizeReservation($user, $reference, $status);
        }
    }

    private function saveProviderReference(User $user, string $reference, string $providerReference, array $providerResult): void
    {
        DB::transaction(function () use ($user, $reference, $providerReference, $providerResult) {
            $transaction = Transaction::where('reference', $reference)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();
            if (! $transaction || $transaction->status !== 'pending') {
                return;
            }

            $response = $transaction->response ?? [];
            $transaction->forceFill([
                'response' => array_merge($response, [
                    'flutterwave_tx_ref' => $providerReference ?: ($response['flutterwave_tx_ref'] ?? null),
                    'submission_ambiguous' => (bool) ($providerResult['ambiguous'] ?? false),
                    'provider_http_status' => (int) ($providerResult['http'] ?? 0),
                ]),
            ])->save();
        }, 3);
    }

    private function finalizeReservation(User $user, string $reference, string $providerStatus): array
    {
        return DB::transaction(function () use ($user, $reference, $providerStatus) {
            $transaction = Transaction::where('reference', $reference)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();
            if (! $transaction) {
                return $this->result(false, 'not_found', 'Cable purchase was not found.', 404);
            }
            if ($transaction->status !== 'pending') {
                return $this->existingResult($transaction);
            }

            $response = $transaction->response ?? [];
            if ($providerStatus === 'pending') {
                $response['provider_status'] = 'pending';
                $transaction->forceFill(['response' => $response])->save();

                return $this->processingResult($transaction);
            }

            if ($providerStatus === 'successful') {
                $response['provider_status'] = 'successful';
                $response['verified_at'] = now()->toIso8601String();
                $transaction->forceFill(['status' => 'success', 'response' => $response])->save();

                $wallet = Wallet::where('user_id', $user->id)->first();

                return $this->result(true, 'success', 'Your cable TV purchase was successful.', 200, [
                    'transaction_reference' => $reference,
                    'transaction_id' => $transaction->id,
                    'provider' => $response['provider'] ?? null,
                    'package_name' => $response['package_name'] ?? 'Cable package',
                    'smartcard' => $response['smartcard'] ?? null,
                    'recipient' => $response['recipient'] ?? null,
                    'amount' => (float) $transaction->amount,
                    'formatted_amount' => '₦'.number_format((float) $transaction->amount, 2),
                    'formatted_balance' => $wallet ? '₦'.number_format((float) $wallet->balance, 2) : null,
                ]);
            }

            $walletRefund = round((float) ($response['wallet_deducted'] ?? 0), 2);
            $referralRefund = round((float) ($response['referral_deducted'] ?? 0), 2);
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
            if (! $wallet || ! $lockedUser) {
                return $this->result(false, 'processing', 'The failed cable purchase needs support review.', 503);
            }

            if ($walletRefund > 0) {
                $wallet->increment('balance', $walletRefund);
            }
            if ($referralRefund > 0) {
                $lockedUser->increment('referral_balance', $referralRefund);
            }

            $response = array_merge($response, [
                'provider_status' => 'failed',
                'refunded_at' => now()->toIso8601String(),
                'wallet_refunded' => $walletRefund,
                'referral_refunded' => $referralRefund,
            ]);
            $transaction->forceFill(['status' => 'failed', 'response' => $response])->save();

            if ($walletRefund > 0) {
                Transaction::create([
                    'reference' => 'CABLE_REFUND_'.Str::uuid()->toString(),
                    'user_id' => $user->id,
                    'type' => 'credit',
                    'channel' => 'Refund',
                    'provider' => 'Flutterwave Cable',
                    'amount' => $walletRefund,
                    'status' => 'success',
                    'description' => 'Refund for failed Flutterwave cable purchase '.$reference,
                    'balance_after' => (float) $wallet->fresh()->balance,
                    'response' => ['original_reference' => $reference],
                ]);
            }

            return $this->result(false, 'failed', 'The cable TV purchase could not be completed. The deducted amount has been refunded.', 200, [
                'transaction_reference' => $reference,
                'wallet_refunded' => $walletRefund,
                'referral_refunded' => $referralRefund,
            ]);
        }, 3);
    }

    private function statusByMerchantReference(string $reference): string
    {
        $direct = $this->flutterwave->billPaymentStatus($reference);
        if ($direct['ok'] && is_array($direct['data'])
            && (string) ($direct['data']['customer_reference'] ?? '') === $reference
            && $this->statusFrom($direct['data']) !== 'pending') {
            return $this->statusFrom($direct['data']);
        }

        $history = $this->flutterwave->findBillPaymentsByReference($reference);
        if (! $history['ok'] || ! is_array($history['data'])) {
            return 'pending';
        }

        $records = array_is_list($history['data']) ? $history['data'] : [$history['data']];
        foreach ($records as $record) {
            if (! is_array($record)) {
                continue;
            }
            $recordReference = (string) ($record['customer_reference'] ?? $record['reference'] ?? '');
            if (hash_equals($reference, $recordReference)) {
                return $this->statusFrom($record);
            }
        }

        return 'pending';
    }

    private function statusFrom(mixed $data): string
    {
        if (! is_array($data)) {
            return 'pending';
        }

        $status = strtolower(trim((string) ($data['status'] ?? '')));
        if (in_array($status, ['successful', 'success', 'completed'], true)) {
            return 'successful';
        }
        if (in_array($status, ['failed', 'failure', 'reversed'], true)) {
            return 'failed';
        }

        return 'pending';
    }

    private function processingResult(Transaction $transaction): array
    {
        return $this->result(true, 'processing', 'Your cable TV purchase is still being processed.', 202, [
            'transaction_reference' => $transaction->reference,
            'transaction_id' => $transaction->id,
            'status_url' => route('cabletv.purchase.status', ['reference' => $transaction->reference]),
        ]);
    }

    private function existingResult(Transaction $transaction): array
    {
        if ($transaction->status === 'success') {
            return $this->result(true, 'success', 'This cable purchase has already been completed.', 200, [
                'transaction_reference' => $transaction->reference,
                'transaction_id' => $transaction->id,
            ]);
        }
        if ($transaction->status === 'pending') {
            return $this->result(true, 'processing', 'This cable purchase is still being confirmed.', 202, [
                'transaction_reference' => $transaction->reference,
                'status_url' => route('cabletv.purchase.status', ['reference' => $transaction->reference]),
                'transaction_id' => $transaction->id,
            ]);
        }

        return $this->result(false, 'failed', 'This cable purchase did not complete. Start a new request to try again.', 422, [
            'transaction_reference' => $transaction->reference,
        ]);
    }

    private function result(bool $success, string $status, string $message, int $http, array $data = []): array
    {
        return ['success' => $success, 'status' => $status, 'message' => $message, 'http' => $http, 'data' => $data];
    }
}
