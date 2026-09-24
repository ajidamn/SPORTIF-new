<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cabang olahraga opsional pada organisasi.
 *
 * Sebelumnya tidak ada relasi organisasi–cabor sama sekali (tidak ada kolom
 * maupun tabel pivot), sehingga organisasi olahraga tidak dapat dibatasi untuk
 * akun bercabor dan dasbor yang menyaring `organisasi.cabor_id` gagal. Satu
 * kolom nullable dipilih — bukan pivot — karena sebuah organisasi olahraga
 * (klub, Pengprov, Pengcab) menaungi satu cabor; organisasi lintas cabor dan
 * organisasi non-olahraga cukup dibiarkan kosong.
 *
 * Kolom bernilai NULL untuk seluruh baris lama; tidak ada data yang ditebak.
 * Penghapusan cabor tidak menghapus organisasi: tautannya dikosongkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisasi', function (Blueprint $table) {
            $table->foreignId('cabor_id')->nullable()->after('jenis_id')
                ->constrained('cabors')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organisasi', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cabor_id');
        });
    }
};
