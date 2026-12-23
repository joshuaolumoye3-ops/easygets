<?php

namespace App\Console\Commands;

use App\Services\Electricity\ClubKonnectElectricity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ElectricityCheck extends Command
{
    protected $signature = 'electricity:check {--company= : e.g. 02} {--meter=} {--type=01}';

    protected $description = 'Show what ClubKonnect answers from this server. Buys nothing.';

    public function handle(ClubKonnectElectricity $api): int
    {
        $this->line('Credentials: ' . ($api->configured() ? 'set' : 'MISSING (CLUBKONNECT_USERID / CLUBKONNECT_APIKEY)'));
        $this->line('Callback URL: ' . route('electricity.callback'));

        $companies = $api->fetchCatalog();
        $this->line('Company list: ' . ($companies ? count($companies) . ' companies' : 'FAILED (see storage/logs/laravel.log)'));

        if ($companies) {
            Cache::forget('electricity:catalog');
            Cache::forget('electricity:catalog:failed');
        }

        // A status check for an order that does not exist shows whether the account is accepted.
        $reply = $api->query(null, 'ELEC_CHECK_' . time());
        $this->line('Account reply: ' . ($reply ? json_encode($reply) : 'none'));

        if ($this->option('meter')) {
            $this->line('Meter reply: ' . json_encode($api->verifyMeter(
                (string) $this->option('company'), (string) $this->option('meter'), (string) $this->option('type')
            )));
        }

        return $companies ? self::SUCCESS : self::FAILURE;
    }
}
