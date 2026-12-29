<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            $table->decimal('markup_percentage', 7, 2)->default(0);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('markup_percentage', 7, 2)->nullable();
            $table->unsignedInteger('min_quantity')->default(1);
            $table->unsignedInteger('max_quantity')->default(1);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn('idempotency_key');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['markup_percentage', 'min_quantity', 'max_quantity']);
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->dropColumn('markup_percentage');
        });
    }
};
