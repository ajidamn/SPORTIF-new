<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penugasan organisasi eksplisit untuk akun role organisasi.
 *
 * Sebelumnya skema tidak menyimpan organisasi mana yang dinaungi sebuah akun,
 * sehingga role organisasi (Admin Pengprov, Admin Inorga, dan setaranya) tidak
 * dapat diberi hak kelola tanpa membuka seluruh organisasi dalam cakupannya.
 * Relasi banyak-ke-banyak dipilih karena satu akun dapat menaungi beberapa
 * organisasi — bukan satu kolom `users.organisasi_id`.
 *
 * Tabel baru, tanpa data awal: tidak ada organisasi lama yang ditugaskan
 * otomatis. Penugasan diisi SuperAdmin atau otomatis bagi pembuat organisasi
 * baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisasi_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('organisasi_id')->constrained('organisasi')->cascadeOnDelete();
            // Siapa yang menetapkan penugasan (SuperAdmin, atau pembuat
            // organisasi untuk penautan otomatis). Dikosongkan bila akunnya
            // dihapus permanen, tanpa menghapus penugasannya.
            $table->foreignId('ditugaskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'organisasi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisasi_user');
    }
};
