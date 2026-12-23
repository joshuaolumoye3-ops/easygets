<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\Electricity\ElectricityPurchaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ElectricityReconcile extends Command
{
    protected $signature = 'electricity:reconcile
        {--limit=50 : Orders to check per run}
        {--refund= : Refund one pending reference that ClubKonnect confirms was not delivered}
        {--old : Only list pending orders created before this update}';

    protected $description = 'Check pending electricity orders with ClubKonnect';

    public function handle(ElectricityPurchaseService $purchases): int
    {
        $pending = Transaction::where('type', 'electricity')->where('status', 'pending');
        $new = ElectricityPurchaseService::PREFIX . '%';

        if ($this->option('old')) {
            $this->table(['Reference', 'User', 'Amount', 'Created'], (clone $pending)->where('reference', 'not like', $new)
                ->get()->map(fn ($t) => [$t->reference, $t->user_id, $t->amount, (string) $t->created_at])->all());

            return self::SUCCESS;
        }

        if ($reference = $this->option('refund')) {
            $transaction = (clone $pending)->where('reference', $reference)->first();

            if (!$transaction || !$purchases->canSettle($transaction)) {
                $this->error('No refundable pending order has that reference.');

                return self::FAILURE;
            }

            if ($this->confirm("Have you checked on ClubKonnect that {$reference} was NOT delivered? Refund {$transaction->amount}?")) {
                $this->info('Status: ' . $purchases->refund($transaction->id)->status);
            }

            return self::SUCCESS;
        }

        $orders = $pending->where('reference', 'like', $new)
            ->where('created_at', '<', now()->subMinute())
            // Least recently checked first, so stuck orders cannot block newer ones.
            ->orderBy('updated_at')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($orders as $order) {
            $result = $purchases->reconcile($order);
            $this->line("{$order->reference}: {$result->status}");

            if ($result->status === 'pending') {
                $result->touch();

                if ($result->created_at->lt(now()->subHours(2))) {
                    Log::warning('Electricity order pending for over 2 hours', ['reference' => $order->reference]);
                }
            }
        }

        return self::SUCCESS;
    }
}
