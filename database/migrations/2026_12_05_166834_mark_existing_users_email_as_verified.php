<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $count = DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);

        if ($count > 0) {
            Log::info(sprintf('Migration: email address of %d existing user account(s) marked as verified', $count));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
    }
};