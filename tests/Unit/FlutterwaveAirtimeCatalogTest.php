<?php

namespace Tests\Unit;

use App\Services\Flutterwave\FlutterwaveClient;
use App\Services\FlutterwaveAirtimeCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FlutterwaveAirtimeCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.flutterwave.base_url' => 'https://api.flutterwave.com/v3',
            'services.flutterwave.secret_key' => 'test-secret',
        ]);
        Cache::flush();
    }

    public function test_it_maps_nigerian_airtime_billers_by_network(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/top-bill-categories*' => Http::response([
                'status' => 'success',
                'data' => [['code' => 'AIRTIME', 'name' => 'Airtime']],
            ]),
            'api.flutterwave.com/v3/bills/AIRTIME/billers*' => Http::response([
                'status' => 'success',
                'data' => [
                    ['name' => 'MTN Airtime', 'biller_code' => 'BIL099'],
                    ['name' => 'GLO Airtime', 'biller_code' => 'BIL100'],
                    ['name' => 'AIRTEL Airtime', 'biller_code' => 'BIL101'],
                    ['name' => '9MOBILE Airtime', 'biller_code' => 'BIL102'],
                ],
            ]),
            'api.flutterwave.com/v3/billers/BIL099/items' => Http::response([
                'status' => 'success', 'data' => [['item_code' => 'AT099', 'name' => 'MTN Airtime Top Up', 'is_airtime' => true]],
            ]),
            'api.flutterwave.com/v3/billers/BIL100/items' => Http::response([
                'status' => 'success', 'data' => [['item_code' => 'AT100', 'name' => 'GLO Airtime Top Up', 'is_airtime' => true]],
            ]),
            'api.flutterwave.com/v3/billers/BIL101/items' => Http::response([
                'status' => 'success', 'data' => [['item_code' => 'AT101', 'name' => 'AIRTEL Airtime Top Up', 'is_airtime' => true]],
            ]),
            'api.flutterwave.com/v3/billers/BIL102/items' => Http::response([
                'status' => 'success', 'data' => [['item_code' => 'AT102', 'name' => '9MOBILE Airtime Top Up', 'is_airtime' => true]],
            ]),
        ]);

        $catalog = new FlutterwaveAirtimeCatalog(new FlutterwaveClient);
        $result = $catalog->networks();

        $this->assertTrue($result['ok']);
        $this->assertSame(['9mobile', 'airtel', 'glo', 'mtn'], array_keys($result['networks']));
        $this->assertSame('BIL099', $result['networks']['mtn']['biller_code']);
        $this->assertSame('AT099', $result['networks']['mtn']['item_code']);
    }

    public function test_it_does_not_cache_an_unavailable_catalog(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/top-bill-categories*' => Http::response(['status' => 'error'], 503),
        ]);

        $catalog = new FlutterwaveAirtimeCatalog(new FlutterwaveClient);
        $result = $catalog->networks();

        $this->assertFalse($result['ok']);
        $this->assertSame([], $result['networks']);
        $this->assertFalse(Cache::has('flutterwave:airtime-catalog:v1'));
    }
}
