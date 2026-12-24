<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Models\User;
use App\Services\FlutterwaveCablePurchaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Settles cable orders still pending after the customer has left the page. */
class CableReconcile extends Command
{
    protected $signature = 'cable:reconcile';

    protected $description = 'Check pending cable TV orders and apply the result';

    public function handle(FlutterwaveCablePurchaseService $purchases): int
    {
        $pending = Transaction::where('type', 'cable')
            ->where('channel', 'Flutterwave')
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subDays(3))
            ->where('created_at', '<=', now()->subMinutes(2))
            ->oldest()
            ->limit(50)
            ->get();

        foreach ($pending as $transaction) {
            $user = User::find($transaction->user_id);
            if (! $user) {
                continue;
            }

            try {
                $purchases->sync($user, $transaction->reference);
            } catch (\Throwable $e) {
                Log::error('Cable reconcile failed', ['reference' => $transaction->reference, 'error' => $e->getMessage()]);
            }
        }

        $this->info('Checked ' . $pending->count() . ' pending cable order(s).');

        return self::SUCCESS;
    }
}
