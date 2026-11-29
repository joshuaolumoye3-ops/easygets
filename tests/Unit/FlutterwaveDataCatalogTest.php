<?php

namespace Tests\Unit;

use App\Services\Flutterwave\FlutterwaveClient;
use App\Services\FlutterwaveDataCatalog;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FlutterwaveDataCatalogTest extends TestCase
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

    public function test_it_maps_current_flutterwave_mobile_data_items_to_network_plan_records(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/top-bill-categories*' => Http::response([
                'status' => 'success',
                'data' => [['code' => 'MOBILEDATA', 'name' => 'Mobile Data Service']],
            ]),
            'api.flutterwave.com/v3/bills/MOBILEDATA/billers*' => Http::response([
                'status' => 'success',
                'data' => [
                    ['name' => 'MTN Data Bundles', 'biller_code' => 'BIL108'],
                    ['name' => '9Mobile Data Bundles', 'biller_code' => 'BIL111'],
                    ['name' => 'DSTV', 'biller_code' => 'BIL119'],
                ],
            ]),
            'api.flutterwave.com/v3/billers/BIL108/items' => Http::response([
                'status' => 'success',
                'data' => [[
                    'item_code' => 'MD142',
                    'name' => 'MTN 200 MB DATA BUNDLE',
                    'short_name' => 'MTN 200MB',
                    'amount' => 200,
                ]],
            ]),
            'api.flutterwave.com/v3/billers/BIL111/items' => Http::response([
                'status' => 'success',
                'data' => [[
                    'item_code' => 'MD154',
                    'name' => '9MOBILE 1.5GB data bundle',
                    'amount' => 1000,
                ]],
            ]),
        ]);

        $result = (new FlutterwaveDataCatalog(new FlutterwaveClient))->plans();

        $this->assertTrue($result['ok']);
        $this->assertCount(2, $result['plans']);
        $mtnPlan = collect($result['plans'])->firstWhere('product_code', 'BIL108_MD142');
        $nineMobilePlan = collect($result['plans'])->firstWhere('product_code', 'BIL111_MD154');
        $this->assertSame([
            'product_code' => 'BIL108_MD142',
            'biller_code' => 'BIL108',
            'item_code' => 'MD142',
            'type' => 'MTN 200 MB DATA BUNDLE',
            'network' => 'mtn',
            'name' => 'MTN 200MB',
            'api_price' => 200.0,
            'plan_type' => 'Other',
        ], $mtnPlan);
        $this->assertSame('9mobile', $nineMobilePlan['network']);
        $this->assertSame('Other', $nineMobilePlan['plan_type']);

        Http::assertSent(fn (Request $request) =>
            $request->method() === 'GET'
            && $request->url() === 'https://api.flutterwave.com/v3/billers/BIL108/items'
            && $request->hasHeader('Authorization', 'Bearer test-secret')
        );
    }

    public function test_it_does_not_cache_an_unavailable_catalog(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/top-bill-categories*' => Http::response(['status' => 'error'], 503),
        ]);

        $result = (new FlutterwaveDataCatalog(new FlutterwaveClient))->plans();

        $this->assertFalse($result['ok']);
        $this->assertSame([], $result['plans']);
        $this->assertFalse(Cache::has('flutterwave:data-catalog:v1'));
    }
}
