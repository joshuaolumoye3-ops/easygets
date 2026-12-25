<?php

namespace App\Console\Commands;

use App\Models\Service;
use App\Services\Flutterwave\FlutterwaveClient;
use App\Services\FlutterwaveCableCatalog;
use Illuminate\Console\Command;

/** Shows exactly what Flutterwave answers for cable TV. It buys nothing. */
class CableCheck extends Command
{
    protected $signature = 'cable:check {--smartcard= : Also verify this smartcard/IUC number} {--package= : Package code for the smartcard check} {--order= : Show the raw status of a CABLE_ reference}';

    protected $description = 'Diagnose the cable TV connection';

    public function handle(FlutterwaveClient $client, FlutterwaveCableCatalog $catalog): int
    {
        $service = Service::whereIn('slug', ['cabletv', 'cable'])->first();
        $this->line('Cable service in database: ' . ($service ? $service->slug . ($service->isActive() ? ' (active)' : ' (switched off)') : 'MISSING'));

        $balance = $client->balance();
        $this->line($balance['ok']
            ? 'Flutterwave NGN balance: ' . number_format($balance['available'], 2)
            : 'Flutterwave balance check refused: ' . $balance['message']);

        $result = $catalog->plans(true);
        if (! $result['ok']) {
            $this->error('Packages did not load: ' . $result['message']);

            return self::FAILURE;
        }

        $this->table(['Company', 'Package code', 'Name', 'Cost'], array_map(
            fn ($plan) => [$plan['provider'], $plan['product_code'], $plan['name'], number_format($plan['api_price'], 2)],
            $result['plans']
        ));

        if ($card = $this->option('smartcard')) {
            $plan = $catalog->findPlan((string) $this->option('package'));
            if (! $plan) {
                $this->error('Give --package= with a package code from the table above.');

                return self::FAILURE;
            }
            $reply = $client->validateBillCustomer($plan['item_code'], $card, $plan['biller_code']);
            $this->line(json_encode($reply, JSON_PRETTY_PRINT));
        }

        if ($reference = $this->option('order')) {
            $this->line(json_encode($client->billPaymentStatus($reference), JSON_PRETTY_PRINT));
            $this->line(json_encode($client->findBillPaymentsByReference($reference), JSON_PRETTY_PRINT));
        }

        return self::SUCCESS;
    }
}
