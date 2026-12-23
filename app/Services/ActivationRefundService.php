<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The one place the history screen changes a number's status or returns money.
 *
 * Every method works on the current database row, never on a copy read earlier in
 * the request, so simultaneous requests and the scheduled jobs cannot pay twice.
 */
class ActivationRefundService
{
    /** Still waiting for a code: the only states that may be refunded. */
    public const OPEN_STATUSES = ['pending', 'processing'];

    /** Delivered states: a code may still be read, but nothing is ever refunded. */
    public const DELIVERED_STATUSES = ['completed', 'success', 'finished'];

    /**
     * Mark an open activation as expired and return its price to the wallet, once.
     *
     * @return bool true only when this call paid the refund
     */
    public function expireAndRefund(int $activationId): bool
    {
        return $this->close($activationId, 'expired');
    }

    /**
     * Close an open activation as "expired" or "cancelled" and refund it, once.
     *
     * @return bool true only when this call paid the refund
     */
    public function close(int $activationId, string $as): bool
    {
        return DB::transaction(function () use ($activationId, $as) {
            $activation = DB::table('transactions')
                ->where('id', $activationId)
                ->where('type', 'activation')
                ->lockForUpdate()
                ->first();

            if (!$activation
                || !empty($activation->sms_code)
                || !in_array(strtolower((string) $activation->status), self::OPEN_STATUSES, true)) {
                return false;
            }

            $wallet = DB::table('wallets')
                ->where('user_id', $activation->user_id)
                ->lockForUpdate()
                ->first();

            // Leave the activation open so the refund can be retried once the wallet exists.
            if (!$wallet) {
                Log::error('Activation refund skipped: wallet not found', [
                    'activation_id' => $activation->id,
                    'user_id'       => $activation->user_id,
                ]);

                return false;
            }

            $marker = '[activation #' . $activation->id . ']';

            $alreadyRefunded = DB::table('transactions')
                ->where('user_id', $activation->user_id)
                ->where('type', 'credit')
                ->where('channel', 'Refund')
                ->where('description', 'like', '%' . $marker . '%')
                ->exists();

            DB::table('transactions')
                ->where('id', $activation->id)
                ->update(['status' => $as, 'updated_at' => now()]);

            if ($alreadyRefunded) {
                return false;
            }

            DB::table('wallets')->where('id', $wallet->id)->increment('balance', $activation->amount);

            $refund = [
                'reference'   => 'REF_' . strtoupper(Str::random(10)),
                'user_id'     => $activation->user_id,
                'type'        => 'credit',
                'channel'     => 'Refund',
                'provider'    => $activation->service_name ?? $activation->provider,
                'amount'      => $activation->amount,
                'status'      => 'success',
                'description' => 'Activation expired refund for ' . $activation->phone . ' ' . $marker,
                'created_at'  => now(),
                'updated_at'  => now(),
            ];

            if ($as === 'cancelled') {
                // Same record the cancel button has always written.
                $refund = array_merge($refund, [
                    'phone'         => $activation->phone,
                    'description'   => 'User-initiated cancellation refund for ' . $activation->phone . ' ' . $marker,
                    'response'      => json_encode(['original_activation_id' => $activation->id, 'reason' => 'User cancelled']),
                    'balance_after' => (float) DB::table('wallets')->where('id', $wallet->id)->value('balance'),
                ]);
            }

            DB::table('transactions')->insert($refund);

            return true;
        }, 3);
    }

    /**
     * Save a received code, unless the activation was closed (and refunded) meanwhile.
     *
     * @return bool true when the code is saved and may be shown to the user
     */
    public function complete(int $activationId, string $code): bool
    {
        return DB::transaction(function () use ($activationId, $code) {
            $activation = DB::table('transactions')
                ->where('id', $activationId)
                ->lockForUpdate()
                ->first();

            $allowed = array_merge(self::OPEN_STATUSES, self::DELIVERED_STATUSES);

            if (!$activation || !in_array(strtolower((string) $activation->status), $allowed, true)) {
                return false;
            }

            DB::table('transactions')
                ->where('id', $activationId)
                ->update(['sms_code' => $code, 'status' => 'completed', 'updated_at' => now()]);

            return true;
        }, 3);
    }
}
