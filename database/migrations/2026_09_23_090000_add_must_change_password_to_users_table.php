<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menandai akun yang wajib mengganti password pada login berikutnya.
 *
 * Diperlukan oleh tombol "Reset Password" di halaman User & Role: SuperAdmin
 * menerbitkan password sementara, dan pemiliknya harus menggantinya sebelum
 * dapat membuka fitur pendataan. Kolom bersifat tambahan dan bernilai false
 * untuk seluruh baris lama, sehingga akun yang sudah ada tidak terpengaruh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('password_changed_at')->nullable()->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_change_password', 'password_changed_at']);
        });
    }
};
