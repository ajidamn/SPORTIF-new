<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan nama pengurus yang diketik langsung.
 *
 * Kolom `ketua_id`, `sekretaris_id`, dan `bendahara_id` sudah nullable sejak
 * migrasi awal, jadi tidak ada kewajiban lama yang perlu dilonggarkan dan
 * migrasi historis tidak disentuh. Yang hilang selama ini hanyalah tempat
 * menyimpan namanya ketika pengurus belum terdaftar di Data Orang — akibatnya
 * baris kepengurusan tanpa tautan tampil kosong.
 *
 * Kolom baru bernilai NULL untuk seluruh baris lama, sehingga relasi pengurus
 * yang sudah tertaut ke Data Orang tetap utuh dan tetap menjadi sumber nama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengurus_organisasi', function (Blueprint $table) {
            $table->string('ketua_nama')->nullable()->after('ketua_id');
            $table->string('sekretaris_nama')->nullable()->after('sekretaris_id');
            $table->string('bendahara_nama')->nullable()->after('bendahara_id');
        });
    }

    public function down(): void
    {
        Schema::table('pengurus_organisasi', function (Blueprint $table) {
            $table->dropColumn(['ketua_nama', 'sekretaris_nama', 'bendahara_nama']);
        });
    }
};
