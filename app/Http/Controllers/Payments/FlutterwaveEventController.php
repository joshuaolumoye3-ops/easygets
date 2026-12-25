<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Electricity\ElectricityPurchaseService;
use App\Services\Electricity\FlutterwaveElectricity;
use App\Services\FlutterwaveCablePurchaseService;
use App\Services\Payments\FlutterwaveInflowProcessor;
use App\Services\Payments\FlutterwavePayoutService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Single public endpoint for Flutterwave webhooks:
 *   charge.completed    -> deposit into a dedicated account
 *   transfer.completed  -> final status of a gift-card withdrawal payout
 *   singlebillpayment.status -> result of an electricity or cable TV order
 *
 * Security layers:
 *   1. Shared-secret header (`verif-hash`) compared in constant time.
 *   2. Idempotency table so replays are no-ops.
 *   3. Money-moving data is re-fetched from Flutterwave's API by the services — the body is never trusted.
 *   4. Nothing sensitive (payload, secret, signature) is written to logs.
 */
class FlutterwaveEventController extends Controller
{
    public function handle(Request $request, FlutterwaveInflowProcessor $inflow, FlutterwavePayoutService $payouts)
    {
        $secret = (string) config('services.flutterwave.secret_hash');

        if ($secret === '') {
            Log::critical('Flutterwave webhook rejected: services.flutterwave.secret_hash is not configured.');
            return response('Server misconfigured', 500);
        }

        if (!hash_equals($secret, (string) $request->header('verif-hash', ''))) {
            Log::warning('Flutterwave webhook: invalid signature', ['ip' => $request->ip()]);
            return response('Unauthorized', 401);
        }

        $payload = $request->json()->all();
        $event   = (string) ($payload['event'] ?? '');
        $data    = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if ($event === 'singlebillpayment.status') {
            return $this->billResult($data);
        }
        if (!in_array($event, ['charge.completed', 'transfer.completed'], true)) {
            return response('Ignored', 200);
        }
        if (empty($data['id'])) {
            Log::error('Flutterwave webhook missing transaction or transfer ID', [
                'event' => $event, 'data_keys' => array_keys($data),
            ]);
            return response('Missing event ID', 500);
        }

        // ── Idempotency ───────────────────────────────────────────────────
        $key = substr(sprintf('%s:%s:%s', $event, $data['id'], strtoupper((string) ($data['status'] ?? ''))), 0, 120);

        $row = DB::table('flutterwave_webhook_events')->where('event_key', $key)->first();
        if ($row && $row->processed_at) {
            return response('Duplicate', 200);
        }
        if (!$row) {
            try {
                DB::table('flutterwave_webhook_events')->insert([
                    'event_key' => $key, 'event' => $event, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (QueryException $e) {
                // concurrent identical delivery — downstream processing is idempotent too
            }
        }

        try {
            $result = $event === 'charge.completed'
                ? $inflow->handleChargeCompleted($data)
                : $payouts->applyTransferEvent($data);

            $resultStatus = (string) ($result['status'] ?? 'unknown');
            if (in_array($resultStatus, ['unmatched', 'rejected'], true)) {
                // Keep the idempotency row unprocessed so a provider retry can
                // succeed after a transient verification/account-matching issue.
                Log::error('Flutterwave webhook requires retry or reconciliation', [
                    'event' => $event, 'id' => $data['id'], 'result' => $resultStatus,
                ]);
                return response('Deposit not resolved', 500);
            }

            DB::table('flutterwave_webhook_events')->where('event_key', $key)
                ->update(['processed_at' => now(), 'updated_at' => now()]);

            Log::info('Flutterwave webhook processed', [
                'event' => $event, 'id' => $data['id'], 'result' => $resultStatus,
            ]);

            return response('OK', 200);
        } catch (\Throwable $e) {
            // 500 => Flutterwave retries (3x, 30 min apart). Safe: all handlers are idempotent.
            Log::error('Flutterwave webhook failed', ['event' => $event, 'id' => $data['id'], 'error' => $e->getMessage()]);
            return response('Internal error', 500);
        }
    }

    /** Electricity and cable only; other bill notices are acknowledged and left alone. */
    private function billResult(array $data)
    {
        $reference = (string) ($data['customer_reference'] ?? '');

        if (!preg_match('/^(ELEC|CABLE)_(\d+)_[a-f0-9]+$/D', $reference, $match)) {
            return response('Ignored', 200);
        }

        // Field names only, so no meter token or customer detail reaches the log.
        Log::info('Flutterwave bill notice', [
            'reference' => $reference, 'status' => (string) ($data['status'] ?? ''), 'fields' => array_keys($data),
        ]);

        try {
            $transaction = Transaction::where('reference', $reference)->first();

            if (!$transaction) {
                return response('Ignored', 200);
            }

            if ($match[1] === 'ELEC') {
                app(ElectricityPurchaseService::class)->applyNotice(
                    $transaction, (string) ($data['status'] ?? ''), (string) ($data['tx_ref'] ?? ''),
                    FlutterwaveElectricity::token($data)
                );
            } elseif ($user = User::find($transaction->user_id)) {
                app(FlutterwaveCablePurchaseService::class)->applyNotice($user, $reference, (string) ($data['status'] ?? ''));
            }

            return response('OK', 200);
        } catch (\Throwable $e) {
            // 500 => Flutterwave retries; both handlers are safe to repeat.
            Log::error('Flutterwave bill notice failed', ['reference' => $reference, 'error' => $e->getMessage()]);

            return response('Internal error', 500);
        }
    }
}
