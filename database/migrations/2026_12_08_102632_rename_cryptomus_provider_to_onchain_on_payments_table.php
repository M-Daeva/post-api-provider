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
            ->where('provider', 'cryptomus')
            ->update(['provider' => 'onchain']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('payments')
            ->where('provider', 'onchain')
            ->update(['provider' => 'cryptomus']);
    }
};
