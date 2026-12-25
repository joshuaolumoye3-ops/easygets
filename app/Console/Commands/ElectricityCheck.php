<?php

namespace App\Console\Commands;

use App\Services\Electricity\FlutterwaveElectricity;
use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Console\Command;

class ElectricityCheck extends Command
{
    protected $signature = 'electricity:check
        {--company= : e.g. ikeja} {--meter=} {--type=prepaid}
        {--order= : Show what Flutterwave says about an ELEC_ reference}';

    protected $description = 'Show what Flutterwave answers for electricity. Buys nothing.';

    public function handle(FlutterwaveElectricity $api, FlutterwaveClient $client): int
    {
        $this->line('Flutterwave key: ' . ($api->configured() ? 'set' : 'MISSING (FLW_SECRET_KEY)'));

        $balance = $client->balance();
        $this->line($balance['ok']
            ? 'Flutterwave NGN balance: ' . number_format($balance['available'], 2)
            : 'Flutterwave balance check refused: ' . $balance['message']);

        $catalog = $api->fetchCatalog();

        if ($catalog['billers']) {
            $this->table(['Utility biller', 'Code', 'Shown to customers as'], array_map(
                fn ($b) => [$b['name'], $b['code'], $b['company'] ?? '(not shown)'],
                $catalog['billers']
            ));
        }

        if (!$catalog['companies']) {
            $this->error('Electricity companies did not load: ' . $catalog['message']);

            return self::FAILURE;
        }

        $rows = [];
        foreach ($catalog['companies'] as $company) {
            foreach ($company['products'] as $product) {
                $rows[] = [$company['code'], $product['type'], $product['id'], number_format($product['provider_fee'], 2)];
            }
        }
        $this->table(['--company', 'Meter type', 'Item', 'Supplier fee'], $rows);

        if ($meter = $this->option('meter')) {
            $company = collect($catalog['companies'])->firstWhere('code', $this->option('company'));
            $product = collect($company['products'] ?? [])
                ->first(fn ($p) => strcasecmp($p['type'], (string) $this->option('type')) === 0);

            if (!$product) {
                $this->error('Use --company= and --type= from the table above.');

                return self::FAILURE;
            }

            $this->line('Meter reply: ' . json_encode($client->validateBillCustomer($product['item_code'], $meter, $product['biller_code'])));
        }

        if ($reference = $this->option('order')) {
            $this->line('Status reply: ' . json_encode($client->billPaymentStatus($reference)));
            $this->line('Status reply (not verbose): ' . json_encode($client->billPaymentStatus($reference, false)));

            // The history can hold other customers' orders, so show only this one.
            $history = $client->findBillPaymentsByReference($reference);
            $data = is_array($history['data']) ? $history['data'] : [];
            $rows = is_array($data['transactions'] ?? null) ? $data['transactions'] : $data;
            $match = collect($rows)->first(fn ($r) => is_array($r)
                && in_array($reference, [$r['customer_reference'] ?? null, $r['reference'] ?? null, $r['tx_ref'] ?? null], true));

            $this->line('History reply: ' . json_encode([
                'ok' => $history['ok'], 'http' => $history['http'], 'message' => $history['message'],
                'fields' => array_keys($data), 'rows' => count($rows), 'this_order' => $match,
            ]));
        }

        return self::SUCCESS;
    }
}
