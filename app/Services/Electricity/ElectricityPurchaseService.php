<?php

namespace App\Services\Electricity;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Electricity purchase life cycle: debit, pay through Flutterwave, then settle.
 *
 * The rule throughout: money is returned only when Flutterwave clearly says the
 * order was not fulfilled. Anything unclear stays pending and is checked again.
 */
class ElectricityPurchaseService
{
    public const PREFIX = 'ELEC_';
    public const CHANNEL = 'Flutterwave';

    public function __construct(private FlutterwaveElectricity $api)
    {
    }

    /**
     * @param array{token:string,company_name:string,product:array,meter:string,phone:string,
     *              amount:float,fee:float,percent:float} $order
     * @return Transaction|null null when the wallet cannot cover the total
     */
    public function purchase(User $user, array $order): ?Transaction
    {
        $reference = $this->reference($user, $order['token']);
        $total = round($order['amount'] + $order['fee'], 2);
        $product = $order['product'];
        $isNew = false;

        $transaction = DB::transaction(function () use ($user, $order, $product, $reference, $total, &$isNew) {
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
                'channel'       => self::CHANNEL,
                'provider'      => $order['company_name'],
                'phone'         => $order['phone'],
                'recipient'     => $order['meter'],
                'amount'        => $total,
                'status'        => 'pending',
                'balance_after' => $wallet->balance,
                'service_name'  => 'Electricity',
                'description'   => "{$order['company_name']} {$product['type']} meter {$order['meter']}",
                'response'      => [
                    'meter_amount' => $order['amount'],
                    'fee'          => $order['fee'],
                    'fee_percent'  => $order['percent'],
                    'meter_type'   => $product['type'],
                    'biller_code'  => $product['biller_code'],
                    'item_code'    => $product['item_code'],
                ],
            ]);
        }, 3);

        if (!$isNew) {
            return $transaction;
        }

        $reply = $this->api->pay($product, $order['meter'], $order['amount'], $reference);
        $data = is_array($reply['data']) ? $reply['data'] : [];
        $txRef = (string) ($data['tx_ref'] ?? '');

        if (!$reply['ok'] && !$reply['ambiguous'] && !($reply['pending'] ?? false)) {
            Log::error('Electricity payment not accepted', [
                'reference' => $reference, 'http' => $reply['http'], 'message' => $reply['message'],
            ]);

            return $this->settle($transaction->id, 'failed');
        }

        if (!$reply['ok']) {
            Log::info('Electricity payment waiting for Flutterwave', [
                'reference' => $reference, 'http' => $reply['http'], 'message' => $reply['message'], 'tx_ref' => $txRef,
            ]);
        }

        // Accepted is not delivered: only a token in this reply proves delivery.
        $token = FlutterwaveElectricity::token($data);
        $this->settle($transaction->id, $token !== '' ? 'successful' : 'pending', $token, $txRef);

        return $this->reconcile($transaction->fresh());
    }

    public function reference(User $user, string $clientToken): string
    {
        return self::PREFIX . $user->id . '_' . substr(hash('sha256', $user->id . '|' . $clientToken), 0, 16);
    }

    /** Ask Flutterwave about a pending order, or about a prepaid order still waiting for its token. */
    public function reconcile(Transaction $transaction): Transaction
    {
        if ($transaction->channel !== self::CHANNEL || !$this->needsCheck($transaction)) {
            return $transaction;
        }

        $answer = $this->api->status($transaction->reference, (string) ($this->details($transaction)['flw_tx_ref'] ?? ''));

        return $this->settle($transaction->id, $answer['state'], $answer['token']);
    }

    public function needsCheck(Transaction $transaction): bool
    {
        if ($transaction->status === 'pending') {
            return true;
        }

        $details = $this->details($transaction);

        return $transaction->status === 'success'
            && ($details['meter_type'] ?? '') === 'Prepaid'
            && empty($details['token']);
    }

    /** A bill notice from Flutterwave, already checked to carry our secret hash. */
    public function applyNotice(Transaction $transaction, string $status, string $txRef, string $token = ''): Transaction
    {
        if ($transaction->channel !== self::CHANNEL) {
            return $transaction;
        }

        if ($transaction->status === 'failed' && FlutterwaveElectricity::state($status) === 'successful') {
            Log::critical('Electricity: Flutterwave delivered an order that was already refunded', ['reference' => $transaction->reference]);
        }

        $known = (string) ($this->details($transaction)['flw_tx_ref'] ?? '');
        $state = FlutterwaveElectricity::state($status);
        $answer = $this->api->status($transaction->reference, $known ?: $txRef);

        // A delivered order is never refunded, whatever a later notice says.
        if ($state === 'failed' && $answer['state'] === 'successful') {
            Log::critical('Electricity: failure notice for an order Flutterwave shows as delivered', ['reference' => $transaction->reference]);

            return $this->settle($transaction->id, 'successful', $answer['token'], $txRef);
        }

        if ($state === 'failed' && $transaction->status === 'success') {
            Log::critical('Electricity: failure notice for a completed order, check it on Flutterwave', ['reference' => $transaction->reference]);
        }

        return $this->settle($transaction->id, $state === 'pending' ? $answer['state'] : $state, $answer['token'] ?: $token, $txRef);
    }

    /**
     * Older pending rows can be settled by hand only if the wallet was really
     * debited, which the earliest code did only for accepted orders.
     */
    public function canSettle(Transaction $transaction): bool
    {
        if (str_starts_with((string) $transaction->reference, self::PREFIX)) {
            return true;
        }

        $reply = $this->details($transaction);
        $status = strtoupper((string) ($reply['orderstatus'] ?? $reply['status'] ?? ''));

        return in_array($status, ['ORDER_RECEIVED', 'ORDER_COMPLETED', 'SUCCESS'], true)
            || in_array((string) ($reply['statuscode'] ?? ''), ['100', '200'], true);
    }

    /** Return the money for a pending order. Only for orders confirmed as not delivered. */
    public function refund(int $transactionId): Transaction
    {
        return $this->settle($transactionId, 'failed');
    }

    /** Close a pending order confirmed as delivered on the supplier's dashboard. */
    public function complete(int $transactionId, string $token = ''): Transaction
    {
        return $this->settle($transactionId, 'successful', $token);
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

    private function settle(int $transactionId, string $state, string $token = '', string $txRef = ''): Transaction
    {
        return DB::transaction(function () use ($transactionId, $state, $token, $txRef) {
            $transaction = Transaction::whereKey($transactionId)->lockForUpdate()->firstOrFail();
            $details = $this->details($transaction);

            if ($transaction->status === 'failed') {
                return $transaction;
            }

            if ($txRef !== '' && empty($details['flw_tx_ref'])) {
                $details['flw_tx_ref'] = $txRef;
            }
            if ($token !== '') {
                $details['token'] = $token;
            }

            if ($transaction->status === 'pending') {
                if ($state === 'successful') {
                    $transaction->status = 'success';
                } elseif ($state === 'failed') {
                    $this->returnMoney($transaction);
                }
            }

            $transaction->response = $details;
            $transaction->save();

            return $transaction;
        }, 3);
    }

    private function returnMoney(Transaction $transaction): void
    {
        $wallet = Wallet::where('user_id', $transaction->user_id)->lockForUpdate()->first();

        if (!$wallet) {
            Log::error('Electricity refund waiting: wallet not found', ['reference' => $transaction->reference]);

            return;
        }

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
