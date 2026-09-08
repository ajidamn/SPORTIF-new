<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Legacy plaintext secrets are intentionally invalidated so users must re-enroll under encrypted storage.
        \Illuminate\Support\Facades\DB::table('users')
            ->whereNotNull('google2fa_secret')
            ->update(['google2fa_secret' => null]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Cannot restore plaintext secrets as they were intentionally destroyed for security reasons.
    }
};
