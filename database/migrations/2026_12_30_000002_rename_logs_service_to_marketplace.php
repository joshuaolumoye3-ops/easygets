<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('services')
            ->where('slug', 'logs')
            ->update(['name' => 'Marketplace']);

        DB::table('providers')
            ->where('code', 'logs')
            ->update(['name' => 'Marketplace']);
    }

    public function down(): void
    {
        DB::table('services')
            ->where('slug', 'logs')
            ->update(['name' => 'Logs']);

        DB::table('providers')
            ->where('code', 'logs')
            ->update(['name' => 'Logs Service']);
    }
};
