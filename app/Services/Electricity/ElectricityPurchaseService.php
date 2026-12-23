<?php

namespace App\Services\Electricity;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Electricity purchase life cycle: debit, call ClubKonnect, then settle.
 *
 * The rule throughout: money is returned only when ClubKonnect clearly says the
 * order was not fulfilled. Anything unclear stays pending and is checked again.
 */
class ElectricityPurchaseService
{
    public const PREFIX = 'ELEC_';

    private const COMPLETED = ['ORDER_COMPLETED', 'SUCCESS', 'SUCCESSFUL'];
    private const CANCELLED = ['ORDER_CANCELLED', 'ORDER_CANCELED', 'ORDER_FAILED'];

    public function __construct(private ClubKonnectElectricity $api)
    {
    }

    /**
     * @param array{token:string,company:string,company_name:string,meter_type:string,
     *              meter_type_name:string,meter:string,phone:string,amount:float,
     *              fee:float,percent:float} $order
     * @return Transaction|null null when the wallet cannot cover the total
     */
    public function purchase(User $user, array $order): ?Transaction
    {
        $reference = self::PREFIX . $user->id . '_' . substr(hash('sha256', $user->id . '|' . $order['token']), 0, 16);
        $total = round($order['amount'] + $order['fee'], 2);
        $isNew = false;

        $transaction = DB::transaction(function () use ($user, $order, $reference, $total, &$isNew) {
            // The wallet lock also serialises repeat submissions from this user.
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();

            if ($existing = Transaction::where('reference', $reference)->first()) {
                return $existing;
            }

            if (!$wallet || (float) $wallet->balance < $total) {
                return null;
            }

            $wallet->decrement('balance', $total);
            $isNew = true;

            return Transaction::create([
                'reference'     => $reference,
                'user_id'       => $user->id,
                'type'          => 'electricity',
                'channel'       => 'ClubKonnect',
                'provider'      => $order['company_name'],
                'phone'         => $order['phone'],
                'recipient'     => $order['meter'],
                'amount'        => $total,
                'status'        => 'pending',
                'balance_after' => $wallet->balance,
                'service_name'  => 'Electricity',
                'description'   => "{$order['company_name']} {$order['meter_type_name']} meter {$order['meter']}",
                'response'      => [
                    'meter_amount' => $order['amount'],
                    'fee'          => $order['fee'],
                    'fee_percent'  => $order['percent'],
                    'company'      => $order['company'],
                    'meter_type'   => $order['meter_type'],
                ],
            ]);
        }, 3);

        if (!$isNew) {
            return $transaction;
        }

        $reply = $this->api->buy(
            $order['company'], $order['meter_type'], $order['meter'],
            $order['amount'], $order['phone'], $reference
        );

        return $this->settle($transaction->id, $this->outcomeOfPurchase($reply), $reply);
    }

    /** Ask ClubKonnect what happened to a pending order and apply the answer. */
    public function reconcile(Transaction $transaction): Transaction
    {
        if ($transaction->status !== 'pending' || !$this->canSettle($transaction)) {
            return $transaction;
        }

        $reply = $this->api->query($transaction->request_id, $transaction->reference);

        return $this->settle($transaction->id, $this->outcomeOfQuery($reply), $reply);
    }

    /**
     * Older pending rows are settled only if the wallet was really debited for
     * them, which the old code did only for orders ClubKonnect accepted.
     */
    public function canSettle(Transaction $transaction): bool
    {
        if (str_starts_with((string) $transaction->reference, self::PREFIX)) {
            return true;
        }

        $reply = $this->details($transaction);

        return in_array($this->status($reply), ['ORDER_RECEIVED', 'ORDER_COMPLETED', 'SUCCESS'], true)
            || in_array($this->code($reply), ['100', '200'], true);
    }

    /** Return the money for a pending order. Only for orders confirmed as not delivered. */
    public function refund(int $transactionId): Transaction
    {
        return $this->settle($transactionId, 'failed', []);
    }

    public function details(Transaction $transaction): array
    {
        $data = $transaction->response;

        // Older rows were JSON encoded twice.
        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        return is_array($data) ? $data : [];
    }

    private function settle(int $transactionId, string $outcome, array $reply): Transaction
    {
        return DB::transaction(function () use ($transactionId, $outcome, $reply) {
            $transaction = Transaction::whereKey($transactionId)->lockForUpdate()->firstOrFail();

            if ($transaction->status !== 'pending') {
                return $transaction;
            }

            $details = $this->details($transaction);
            $orderId = (string) ($reply['orderid'] ?? $reply['OrderID'] ?? '');
            $token = (string) ($reply['metertoken'] ?? $reply['token'] ?? '');

            if ($orderId !== '') {
                $transaction->request_id = $orderId;
            }
            if ($token !== '') {
                $details['token'] = $token;
            }
            if ($reply !== []) {
                $details['provider_status'] = $this->status($reply);
                $details['provider_status_code'] = $this->code($reply);
            }

            if ($outcome === 'success') {
                $transaction->status = 'success';
            } elseif ($outcome === 'failed') {
                $wallet = Wallet::where('user_id', $transaction->user_id)->lockForUpdate()->first();

                if (!$wallet) {
                    Log::error('Electricity refund waiting: wallet not found', ['reference' => $transaction->reference]);
                } else {
                    $wallet->increment('balance', $transaction->amount);
                    $transaction->status = 'failed';

                    Transaction::create([
                        'reference'     => 'REF_' . strtoupper(Str::random(12)),
                        'user_id'       => $transaction->user_id,
                        'type'          => 'credit',
                        'channel'       => 'Refund',
                        'provider'      => $transaction->provider,
                        'amount'        => $transaction->amount,
                        'status'        => 'success',
                        'balance_after' => $wallet->balance,
                        'description'   => 'Electricity refund for ' . $transaction->reference,
                    ]);
                }
            }

            $transaction->response = $details;
            $transaction->save();

            return $transaction;
        }, 3);
    }

    /** A direct reply to a purchase: a named rejection means nothing was ordered. */
    private function outcomeOfPurchase(array $reply): string
    {
        if (preg_match('/^(INVALID_|MISSING_)|NOT_AVAILABLE|INSUFFICIENT|MINIM|MAXIM/', $this->status($reply))) {
            return 'failed';
        }

        return $this->outcomeOfQuery($reply);
    }

    /** A status check: an error here is about the check, never about the order. */
    private function outcomeOfQuery(array $reply): string
    {
        $status = $this->status($reply);

        if (in_array($status, self::CANCELLED, true)) {
            return 'failed';
        }

        if (in_array($status, self::COMPLETED, true) || ($status === '' && $this->code($reply) === '200')) {
            return 'success';
        }

        return 'pending';
    }

    private function status(array $reply): string
    {
        return strtoupper(trim((string) ($reply['orderstatus'] ?? $reply['status'] ?? $reply['Status'] ?? '')));
    }

    private function code(array $reply): string
    {
        return (string) ($reply['statuscode'] ?? $reply['StatusCode'] ?? '');
    }
}
