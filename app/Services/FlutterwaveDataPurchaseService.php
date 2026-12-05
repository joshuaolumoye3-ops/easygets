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

class FlutterwaveDataPurchaseService
{
    public function __construct(
        private FlutterwaveClient $flutterwave,
        private FlutterwaveDataCatalog $catalog
    ) {
    }

    public function purchase(
        User $user,
        string $network,
        string $productCode,
        string $phone,
        bool $useReferral,
        string $clientToken
    ): array {
        $stage = 'input_validation';
        $reference = 'DATA_' . $user->id . '_' . str_replace('-', '', $clientToken);
        $recipient = DemmyPayHelper::normalizeNigerianPhone($phone);
        if (!$recipient) {
            return $this->result(false, 'failed', 'Please enter a valid Nigerian phone number.', 422);
        }

        $stage = 'provider_lookup';
        $provider = Provider::where('api_identifier', 'flutterwave-data')->first();
        if (!$provider) {
            return $this->result(false, 'failed', 'The data service is not configured.', 503);
        }

        $stage = 'catalog_lookup';
        $plan = $this->catalog->findPlan($productCode);
        if (!$plan || $plan['network'] !== strtolower($network)) {
            return $this->result(false, 'failed', 'The selected data plan is unavailable for that network. Refresh the plans and try again.', 422);
        }

        try {
            $stage = 'wallet_reservation';
            $reservation = DB::transaction(function () use ($user, $provider, $plan, $recipient, $useReferral, $reference, &$stage) {
                $stage = 'existing_purchase_lookup';
                $existing = Transaction::where('reference', $reference)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    return ['existing' => $this->existingResult($existing)];
                }

                $stage = 'product_lookup';
                $product = Product::where('provider_id', $provider->id)
                    ->where('product_code', $plan['product_code'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (!$product || (float) $product->client_price <= 0) {
                    return ['error' => $this->result(false, 'failed', 'This data plan is not currently available for purchase.', 422)];
                }

                if (abs((float) $product->api_price - (float) $plan['api_price']) >= 0.01) {
                    return ['error' => $this->result(false, 'failed', 'The price of this data plan has changed. Please refresh the plans and try again.', 409)];
                }

                $stage = 'user_wallet_lock';
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
                $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
                if (!$lockedUser || !$wallet) {
                    return ['error' => $this->result(false, 'failed', 'Your wallet could not be accessed. Please contact support.', 500)];
                }

                $stage = 'balance_split';
                $amount = round((float) $product->client_price, 2);
                $split = $useReferral && $lockedUser && ReferralBalanceHelper::isEligible($lockedUser)
                    ? ReferralBalanceHelper::calculate($lockedUser, $wallet, $amount)
                    : [
                        'referral_deduction' => 0.0,
                        'wallet_deduction' => $amount,
                        'can_proceed' => (float) $wallet->balance >= $amount,
                        'shortfall' => max(0, round($amount - (float) $wallet->balance, 2)),
                    ];

                if (!$split['can_proceed']) {
                    return ['error' => $this->result(false, 'failed', 'Your wallet balance is not enough for this purchase.', 422, [
                        'required_amount' => $amount,
                        'wallet_balance' => (float) $wallet->balance,
                        'shortfall' => (float) $split['shortfall'],
                    ])];
                }

                $referralDeduction = round((float) $split['referral_deduction'], 2);
                $walletDeduction = round((float) $split['wallet_deduction'], 2);

                if ($referralDeduction > 0) {
                    $stage = 'referral_balance_deduction';
                    $updated = DB::table('users')
                        ->where('id', $lockedUser->id)
                        ->where('referral_balance', '>=', $referralDeduction)
                        ->decrement('referral_balance', $referralDeduction, ['updated_at' => now()]);
                    if ($updated !== 1) {
                        throw new \RuntimeException('Referral balance changed during reservation.');
                    }
                }

                if ($walletDeduction > 0) {
                    $stage = 'wallet_balance_deduction';
                    $updated = DB::table('wallets')
                        ->where('id', $wallet->id)
                        ->where('balance', '>=', $walletDeduction)
                        ->decrement('balance', $walletDeduction, ['updated_at' => now()]);
                    if ($updated !== 1) {
                        throw new \RuntimeException('Wallet balance changed during reservation.');
                    }
                }

                $deducted = [
                    'referral_deduction' => $referralDeduction,
                    'wallet_deduction' => $walletDeduction,
                ];
                $stage = 'transaction_insert';
                $transaction = Transaction::create([
                    'reference' => $reference,
                    'user_id' => $lockedUser->id,
                    'type' => 'data',
                    'channel' => 'Flutterwave',
                    'provider' => strtoupper($plan['network']),
                    'phone' => $recipient,
                    'recipient' => $recipient,
                    'amount' => $amount,
                    'status' => 'pending',
                    'description' => 'Flutterwave data purchase: ' . $plan['name'],
                    'balance_after' => round((float) $wallet->balance - $walletDeduction, 2),
                    'response' => array_merge(
                        $this->transactionResponse($plan, '', 'submitting', $deducted),
                        ['recipient' => $recipient, 'network' => strtoupper($plan['network'])]
                    ),
                ]);

                $stage = 'reservation_commit';
                return ['transaction_id' => $transaction->id];
            }, 3);

            if (isset($reservation['existing'])) {
                return $reservation['existing'];
            }
            if (isset($reservation['error'])) {
                return $reservation['error'];
            }

            $stage = 'provider_submission';
            $providerResult = $this->flutterwave->createBillPayment(
                $plan['biller_code'],
                $plan['item_code'],
                '+' . $recipient,
                (float) $plan['api_price'],
                $reference,
                $plan['type'],
                'NG'
            );

            $providerData = is_array($providerResult['data'] ?? null) ? $providerResult['data'] : [];
            $providerReference = (string) ($providerData['tx_ref'] ?? '');
            $this->saveProviderReference($user, $reference, $providerReference, $providerResult);
            $providerDiagnostic = [
                'submission_http_status' => (int) ($providerResult['http'] ?? 0),
                'submission_message' => $this->safeProviderMessage((string) ($providerResult['message'] ?? '')),
                'provider_reference' => $providerReference ?: null,
            ];

            $providerStatus = $providerResult['ok']
                ? $this->statusByMerchantReference($reference, $providerDiagnostic)
                : ($providerResult['ambiguous'] ? 'pending' : 'failed');
            if ($providerStatus === 'pending' && $providerReference !== '') {
                $stage = 'provider_status_check';
                $statusResult = $this->flutterwave->billPaymentStatus($providerReference);
                $providerStatus = $this->statusFrom($statusResult['data'] ?? null);
                $statusData = is_array($statusResult['data'] ?? null) ? $statusResult['data'] : [];
                $providerDiagnostic['status_http_status'] = (int) ($statusResult['http'] ?? 0);
                $providerDiagnostic['status'] = $this->safeProviderMessage((string) ($statusData['status'] ?? ''));
                $providerDiagnostic['status_response_code'] = $this->safeProviderMessage((string) ($statusData['response_code'] ?? ''));
                $providerDiagnostic['status_message'] = $this->safeProviderMessage((string) ($statusData['message'] ?? $statusData['complete_message'] ?? $statusResult['message'] ?? ''));
            }

            $stage = 'finalize_reservation';
            return $this->finalizeReservation($user, $reference, $providerStatus, $providerDiagnostic);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $existing = Transaction::where('reference', $reference)->where('user_id', $user->id)->first();
                if ($existing) {
                    return $this->existingResult($existing);
                }
            }

            if (in_array($stage, ['provider_submission', 'provider_status_check', 'finalize_reservation'], true)) {
                $this->safeLog('Flutterwave data purchase reconciliation deferred', [
                    'user_id' => $user->id,
                    'reference' => $reference,
                    'stage' => $stage,
                    'error_type' => class_basename($exception),
                ]);

                return $this->result(true, 'processing', 'We could not confirm the provider result yet. Do not submit another purchase; check this transaction status.', 202, [
                    'transaction_reference' => $reference,
                    'status_url' => route('data.purchase.status', ['reference' => $reference]),
                    'diagnostic_stage' => $stage,
                ]);
            }

            $this->safeLog('Flutterwave data purchase reservation failed', [
                'user_id' => $user->id,
                'reference' => $reference,
                'stage' => $stage,
                'error_type' => class_basename($exception),
                'error_code' => (string) $exception->getCode(),
            ]);

            return $this->result(false, 'failed', 'We could not reserve your balance for this purchase. No provider request was sent.', 503, [
                'transaction_reference' => $reference,
                'diagnostic_stage' => $stage,
                'diagnostic_type' => class_basename($exception),
                'diagnostic_code' => (string) $exception->getCode(),
            ]);
        } catch (\Throwable $exception) {
            $reserved = null;
            try {
                $reserved = Transaction::where('reference', $reference)
                    ->where('user_id', $user->id)
                    ->where('type', 'data')
                    ->where('channel', 'Flutterwave')
                    ->first();
            } catch (\Throwable) {
                // Preserve an unknown outcome rather than inviting a duplicate submission.
            }

            $this->safeLog('Flutterwave data purchase failed unexpectedly', [
                'user_id' => $user->id,
                'reference' => $reference,
                'stage' => $stage,
                'error_type' => class_basename($exception),
                'error_code' => (string) $exception->getCode(),
                'error_message' => substr($exception->getMessage(), 0, 500),
                'exception_file' => basename($exception->getFile()),
                'exception_line' => $exception->getLine(),
            ]);

            if ($reserved && $reserved->status === 'pending') {
                return $this->existingResult($reserved);
            }

            if (in_array($stage, ['provider_submission', 'provider_status_check', 'finalize_reservation'], true)) {
                return $this->result(true, 'processing', 'We could not confirm the provider result yet. Do not submit another purchase; check this transaction status.', 202, [
                    'transaction_reference' => $reference,
                    'status_url' => route('data.purchase.status', ['reference' => $reference]),
                    'diagnostic_stage' => $stage,
                ]);
            }

            return $this->result(false, 'failed', 'We could not start this purchase. No provider request was sent. Please check your balance and try again.', 503, [
                'transaction_reference' => $reference,
                'diagnostic_stage' => $stage,
                'diagnostic_type' => class_basename($exception),
                'diagnostic_code' => (string) $exception->getCode(),
            ]);
        }
    }

