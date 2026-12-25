<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CableTvTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Always a throwaway in-memory database, whatever .env says.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null,
            'cache.default' => 'array', 'services.flutterwave.secret_key' => 'k', 'services.flutterwave.base_url' => 'https://api.flutterwave.com/v3']);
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
        DB::table('services')->insert(['name' => 'Cable TV', 'slug' => 'cabletv', 'is_active' => true]);
        Schema::table('products', function (Blueprint $t) {
            $t->string('product_sno')->nullable();
            $t->string('product_id')->nullable();
            $t->string('category')->nullable();
        });

        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $url = $request->url();
            $ok = fn ($data) => Http::response(['status' => 'success', 'message' => 'ok', 'data' => $data]);

            return match (true) {
                str_contains($url, 'top-bill-categories') => $ok([['code' => 'CABLEBILLS']]),
                str_contains($url, '/CABLEBILLS/billers') => $ok([['name' => 'DSTV', 'biller_code' => 'BIL119']]),
                str_contains($url, '/BIL119/items/CB141/payment') => $this->payReply
                    ? Http::response($this->payReply)
                    : $ok(['tx_ref' => 'FLW123']),
                str_contains($url, '/BIL119/items') => $ok([['item_code' => 'CB141', 'name' => 'DSTV Payment', 'short_name' => 'DSTV', 'biller_name' => 'DStv Padi', 'amount' => $this->cost]]),
                str_contains($url, '/validate') => str_contains($url, 'code=BIL119')
                    ? $ok(['response_code' => '00', 'name' => 'BALOGUN SUNDAY'])
                    : Http::response(['status' => 'error', 'message' => 'code is required'], 400),
                str_contains($url, '/bills/history') => $ok($this->history),
                str_contains($url, '/bills/FLW123') => $ok([]),
                default => Http::response([], 404),
            };
        });
    }

    private int $cost = 4000;

    private array $history = [];

    private function user(): User
    {
        $user = (new User)->forceFill(['username' => 'ada', 'email' => 'ada@gmail.com', 'password' => 'x', 'pin' => Hash::make('1234')]);
        $user->save();
        Wallet::create(['user_id' => $user->id, 'balance' => 10000]);

        return $user->fresh();
    }

    private function open(User $user)
    {
        cache()->flush();

        return $this->actingAs($user)->get('/app/cabletv')->assertOk();
    }

    private function buy(User $user)
    {
        return $this->actingAs($user)->postJson('/app/cabletv/purchase', [
            'network' => 'dstv', 'package' => 'BIL119_CB141', 'smartcardNumber' => '1234567890', 'phoneNumber' => '08012345678',
            'pin' => '1234', 'client_token' => (string) Str::uuid(),
        ]);
    }

    public function test_packages_load_for_the_cabletv_service_with_real_names(): void
    {
        $this->open($this->user())->assertSee('DStv Padi');
    }

    public function test_smartcard_verification_sends_the_biller_code(): void
    {
        $user = $this->user();
        $this->open($user);

        $this->actingAs($user)->postJson('/app/verify-smartcard', ['package' => 'BIL119_CB141', 'smartCardNo' => '1234567890'])
            ->assertOk()->assertJson(['customer_name' => 'BALOGUN SUNDAY']);
    }

    public function test_a_price_rise_keeps_the_margin(): void
    {
        $user = $this->user();
        $this->open($user);
        Product::where('product_code', 'BIL119_CB141')->update(['client_price' => 4200]);

        $this->cost = 4500;
        $this->open($user);

        $this->assertSame(4700.0, (float) Product::where('product_code', 'BIL119_CB141')->value('client_price'));
    }

    public function test_a_pending_order_is_settled_later_without_a_supplier_name(): void
    {
        $user = $this->user();
        $this->open($user);

        $reply = $this->buy($user)->assertStatus(202);
        $this->assertStringNotContainsStringIgnoringCase('flutterwave', $reply->getContent());
        $this->assertSame(6000.0, (float) Wallet::where('user_id', $user->id)->value('balance'));

        $this->history = [['reference' => Transaction::first()->reference, 'status' => 'successful']];
        $this->travel(3)->minutes();
        $this->artisan('cable:reconcile');

        $this->assertSame('success', Transaction::first()->status);
    }

    public function test_a_failed_order_is_refunded(): void
    {
        $user = $this->user();
        $this->open($user);
        $this->buy($user);

        $this->history = [['reference' => Transaction::first()->reference, 'status' => 'failed']];
        $this->travel(3)->minutes();
        $this->artisan('cable:reconcile');
        $this->artisan('cable:reconcile');

        $this->assertSame(10000.0, (float) Wallet::where('user_id', $user->id)->value('balance'));
    }

    public function test_a_signed_bill_notice_settles_a_pending_order(): void
    {
        config(['services.flutterwave.secret_hash' => 'hash']);
        $user = $this->user();
        $this->open($user);
        $this->buy($user);
        $event = ['event' => 'singlebillpayment.status', 'data' => ['customer_reference' => Transaction::first()->reference, 'status' => 'failed']];

        $this->withHeaders(['verif-hash' => 'wrong'])->postJson('/app/webhook/flutterwave', $event)->assertStatus(401);
        $this->assertSame('pending', Transaction::first()->status);

        $this->withHeaders(['verif-hash' => 'hash'])->postJson('/app/webhook/flutterwave', $event)->assertOk();
        $this->withHeaders(['verif-hash' => 'hash'])->postJson('/app/webhook/flutterwave', $event)->assertOk();

        $this->assertSame(10000.0, (float) Wallet::where('user_id', $user->id)->value('balance'));
    }

    private ?array $payReply = null;

    public function test_a_pending_reply_keeps_the_money_held(): void
    {
        $this->payReply = ['status' => 'pending', 'message' => 'Bill payment is Pending', 'data' => ['tx_ref' => 'FLW123']];
        $user = $this->user();
        $this->open($user);

        $this->buy($user)->assertStatus(202);

        $this->assertSame('pending', Transaction::first()->status);
        $this->assertSame(6000.0, (float) Wallet::where('user_id', $user->id)->value('balance'));
    }
}
