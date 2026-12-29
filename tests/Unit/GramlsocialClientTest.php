<?php

namespace Tests\Unit;

use App\Services\GramlsocialApiException;
use App\Services\GramlsocialClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GramlsocialClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gramlsocial.base_url' => 'https://gramlsocial.com/api/v1',
            'services.gramlsocial.api_key' => 'test-api-key',
        ]);
    }

    public function test_it_sends_the_server_api_key_and_idempotency_key_and_keeps_accepted_orders_unmodified(): void
    {
        Http::fake([
            'gramlsocial.com/api/v1/purchase' => Http::response([
                'status' => 'success',
                'data' => [
                    'order_id' => 'G-100',
                    'status' => 'pending',
                    'quantity' => 2,
                ],
            ], 202),
        ]);

        $result = (new GramlsocialClient())->purchase('44', 2, 'easygets-order-token');

        $this->assertSame('pending', $result['data']['status']);
        Http::assertSent(fn (Request $request) =>
            $request->method() === 'POST'
            && $request->url() === 'https://gramlsocial.com/api/v1/purchase'
            && $request->hasHeader('X-API-Key', 'test-api-key')
            && $request->hasHeader('Idempotency-Key', 'easygets-order-token')
            && $request['product_id'] === '44'
            && $request['quantity'] === 2
        );
    }

    public function test_it_marks_server_failures_as_uncertain_instead_of_retrying_them(): void
    {
        Http::fake([
            'gramlsocial.com/api/v1/purchase' => Http::response(['message' => 'Unavailable'], 503),
        ]);

        try {
            (new GramlsocialClient())->purchase('44', 1, 'easygets-order-token');
            $this->fail('Expected the provider error to be reported.');
        } catch (GramlsocialApiException $exception) {
            $this->assertSame(503, $exception->httpStatus);
            $this->assertTrue($exception->uncertain);
        }

        Http::assertSentCount(1);
    }

    public function test_it_marks_confirmed_client_rejections_as_definitive(): void
    {
        Http::fake([
            'gramlsocial.com/api/v1/purchase' => Http::response(['status' => 'refunded'], 400),
        ]);

        try {
            (new GramlsocialClient())->purchase('44', 1, 'easygets-order-token');
            $this->fail('Expected the provider rejection to be reported.');
        } catch (GramlsocialApiException $exception) {
            $this->assertSame(400, $exception->httpStatus);
            $this->assertFalse($exception->uncertain);
        }
    }

    public function test_it_refuses_to_make_requests_without_a_configured_server_key(): void
    {
        config(['services.gramlsocial.api_key' => '']);

        try {
            (new GramlsocialClient())->products();
            $this->fail('Expected missing credentials to be rejected.');
        } catch (GramlsocialApiException $exception) {
            $this->assertFalse($exception->uncertain);
        }

        Http::assertNothingSent();
    }
}
