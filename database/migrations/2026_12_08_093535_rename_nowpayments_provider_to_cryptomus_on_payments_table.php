<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('payments')
            ->where('provider', 'nowpayments')
            ->update(['provider' => 'cryptomus']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('payments')
            ->where('provider', 'cryptomus')
            ->update(['provider' => 'nowpayments']);
    }
};