    public function sync(User $user, string $reference): array
    {
        $transaction = Transaction::where('reference', $reference)
            ->where('user_id', $user->id)
            ->where('type', 'data')
            ->where('channel', 'Flutterwave')
            ->first();

        if (!$transaction) {
            return $this->result(false, 'not_found', 'Data purchase was not found.', 404);
        }
        if ($transaction->status !== 'pending') {
            return $this->existingResult($transaction);
        }

        $providerDiagnostic = [];
        $providerStatus = $this->statusByMerchantReference($reference, $providerDiagnostic);
        if ($providerStatus === 'pending') {
            $providerTxRef = (string) ($transaction->response['flutterwave_tx_ref'] ?? '');
            if ($providerTxRef !== '') {
                $status = $this->flutterwave->billPaymentStatus($providerTxRef);
                $providerStatus = $this->statusFrom($status['data'] ?? null);
                $statusData = is_array($status['data'] ?? null) ? $status['data'] : [];
                $providerDiagnostic['status_http_status'] = (int) ($status['http'] ?? 0);
                $providerDiagnostic['status'] = $this->safeProviderMessage((string) ($statusData['status'] ?? ''));
                $providerDiagnostic['status_response_code'] = $this->safeProviderMessage((string) ($statusData['response_code'] ?? ''));
                $providerDiagnostic['status_message'] = $this->safeProviderMessage((string) ($statusData['message'] ?? $statusData['complete_message'] ?? $status['message'] ?? ''));
            }
        }

        if ($providerStatus === 'pending') {
            return $this->result(true, 'processing', 'Flutterwave is still processing this data purchase.', 202, [
                'transaction_reference' => $reference,
            ]);
        }

        return $this->finalizeReservation($user, $reference, $providerStatus, $providerDiagnostic);
    }

