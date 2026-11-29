<?php

namespace App\Services;

use App\Helpers\DemmyPayHelper;
use App\Helpers\ReferralBalanceHelper;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FlutterwaveAirtimePurchaseService
{
    public function __construct(
        private FlutterwaveClient $flutterwave,
        private FlutterwaveAirtimeCatalog $catalog
    ) {}

    public function purchase(
        User $user,
        string $networkCode,
        string $phone,
        float $amount,
        bool $useReferral,
        string $clientToken
    ): array {
        $networkMap = ['01' => 'mtn', '02' => 'glo', '03' => 'airtel', '04' => '9mobile'];
        $network = $networkMap[$networkCode] ?? null;
        if (! $network) {
            return $this->result(false, 'failed', 'Please select a valid network.', 422);
        }

        $amount = round($amount, 2);
        if (! is_finite($amount) || $amount < 50 || $amount > 50000) {
            return $this->result(false, 'failed', 'Airtime amount must be between ₦50 and ₦50,000.', 422);
        }

        $recipient = DemmyPayHelper::normalizeNigerianPhone($phone);
        if (! $recipient) {
            return $this->result(false, 'failed', 'Please enter a valid Nigerian phone number.', 422);
        }

        if (strlen($clientToken) !== 36 || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $clientToken)) {
            return $this->result(false, 'failed', 'Invalid purchase request token.', 422);
        }

        $reference = 'AIRTIME_'.$user->id.'_'.str_replace('-', '', $clientToken);
        $biller = $this->catalog->findNetwork($network);
        if (! $biller) {
            return $this->result(false, 'failed', 'This airtime network is unavailable. Please try again shortly.', 503);
        }

        try {
            $reservation = DB::transaction(function () use ($user, $network, $networkCode, $recipient, $amount, $useReferral, $reference, $biller) {
                $existing = Transaction::where('reference', $reference)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    return ['existing' => $this->existingResult($existing)];
                }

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
                    return ['error' => $this->result(false, 'failed', 'Insufficient wallet balance for this airtime purchase.', 422, [
                        'required_amount' => $amount,
                        'referral_deduction' => (float) $split['referral_deduction'],
                        'wallet_deduction' => (float) $split['wallet_deduction'],
                        'wallet_balance' => (float) $wallet->balance,
                        'shortfall' => (float) $split['shortfall'],
                    ])];
                }

                $deducted = ReferralBalanceHelper::apply($lockedUser, $wallet, $amount);
                $transaction = Transaction::create([
                    'reference' => $reference,
                    'user_id' => $lockedUser->id,
                    'type' => 'airtime',
                    'channel' => 'Flutterwave',
                    'provider' => strtoupper($network),
                    'phone' => $recipient,
                    'recipient' => $recipient,
                    'amount' => $amount,
                    'status' => 'pending',
                    'description' => 'Flutterwave airtime purchase: '.strtoupper($network),
                    'balance_after' => (float) $wallet->fresh()->balance,
                    'response' => [
                        'flutterwave_biller_code' => $biller['biller_code'],
                        'flutterwave_item_code' => $biller['item_code'],
                        'flutterwave_tx_ref' => null,
                        'provider_status' => 'submitting',
                        'network' => strtoupper($network),
                        'network_code' => $networkCode,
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
                $biller['biller_code'],
                $biller['item_code'],
                '+'.$recipient,
                $amount,
                $reference,
                $biller['type'],
                'NG'
            );

            $providerData = is_array($providerResult['data'] ?? null) ? $providerResult['data'] : [];
            $providerReference = (string) ($providerData['tx_ref'] ?? '');
            $this->saveProviderReference($user, $reference, $providerReference, $providerResult);

            $providerStatus = $providerResult['ok']
                ? $this->statusByMerchantReference($reference)
                : ($providerResult['ambiguous'] ? 'pending' : 'failed');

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

            Log::error('Flutterwave airtime reservation failed', [
                'user_id' => $user->id,
                'reference' => $reference,
                'error_type' => class_basename($exception),
            ]);

            return $this->result(false, 'failed', 'We could not start this airtime purchase. Please try again.', 500);
        } catch (\Throwable $exception) {
            Log::error('Flutterwave airtime purchase failed unexpectedly', [
                'user_id' => $user->id,
                'reference' => $reference,
                'error_type' => class_basename($exception),
            ]);

            return $this->result(false, 'failed', 'We could not confirm this purchase. Please check its status before trying again.', 500);
        }
    }

    public function sync(User $user, string $reference): array
    {
        $transaction = Transaction::where('reference', $reference)
            ->where('user_id', $user->id)
            ->where('type', 'airtime')
            ->where('channel', 'Flutterwave')
            ->first();

        if (! $transaction) {
            return $this->result(false, 'not_found', 'Airtime purchase was not found.', 404);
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
            return $this->result(true, 'processing', 'Flutterwave is still processing this airtime purchase.', 202, [
                'transaction_reference' => $reference,
            ]);
        }

        return $this->finalizeReservation($user, $reference, $providerStatus);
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
                return $this->result(false, 'not_found', 'Airtime purchase was not found.', 404);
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

                return $this->result(true, 'success', 'Your airtime recharge was successful.', 200, [
                    'transaction_reference' => $reference,
                    'transaction_id' => $transaction->id,
                    'network' => (string) ($response['network'] ?? ''),
                    'network_code' => (string) ($response['network_code'] ?? ''),
                    'recipient' => $response['recipient'] ?? null,
                    'amount' => (float) $transaction->amount,
                    'formatted_amount' => '₦'.number_format((float) $transaction->amount, 2),
                    'referral_deducted' => (float) ($response['referral_deducted'] ?? 0),
                    'wallet_deducted' => (float) ($response['wallet_deducted'] ?? 0),
                    'formatted_balance' => $wallet ? '₦'.number_format((float) $wallet->balance, 2) : null,
                ]);
            }

            $walletRefund = round((float) ($response['wallet_deducted'] ?? 0), 2);
            $referralRefund = round((float) ($response['referral_deducted'] ?? 0), 2);
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
            if (! $wallet || ! $lockedUser) {
                return $this->result(false, 'processing', 'The failed airtime purchase needs support review.', 503);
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
                    'reference' => 'AIRTIME_REFUND_'.Str::uuid()->toString(),
                    'user_id' => $user->id,
                    'type' => 'credit',
                    'channel' => 'Refund',
                    'provider' => 'Flutterwave Airtime',
                    'amount' => $walletRefund,
                    'status' => 'success',
                    'description' => 'Refund for failed Flutterwave airtime purchase '.$reference,
                    'balance_after' => (float) $wallet->fresh()->balance,
                    'response' => ['original_reference' => $reference],
                ]);
            }

            return $this->result(false, 'failed', 'Flutterwave could not complete the airtime purchase. The deducted amount has been refunded.', 200, [
                'transaction_reference' => $reference,
                'wallet_refunded' => $walletRefund,
                'referral_refunded' => $referralRefund,
            ]);
        }, 3);
    }

    private function statusByMerchantReference(string $reference): string
    {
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
        return $this->result(true, 'processing', 'Flutterwave is still processing this airtime purchase.', 202, [
            'transaction_reference' => $transaction->reference,
            'transaction_id' => $transaction->id,
            'status_url' => route('airtime.purchase.status', ['reference' => $transaction->reference]),
        ]);
    }

    private function existingResult(Transaction $transaction): array
    {
        if ($transaction->status === 'success') {
            return $this->result(true, 'success', 'This airtime purchase has already been completed.', 200, [
                'transaction_reference' => $transaction->reference,
                'transaction_id' => $transaction->id,
            ]);
        }
        if ($transaction->status === 'pending') {
            return $this->result(true, 'processing', 'This purchase is still being confirmed. Do not submit it again.', 202, [
                'transaction_reference' => $transaction->reference,
                'status_url' => route('airtime.purchase.status', ['reference' => $transaction->reference]),
                'transaction_id' => $transaction->id,
            ]);
        }

        return $this->result(false, 'failed', 'This airtime purchase did not complete. Start a new request to try again.', 422, [
            'transaction_reference' => $transaction->reference,
        ]);
    }

    private function result(bool $success, string $status, string $message, int $http, array $data = []): array
    {
        return ['success' => $success, 'status' => $status, 'message' => $message, 'http' => $http, 'data' => $data];
    }
}
