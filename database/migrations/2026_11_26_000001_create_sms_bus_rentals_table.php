<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_bus_rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->string('client_request_id', 64);
            $table->string('provider_order_id', 64)->nullable()->unique();
            $table->string('area_code', 8);
            $table->string('area_name', 100);
            $table->string('dialing_code', 12)->nullable();
            $table->string('mobile_number', 32)->nullable();
            $table->string('purpose', 100)->nullable();
            $table->unsignedSmallInteger('months');
            $table->decimal('unit_price', 12, 4);
            $table->decimal('amount', 12, 2);
            $table->string('status', 24)->default('processing');
            $table->string('remark', 200)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('keep_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_request_id']);
            $table->index(['user_id', 'status', 'expires_at']);
            $table->index(['area_code', 'mobile_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_bus_rentals');
    }
};