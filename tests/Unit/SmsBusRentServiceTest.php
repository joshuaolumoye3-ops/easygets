<?php

namespace Tests\Unit;

use App\Services\SmsBusRentService;
use App\Services\SmsBusRentRejectedException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SmsBusRentServiceTest extends TestCase
{
    public function test_it_loads_rental_areas_using_the_configured_token(): void
    {
        config(['services.smsbus.token' => 'test-token']);
        Http::fake([
            'https://api.sms-bus.com/v1/rent/list/area*' => Http::response([
                'code' => 200,
                'data' => [['area_code' => 'US', 'unit_price' => 200, 'min_month' => 1]],
            ]),
        ]);

        $areas = (new SmsBusRentService())->areas();

        $this->assertSame('US', $areas[0]['area_code']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.sms-bus.com/v1/rent/list/area?token=test-token');
    }

    public function test_it_surfaces_provider_errors_without_accepting_failed_payloads(): void
    {
        config(['services.smsbus.token' => 'test-token']);
        Http::fake([
            'https://api.sms-bus.com/v1/rent/list/area*' => Http::response([
                'code' => 401,
                'message' => 'Wrong token!',
            ]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Wrong token!');

        (new SmsBusRentService())->areas();
    }

    public function test_it_marks_explicit_provider_rejections_as_definitive(): void
    {
        config(['services.smsbus.token' => 'test-token']);
        Http::fake([
            'https://api.sms-bus.com/v1/rent/list/area*' => Http::response([
                'code' => 50201,
                'message' => 'Balance not enough',
            ]),
        ]);

        $this->expectException(SmsBusRentRejectedException::class);
        (new SmsBusRentService())->areas();
    }

    public function test_it_does_not_treat_server_errors_as_definitive_rejections(): void
    {
        config(['services.smsbus.token' => 'test-token']);
        Http::fake([
            'https://api.sms-bus.com/v1/rent/list/area*' => Http::response(['message' => 'Upstream timeout'], 503),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Upstream timeout');
        $this->expectExceptionMessageMatches('/^(?!.*SMS-Bus rejected)/');

        (new SmsBusRentService())->areas();
    }

    public function test_it_accepts_successful_rental_cancellation(): void
    {
        config(['services.smsbus.token' => 'test-token']);
        Http::fake([
            'https://api.sms-bus.com/v1/rent/cancel/order*' => Http::response([
                'code' => 200,
                'message' => 'Operation Success',
                'data' => 'Cancel successful',
            ]),
        ]);

        $this->assertTrue((new SmsBusRentService())->cancel('2667702625210000003'));
    }

    public function test_it_rejects_cancellation_after_sms_has_been_received(): void
    {
        config(['services.smsbus.token' => 'test-token']);
        Http::fake([
            'https://api.sms-bus.com/v1/rent/cancel/order*' => Http::response([
                'code' => 50403,
                'message' => 'Unable to cancel the order as the SMS has been received.',
            ]),
        ]);

        $this->expectException(SmsBusRentRejectedException::class);
        (new SmsBusRentService())->cancel('2667702625210000003');
    }
}