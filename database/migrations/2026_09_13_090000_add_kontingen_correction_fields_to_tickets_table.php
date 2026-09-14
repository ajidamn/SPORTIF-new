<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referensi untuk tiket kategori "Koreksi Kontingen".
 *
 * Kolom user_id yang sudah dipakai alur reset password/MFA tidak disentuh:
 * maknanya tetap pemohon tiket. Kedua kolom di bawah nullable sehingga kategori
 * tiket lain tidak terpengaruh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('riwayat_event_id')
                  ->nullable()
                  ->after('kategori')
                  ->constrained('riwayat_event')
                  ->nullOnDelete();

            $table->foreignId('kontingen_diminta_id')
                  ->nullable()
                  ->after('riwayat_event_id')
                  ->constrained('kab_kota')
                  ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kontingen_diminta_id');
            $table->dropConstrainedForeignId('riwayat_event_id');
        });
    }
};