    private function saveProviderReference(User $user, string $reference, string $providerReference, array $providerResult): void
    {
        DB::transaction(function () use ($user, $reference, $providerReference, $providerResult) {
            $transaction = Transaction::where('reference', $reference)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();
            if (!$transaction || $transaction->status !== 'pending') {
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

    private function finalizeReservation(User $user, string $reference, string $providerStatus, array $providerDiagnostic = []): array
    {
        return DB::transaction(function () use ($user, $reference, $providerStatus, $providerDiagnostic) {
            $transaction = Transaction::where('reference', $reference)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();
            if (!$transaction) {
                return $this->result(false, 'not_found', 'Data purchase was not found.', 404);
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
                $transaction->forceFill([
                    'status' => 'success',
                    'response' => $response,
                ])->save();

                $wallet = Wallet::where('user_id', $user->id)->first();
                return $this->result(true, 'success', 'Your data bundle was purchased successfully.', 200, [
                    'transaction_reference' => $reference,
                    'transaction_id' => $transaction->id,
                    'network' => strtoupper((string) ($response['network'] ?? '')),
                    'recipient' => $response['recipient'] ?? null,
                    'package_name' => $response['plan_name'] ?? 'Data bundle',
                    'amount' => (float) $transaction->amount,
                    'formatted_amount' => '₦' . number_format((float) $transaction->amount, 2),
                    'referral_deducted' => (float) ($response['referral_deducted'] ?? 0),
                    'wallet_deducted' => (float) ($response['wallet_deducted'] ?? 0),
                    'formatted_balance' => $wallet ? '₦' . number_format((float) $wallet->balance, 2) : null,
                ]);
            }

            $walletRefund = round((float) ($response['wallet_deducted'] ?? 0), 2);
            $referralRefund = round((float) ($response['referral_deducted'] ?? 0), 2);
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$wallet || !$lockedUser) {
                return $this->result(false, 'processing', 'Your purchase needs support review before it can be finalized.', 503);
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
                'provider_diagnostic' => $providerDiagnostic,
            ]);
            $this->safeLog('Flutterwave data purchase failed and was refunded', [
                'user_id' => $user->id,
                'reference' => $reference,
                'provider_diagnostic' => $providerDiagnostic,
            ]);
            $transaction->forceFill(['status' => 'failed', 'response' => $response])->save();

            if ($walletRefund > 0) {
                Transaction::create([
                    'reference' => 'DATA_REFUND_' . Str::uuid()->toString(),
                    'user_id' => $user->id,
                    'type' => 'credit',
                    'channel' => 'Refund',
                    'provider' => 'Flutterwave Data',
                    'amount' => $walletRefund,
                    'status' => 'success',
                    'description' => 'Refund for failed Flutterwave data purchase ' . $reference,
                    'balance_after' => (float) $wallet->fresh()->balance,
                    'response' => ['original_reference' => $reference],
                ]);
            }

            return $this->result(false, 'failed', 'Flutterwave could not complete the data purchase. The deducted amount has been refunded.', 200, [
                'transaction_reference' => $reference,
                'wallet_refunded' => $walletRefund,
                'referral_refunded' => $referralRefund,
            ]);
        }, 3);
    }

    private function statusByMerchantReference(string $reference, ?array &$providerDiagnostic = null): string
    {
        $history = $this->flutterwave->findBillPaymentsByReference($reference);
        if (!$history['ok'] || !is_array($history['data'])) {
            return 'pending';
        }

        $records = array_is_list($history['data']) ? $history['data'] : [$history['data']];
        foreach ($records as $record) {
            if (!is_array($record)) {
                continue;
            }
            $recordReference = (string) ($record['customer_reference'] ?? $record['reference'] ?? '');
            if (hash_equals($reference, $recordReference)) {
                $status = $this->statusFrom($record);
                $providerDiagnostic = array_merge($providerDiagnostic ?? [], [
                    'history_http_status' => (int) ($history['http'] ?? 0),
                    'provider_reference' => $this->safeProviderMessage((string) ($record['tx_ref'] ?? '')),
                    'status' => $this->safeProviderMessage((string) ($record['status'] ?? '')),
                    'response_code' => $this->safeProviderMessage((string) ($record['response_code'] ?? '')),
                    'message' => $this->safeProviderMessage((string) ($record['message'] ?? $record['complete_message'] ?? '')),
                ]);

                return $status;
            }
        }

        return 'pending';
    }

    private function statusFrom(mixed $data): string
    {
        if (!is_array($data)) {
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

    private function transactionResponse(array $plan, string $providerTxRef, string $status, array $deducted = []): array
    {
        return [
            'flutterwave_biller_code' => $plan['biller_code'],
            'flutterwave_item_code' => $plan['item_code'],
            'flutterwave_tx_ref' => $providerTxRef ?: null,
            'provider_status' => $status,
            'plan_name' => $plan['name'],
            'referral_deducted' => (float) ($deducted['referral_deduction'] ?? 0),
            'wallet_deducted' => (float) ($deducted['wallet_deduction'] ?? 0),
        ];
    }

    private function existingResult(Transaction $transaction): array
    {
        if ($transaction->status === 'success') {
            return $this->result(true, 'success', 'This data purchase has already been completed.', 200, [
                'transaction_reference' => $transaction->reference,
                'transaction_id' => $transaction->id,
            ]);
        }
        if ($transaction->status === 'pending') {
            return $this->result(true, 'processing', 'This purchase is still being confirmed. Do not submit it again.', 202, [
                'transaction_reference' => $transaction->reference,
                'status_url' => route('data.purchase.status', ['reference' => $transaction->reference]),
                'transaction_id' => $transaction->id,
            ]);
        }

        return $this->result(false, 'failed', 'This purchase did not complete. Start a new request to try again.', 422, [
            'transaction_reference' => $transaction->reference,
        ]);
    }

    private function result(bool $success, string $status, string $message, int $http, array $data = []): array
    {
        return ['success' => $success, 'status' => $status, 'message' => $message, 'http' => $http, 'data' => $data];
    }

    private function safeLog(string $message, array $context): void
    {
        try {
            Log::error($message, $context);
        } catch (\Throwable) {
            // Logging must never replace the purchase result or trigger a duplicate retry.
        }
    }

    private function safeProviderMessage(string $message): string
    {
        $message = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message) ?? '';
        $message = preg_replace('/\b(?:token|secret|api[_ -]?key|authorization)\s*[:=]\s*\S+/i', '[redacted]', $message) ?? '';

        return substr(trim(preg_replace('/\s+/', ' ', $message) ?? ''), 0, 240);
    }

    private function processingResult(Transaction $transaction): array
    {
        return $this->result(true, 'processing', 'Flutterwave is still processing this data purchase.', 202, [
            'transaction_reference' => $transaction->reference,
            'transaction_id' => $transaction->id,
            'status_url' => route('data.purchase.status', ['reference' => $transaction->reference]),
        ]);
    }
}
