<?php

namespace Tests\Unit;

use App\Services\Flutterwave\FlutterwaveClient;
use App\Services\FlutterwaveCableCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FlutterwaveCableCatalogTest extends TestCase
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

    public function test_it_maps_cable_billers_and_fixed_package_items(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/top-bill-categories*' => Http::response([
                'status' => 'success',
                'data' => [['code' => 'CABLEBILLS', 'name' => 'Cable Bill Payment']],
            ]),
            'api.flutterwave.com/v3/bills/CABLEBILLS/billers*' => Http::response([
                'status' => 'success',
                'data' => [
                    ['name' => 'DSTV', 'biller_code' => 'BIL119'],
                    ['name' => 'GOTV', 'biller_code' => 'BIL120'],
                    ['name' => 'STARTIMES', 'biller_code' => 'BIL123'],
                ],
            ]),
            'api.flutterwave.com/v3/billers/BIL119/items' => Http::response([
                'status' => 'success',
                'data' => [[
                    'item_code' => 'CB141',
                    'name' => 'DSTV Access',
                    'short_name' => 'DSTV Access',
                    'amount' => 1800,
                    'label_name' => 'SmartCard Number',
                ]],
            ]),
            'api.flutterwave.com/v3/billers/BIL120/items' => Http::response([
                'status' => 'success',
                'data' => [[
                    'item_code' => 'CB201',
                    'name' => 'GOtv Smallie',
                    'short_name' => 'GOtv Smallie',
                    'amount' => 900,
                    'label_name' => 'IUC Number',
                ]],
            ]),
            'api.flutterwave.com/v3/billers/BIL123/items' => Http::response([
                'status' => 'success',
                'data' => [[
                    'item_code' => 'CB301',
                    'name' => 'Startimes Basic',
                    'short_name' => 'Startimes Basic',
                    'amount' => 1300,
                    'label_name' => 'SmartCard Number',
                ]],
            ]),
        ]);

        $catalog = new FlutterwaveCableCatalog(new FlutterwaveClient);
        $result = $catalog->plans();

        $this->assertTrue($result['ok']);
        $this->assertCount(3, $result['plans']);
        $dstv = collect($result['plans'])->firstWhere('product_code', 'BIL119_CB141');

        $this->assertSame('dstv', $dstv['provider']);
        $this->assertSame('BIL119', $dstv['biller_code']);
        $this->assertSame('CB141', $dstv['item_code']);
        $this->assertSame(1800.0, $dstv['api_price']);
        $this->assertSame('SmartCard Number', $dstv['label_name']);
    }

    public function test_it_does_not_cache_an_unavailable_catalog(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/top-bill-categories*' => Http::response(['status' => 'error'], 503),
        ]);

        $catalog = new FlutterwaveCableCatalog(new FlutterwaveClient);
        $result = $catalog->plans();

        $this->assertFalse($result['ok']);
        $this->assertSame([], $result['plans']);
        $this->assertFalse(Cache::has('flutterwave:cable-catalog:v1'));
    }
}
