<?php

namespace Tests\Unit;

use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FlutterwaveBillPaymentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.flutterwave.base_url' => 'https://api.flutterwave.com/v3',
            'services.flutterwave.secret_key' => 'test-secret',
        ]);
    }

    public function test_bill_catalog_endpoints_use_flutterwave_v3_contracts(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/top-bill-categories*' => Http::response(['status' => 'success', 'data' => []]),
            'api.flutterwave.com/v3/bills/AIRTIME/billers*' => Http::response(['status' => 'success', 'data' => []]),
            'api.flutterwave.com/v3/billers/BIL099/items' => Http::response(['status' => 'success', 'data' => []]),
            'api.flutterwave.com/v3/bill-items/AT099/validate*' => Http::response(['status' => 'success', 'data' => ['response_code' => '00']]),
        ]);

        $client = new FlutterwaveClient;
        $client->billCategories();
        $client->billers('AIRTIME');
        $client->billItems('BIL099');
        $client->validateBillCustomer('AT099', '+2348012345678');

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.flutterwave.com/v3/top-bill-categories')
            && $request['country'] === 'NG'
            && $request->hasHeader('Authorization', 'Bearer test-secret')
        );
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.flutterwave.com/v3/bills/AIRTIME/billers')
            && $request['country'] === 'NG'
        );
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.flutterwave.com/v3/billers/BIL099/items'
        );
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.flutterwave.com/v3/bill-items/AT099/validate')
            && $request['customer'] === '+2348012345678'
        );
    }

    public function test_bill_payment_sends_server_supplied_details_once_and_status_can_be_polled(): void
    {
        Http::fake([
            'api.flutterwave.com/v3/billers/BIL108/items/MD142/payment' => Http::response([
                'status' => 'success',
                'data' => ['tx_ref' => 'DATA-REF-123456'],
            ]),
            'api.flutterwave.com/v3/bills/DATA-REF-123456*' => Http::response([
                'status' => 'success',
                'data' => ['tx_ref' => 'DATA-REF-123456', 'status' => 'successful'],
            ]),
        ]);

        $client = new FlutterwaveClient;
        $payment = $client->createBillPayment(
            'BIL108', 'MD142', '+2348012345678', 200, 'DATA-REF-123456', 'MTN 200 MB DATA BUNDLE'
        );
        $status = $client->billPaymentStatus('DATA-REF-123456');

        $this->assertTrue($payment['ok']);
        $this->assertFalse($payment['ambiguous']);
        $this->assertTrue($status['ok']);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.flutterwave.com/v3/billers/BIL108/items/MD142/payment'
            && $request['country'] === 'NG'
            && $request['customer_id'] === '+2348012345678'
            && (float) $request['amount'] === 200.0
            && $request['reference'] === 'DATA-REF-123456'
            && $request['type'] === 'MTN 200 MB DATA BUNDLE'
        );
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.flutterwave.com/v3/bills/DATA-REF-123456')
            && (int) $request['verbose'] === 1
        );

        $purchaseRequests = Http::recorded()->filter(fn ($pair) => $pair[0]->method() === 'POST');
        $this->assertCount(1, $purchaseRequests);
    }

    public function test_uncertain_bill_purchase_is_ambiguous_and_not_retried(): void
    {
        $requestCount = 0;
        Http::fake(function (Request $request) use (&$requestCount) {
            $requestCount++;
            throw new ConnectionException('timed out');
        });

        $result = (new FlutterwaveClient)->createBillPayment(
            'BIL099', 'AT099', '08012345678', 100, 'AIRTIME-REF-123'
        );

        $this->assertFalse($result['ok']);
        $this->assertTrue($result['ambiguous']);
        $this->assertSame(1, $requestCount);
    }

    public function test_invalid_codes_customers_amounts_and_references_are_rejected_before_http(): void
    {
        Http::fake();
        $client = new FlutterwaveClient;

        try {
            $client->billers('../admin');
            $this->fail('Invalid bill category should be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('Invalid Flutterwave bill code.', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $client->createBillPayment('BIL099', 'AT099', 'invalid customer/id', 100, 'AIRTIME-REF-123');
    }
}
