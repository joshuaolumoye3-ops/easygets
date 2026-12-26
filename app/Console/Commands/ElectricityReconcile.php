<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\Electricity\ElectricityPurchaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ElectricityReconcile extends Command
{
    protected $signature = 'electricity:reconcile
        {--limit=50 : Orders to check per run}
        {--refund= : Refund one pending reference confirmed as NOT delivered}
        {--complete= : Close one pending reference confirmed as delivered}
        {--token= : Meter token to save with --complete}
        {--old : Only list pending orders from the previous supplier}';

    protected $description = 'Check pending electricity orders and missing tokens';

    public function handle(ElectricityPurchaseService $purchases): int
    {
        $pending = Transaction::where('type', 'electricity')->where('status', 'pending');
        $current = ElectricityPurchaseService::CHANNEL;

        if ($this->option('old')) {
            $this->table(['Reference', 'User', 'Amount', 'Created'], (clone $pending)
                ->where(fn ($q) => $q->where('channel', '!=', $current)->orWhereNull('channel'))
                ->get()->map(fn ($t) => [$t->reference, $t->user_id, $t->amount, (string) $t->created_at])->all());

            return self::SUCCESS;
        }

        if ($reference = $this->option('refund') ?: $this->option('complete')) {
            $transaction = (clone $pending)->where('reference', $reference)->first();

            if (!$transaction || !$purchases->canSettle($transaction)) {
                $this->error('No pending order with that reference can be settled.');

                return self::FAILURE;
            }

            $refund = (bool) $this->option('refund');
            $question = $refund
                ? "Have you checked on the supplier dashboard that {$reference} was NOT delivered? Refund {$transaction->amount}?"
                : "Have you checked on the supplier dashboard that {$reference} WAS delivered?";

            if ($this->confirm($question)) {
                $result = $refund
                    ? $purchases->refund($transaction->id)
                    : $purchases->complete($transaction->id, (string) $this->option('token'));
                $this->info('Status: ' . $result->status);
            }

            return self::SUCCESS;
        }

        $orders = Transaction::where('type', 'electricity')
            ->where('channel', $current)
            ->where('created_at', '<', now()->subMinute())
            ->where(fn ($q) => $q->where('status', 'pending')
                // Completed orders are only looked at again while a token may still arrive.
                ->orWhere(fn ($q) => $q->where('status', 'success')->where('created_at', '>', now()->subDay())))
            // Least recently checked first, so stuck orders cannot block newer ones.
            ->orderBy('updated_at')
            ->get()
            ->filter(fn ($t) => $purchases->needsCheck($t))
            ->take((int) $this->option('limit'));

        foreach ($orders as $order) {
            $result = $purchases->reconcile($order);
            $this->line("{$order->reference}: {$result->status}");

            if ($purchases->needsCheck($result)) {
                $result->touch();

                // Once an hour per order, not on every run.
                if ($result->created_at->lt(now()->subHours(2)) && Cache::add('electricity:stuck:' . $result->id, true, now()->addHour())) {
                    Log::warning('Electricity order unresolved for over 2 hours', ['reference' => $order->reference]);
                }
            }
        }

        return self::SUCCESS;
    }
}
