<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('transactions')) {
            return;
        }

        Schema::table('transactions', function (Blueprint $table) {
            if (!Schema::hasColumn('transactions', 'recipient')) {
                $table->string('recipient')->nullable()->after('phone');
            }
            if (!Schema::hasColumn('transactions', 'balance_after')) {
                $table->decimal('balance_after', 12, 2)->nullable()->after('amount');
            }
        });
    }

    public function down(): void
    {
        // The columns may have existed before this compatibility migration ran.
    }
};