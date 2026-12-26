<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Electricity\ElectricityPricing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElectricityTest extends TestCase
{
    private array $pay = [];
    private array $payStatus = [200, []];
    private array $statusData = [];
    private array $meter = [];
    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Always a throwaway in-memory database, whatever .env says.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null,
            'cache.default' => 'array', 'services.flutterwave.secret_key' => 'FLWSECK_TEST', 'services.flutterwave.secret_hash' => 'hash',
            'services.flutterwave.base_url' => 'https://flw.test/v3']);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            foreach (['username', 'email', 'password', 'pin', 'phone_number', 'phone'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('is_blocked')->default(false);
            $t->boolean('is_partner')->default(false);
            $t->decimal('referral_balance', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('admins', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'email', 'password', 'role', 'status'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('admin_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->unsignedBigInteger('affected_user_id')->nullable();
            $t->string('action');
            $t->decimal('amount', 12, 2)->default(0);
            $t->text('description')->nullable();
            $t->string('reference')->nullable();
            $t->timestamps();
        });
        Schema::create('wallets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->decimal('balance', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('reference')->unique();
            foreach (['type', 'channel', 'provider', 'phone', 'recipient', 'status', 'request_id', 'service_name', 'description'] as $c) {
                $t->string($c)->nullable();
            }
            $t->decimal('amount', 12, 2)->default(0);
            $t->decimal('balance_after', 12, 2)->nullable();
            $t->text('response')->nullable();
            $t->timestamps();
        });
        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('providers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('service_id');
            $t->string('name');
            $t->string('api_identifier')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('provider_id');
            $t->string('product_code');
            $t->string('name');
            $t->decimal('api_price', 12, 2)->default(0);
            $t->decimal('client_price', 12, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->boolean('is_active')->default(false);
            $t->timestamps();
        });
        DB::table('services')->insert(['name' => 'Electricity', 'slug' => 'electricity', 'is_active' => true]);

        Http::preventStrayRequests();
        Http::fake(fn ($request) => $this->flutterwave($request));

        $this->meter = ['response_code' => '00', 'name' => 'BALOGUN SUNDAY', 'minimum' => 0, 'maximum' => 0];
        $this->pay = ['status' => 'success', 'data' => ['tx_ref' => 'CF-1', 'code' => '200', 'recharge_token' => null]];
        $this->payStatus = [200, []];
    }

    private function flutterwave($request)
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $ok = fn ($data) => Http::response(['status' => 'success', 'data' => $data]);

        if ($this->down) {
            return Http::response('<html>error</html>', 500);
        }

        if (str_ends_with($path, '/UTILITYBILLS/billers')) {
            return $ok([
                ['biller_code' => 'BIL113', 'name' => 'IKEDC PREPAID'],
                ['biller_code' => 'BIL112', 'name' => 'EKEDC PREPAID TOPUP'],
                ['biller_code' => 'BIL999', 'name' => 'LAGOS WATER'],
            ]);
        }
        if (str_ends_with($path, '/BIL113/items')) {
            return $ok([
                ['item_code' => 'UB159', 'name' => 'IKEDC PREPAID', 'fee' => 100],
                ['item_code' => 'UB160', 'name' => 'IKEDC POSTPAID', 'fee' => 100],
            ]);
        }
        if (str_ends_with($path, '/BIL112/items')) {
            return $ok([['item_code' => 'UB157', 'name' => 'EKEDC PREPAID TOPUP']]);
        }
        if (str_ends_with($path, '/validate')) {
            return str_contains($request->url(), 'customer=00000')
                ? Http::response(['status' => 'error', 'message' => 'Invalid customer'], 400)
                : $ok($this->meter);
        }
        if (str_ends_with($path, '/payment')) {
            return Http::response($this->payStatus[1] ?: $this->pay, $this->payStatus[0]);
        }
        if (preg_match('~/bills/(ELEC_[^/]+|CF-1)$~', $path, $m)) {
            // Like the real API: only a finished order comes back as status "success".
            if ($this->statusData && in_array($this->statusData['status'] ?? '', ['pending', 'failed'], true)) {
                return Http::response(['status' => $this->statusData['status'], 'data' => $this->statusData + ['tx_ref' => 'CF-1']]);
            }

            return $this->statusData
                ? $ok($this->statusData + ['tx_ref' => 'CF-1'])
                : Http::response(['status' => 'error', 'message' => 'Not found'], 404);
        }

        return Http::response(['status' => 'error'], 404);
    }

    private function user(float $balance = 10000): User
    {
        $user = (new User)->forceFill(['username' => 'ada', 'email' => 'ada@gmail.com', 'password' => 'x', 'pin' => Hash::make('1234')]);
        $user->save();
        Wallet::create(['user_id' => $user->id, 'balance' => $balance]);

        return $user->fresh();
    }

    private function balance(User $user): float
    {
        return (float) Wallet::where('user_id', $user->id)->value('balance');
    }

    private function buy(User $user, array $overrides = [])
    {
        return $this->actingAs($user)->postJson('/app/electricity/purchase', $overrides + [
            'electricCompany' => 'ikeja', 'package' => 'BIL113_UB159', 'meterNumber' => '45040000001', 'phoneNo' => '08012345678',
            'amount' => 5000, 'client_token' => (string) Str::uuid(), 'pin' => '1234',
        ]);
    }

    private function order(): Transaction
    {
        return Transaction::where('type', 'electricity')->latest('id')->firstOrFail();
    }

    private function percent(float $value, ?string $key = null): void
    {
        $pricing = app(ElectricityPricing::class);
        $pricing->save($pricing->provider(), $key ?? ElectricityPricing::DEFAULT_CODE, $value, 'charge');
    }

    private function notice(Transaction $order, string $status, string $hash = 'hash')
    {
        return $this->withHeaders(['verif-hash' => $hash])->postJson('/app/webhook/flutterwave', [
            'event' => 'singlebillpayment.status',
            'data' => ['customer_reference' => $order->reference, 'tx_ref' => 'CF-1', 'status' => $status],
        ]);
    }

    private function paid(): array
    {
        return Http::recorded(fn ($r) => str_ends_with($r->url(), '/payment'))->map(fn ($pair) => $pair[0]->data())->values()->all();
    }

    public function test_companies_load_and_nothing_about_the_supplier_reaches_the_page(): void
    {
        $page = $this->actingAs($this->user())->get('/app/electricity')->assertOk()
            ->assertSee('Ikeja Electric - IKEDC')->assertSee('Eko Electric')->assertDontSee('LAGOS WATER')->getContent();

        foreach (['BIL113"', 'biller_code', 'provider_fee', 'Flutterwave', 'flutterwave'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $page);
        }
    }

    public function test_the_page_still_opens_when_flutterwave_is_down(): void
    {
        $this->down = true;

        $this->actingAs($this->user())->get('/app/electricity')->assertOk();
    }

    public function test_meter_verification(): void
    {
        $user = $this->user();
        $ask = fn (string $meter) => $this->actingAs($user)->postJson('/app/verify-electricity-meter',
            ['electricCompany' => 'ikeja', 'meterNo' => $meter, 'meterType' => 'BIL113_UB159']);

        $ask('45040000001')->assertOk()->assertJson(['status' => true, 'customer_name' => 'BALOGUN SUNDAY']);
        $ask('00000000000')->assertStatus(400)->assertJson(['status' => false]);
        $this->down = true;
        $ask('45040000001')->assertStatus(503);
    }

    public function test_the_charge_is_inside_the_price_and_a_token_completes_the_order(): void
    {
        $user = $this->user();
        $this->percent(5);
        $this->pay['data']['recharge_token'] = '1234-5678-9012-3456';

        $reply = $this->buy($user, ['amount' => 1050])->assertOk()->assertJson(['state' => 'success', 'data' => ['amount' => 1050, 'token' => '1234-5678-9012-3456']]);

        $this->assertArrayNotHasKey('fee', $reply->json('data'));
        $this->assertSame(8950.0, $this->balance($user));
        $this->assertEquals(1000, $this->paid()[0]['amount']);
        $this->assertSame('45040000001', $this->paid()[0]['customer_id']);
    }

    public function test_an_accepted_order_waits_until_the_token_is_there(): void
    {
        $user = $this->user();

        $this->buy($user)->assertOk()->assertJson(['state' => 'pending']);
        $this->assertSame(5000.0, $this->balance($user));

        // A status reply without a status or token proves nothing.
        $this->statusData = ['extra' => null];
        $this->travel(2)->minutes();
        $this->artisan('electricity:reconcile');
        $this->assertSame('pending', $this->order()->status);

        $this->statusData = ['extra' => 'Token: 1111-2222-3333'];
        $this->artisan('electricity:reconcile');
        $this->assertSame('success', $this->order()->status);
        $this->assertSame('1111-2222-3333', $this->order()->response['token']);
        $this->assertSame(5000.0, $this->balance($user));
    }

    public function test_a_success_notice_completes_and_the_token_is_picked_up_later(): void
    {
        $user = $this->user();
        $this->buy($user);

        $this->notice($this->order(), 'success')->assertOk();
        $this->assertSame('success', $this->order()->status);
        $this->assertArrayNotHasKey('token', $this->order()->response);

        $this->statusData = ['extra' => '9999-8888-7777'];
        $this->travel(2)->minutes();
        $this->artisan('electricity:reconcile');
        $this->assertSame('9999-8888-7777', $this->order()->response['token']);
    }

    public function test_a_failure_notice_refunds_once(): void
    {
        $user = $this->user();
        $this->buy($user);

        $this->notice($this->order(), 'failed')->assertOk();
        $this->notice($this->order(), 'failed')->assertOk();

        $this->assertSame(10000.0, $this->balance($user));
        $this->assertSame(1, Transaction::where('channel', 'Refund')->count());
    }

    public function test_a_notice_without_the_secret_changes_nothing(): void
    {
        $user = $this->user();
        $this->buy($user);

        $this->notice($this->order(), 'failed', 'wrong')->assertStatus(401);

        $this->assertSame('pending', $this->order()->status);
        $this->assertSame(5000.0, $this->balance($user));
    }

    public function test_a_delivered_order_is_never_refunded(): void
    {
        $user = $this->user();
        $this->pay['data']['recharge_token'] = '1234-5678-9012';
        $this->buy($user);
        $this->statusData = ['extra' => '1234-5678-9012'];

        $this->notice($this->order(), 'failed')->assertOk();

        $this->assertSame('success', $this->order()->status);
        $this->assertSame(5000.0, $this->balance($user));
    }

    public function test_a_refused_payment_refunds_at_once_and_a_server_error_does_not(): void
    {
        $user = $this->user(20000);
        $this->payStatus = [400, ['status' => 'error', 'message' => 'Insufficient funds in wallet']];
        $this->buy($user)->assertStatus(400)->assertJson(['state' => 'failed']);
        $this->assertSame(20000.0, $this->balance($user));

        $this->payStatus = [503, ['status' => 'error']];
        $this->buy($user)->assertOk()->assertJson(['state' => 'pending']);
        $this->assertSame(15000.0, $this->balance($user));
    }

    public function test_an_invalid_meter_is_never_charged(): void
    {
        $user = $this->user();

        $this->buy($user, ['meterNumber' => '00000000000'])->assertStatus(400);

        $this->assertSame(10000.0, $this->balance($user));
        $this->assertSame([], $this->paid());
    }

    public function test_the_meter_minimum_from_flutterwave_is_respected(): void
    {
        $user = $this->user();
        $this->meter['minimum'] = 6000;

        $this->buy($user)->assertStatus(400);
        $this->assertSame(10000.0, $this->balance($user));
    }

    public function test_a_repeat_submission_buys_once(): void
    {
        $user = $this->user();
        $token = (string) Str::uuid();

        $this->buy($user, ['client_token' => $token])->assertOk();
        $this->buy($user, ['client_token' => $token])->assertOk();

        $this->assertSame(5000.0, $this->balance($user));
        $this->assertCount(1, $this->paid());
    }

    public function test_low_balance_and_bad_amounts_are_refused_without_a_charge(): void
    {
        $user = $this->user(3000);
        $this->percent(5);

        $this->buy($user)->assertStatus(400);
        $this->buy($user, ['amount' => 1049])->assertStatus(400);
        $this->assertSame(3000.0, $this->balance($user));
        $this->assertSame([], $this->paid());
    }

    public function test_the_price_always_splits_within_the_meter_limits(): void
    {
        $pricing = app(ElectricityPricing::class);
        foreach ([0, 0.5, 1.5, 2, 3.33, 5, 7.5, 12] as $percent) {
            $limits = $pricing->priceLimits(1000, 500000, $percent);
            foreach ([$limits['min'], $limits['min'] + 1, 4999, $limits['max']] as $amount) {
                $split = $pricing->split($amount, $percent);
                $this->assertGreaterThanOrEqual(1000, $split['meter']);
                $this->assertLessThanOrEqual(500000, $split['meter']);
                $this->assertSame((float) $amount, round($split['meter'] + $split['fee'], 2));
            }
        }
    }

    public function test_status_is_private(): void
    {
        $owner = $this->user();
        $this->buy($owner);
        $reference = $this->order()->reference;

        $this->actingAs($this->user())->getJson("/app/electricity/purchases/{$reference}/status")->assertNotFound();
    }

    public function test_charges_saved_before_the_switch_are_kept(): void
    {
        $old = DB::table('providers')->insertGetId(['service_id' => 1, 'name' => 'ClubKonnect Electricity', 'api_identifier' => 'clubkonnect-electricity']);
        foreach (['fee:default' => 2, 'fee:02-01' => 5] as $code => $percent) {
            DB::table('products')->insert(['provider_id' => $old, 'product_code' => $code, 'name' => 'x', 'client_price' => $percent]);
        }

        $pricing = app(ElectricityPricing::class);

        $this->assertSame(5.0, $pricing->percentFor('ikeja', 'Prepaid'));
        $this->assertSame(2.0, $pricing->percentFor('eko', 'Prepaid'));
        $this->assertSame(['flutterwave-electricity'], DB::table('providers')->pluck('api_identifier')->all());
    }

    public function test_admin_sets_percentages(): void
    {
        $admin = (new Admin)->forceFill(['name' => 'a', 'email' => 'a@x.ng', 'password' => 'x', 'role' => 'admin', 'status' => 'active']);
        $admin->save();

        $this->get('/app/admin/electricity')->assertRedirect();
        $this->actingAs($admin, 'admins')->get('/app/admin/electricity')->assertOk()->assertSee('Ikeja Electric')->assertSee('100.00');
        $this->actingAs($admin, 'admins')->post('/app/admin/electricity/pricing', ['default_percent' => 1.5, 'percent' => ['ikeja-prepaid' => 3, 'ikeja-postpaid' => '']])
            ->assertRedirect();

        $pricing = app(ElectricityPricing::class);
        $this->assertSame(3.0, $pricing->percentFor('ikeja', 'Prepaid'));
        $this->assertSame(1.5, $pricing->percentFor('ikeja', 'Postpaid'));
    }

    public function test_a_pending_reply_from_flutterwave_is_not_refunded(): void
    {
        $user = $this->user();
        $this->payStatus = [200, ['status' => 'pending', 'message' => 'Bill payment is Pending', 'data' => ['tx_ref' => 'CF-1']]];

        $this->buy($user)->assertOk()->assertJson(['state' => 'pending']);

        $this->assertSame(5000.0, $this->balance($user));
        $this->assertSame('CF-1', $this->order()->response['flw_tx_ref']);
        $this->assertSame(0, Transaction::where('channel', 'Refund')->count());

        $this->notice($this->order(), 'success')->assertOk();
        $this->assertSame('success', $this->order()->status);
    }

    public function test_the_status_reply_settles_pending_and_failed_orders(): void
    {
        $user = $this->user();
        $this->buy($user);

        $this->statusData = ['status' => 'pending', 'extra' => null];
        $this->travel(2)->minutes();
        $this->artisan('electricity:reconcile');
        $this->assertSame('pending', $this->order()->status);
        $this->assertSame(5000.0, $this->balance($user));

        $this->statusData = ['status' => 'failed'];
        $this->artisan('electricity:reconcile');
        $this->assertSame('failed', $this->order()->status);
        $this->assertSame(10000.0, $this->balance($user));
    }
}
