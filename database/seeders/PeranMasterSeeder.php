<?php

namespace Database\Seeders;

use App\Models\Jenis;
use App\Models\Peran;
use Illuminate\Database\Seeder;

/**
 * Master domain (jenis) dan peran per domain.
 *
 * Idempoten: menjalankannya berulang tidak menggandakan domain maupun peran.
 * Domain dicari lewat namanya dan peran dicocokkan DI DALAM domainnya, karena
 * nama peran tidak unik lintas domain ("Atlet" ada di dua domain). Tidak ada
 * ID yang diasumsikan: ID mengikuti urutan pembuatan pada instalasi baru dan
 * dibiarkan apa adanya pada basis data yang sudah berisi.
 */
class PeranMasterSeeder extends Seeder
{
    /** Urutan domain menentukan ID pada instalasi baru (1..4). */
    public const JENIS = [
        'Olahraga Prestasi',
        'Olahraga Masyarakat',
        'Kepemudaan',
        'Kepramukaan',
    ];

    public const PERAN = [
        'Olahraga Prestasi'   => ['Atlet', 'Pelatih', 'Instruktur', 'Wasit/Juri', 'Official'],
        'Olahraga Masyarakat' => ['Atlet', 'Pelatih', 'Instruktur', 'Wasit/Juri', 'Official', 'Tenaga Pendukung'],
        'Kepemudaan'          => ['Anggota', 'Pengurus'],
        'Kepramukaan'         => ['Anggota', 'Pembina', 'Pelatih Pembina', 'Pamong Satuan Karya', 'Instruktur Saka'],
    ];

    /**
     * Peran Olahraga Prestasi yang ditambahkan sesudah master awal, sehingga
     * sudah ada pada basis data operasional tetapi belum pada seeder.
     *
     * Dibuat SESUDAH seluruh peran awal supaya ID peran lama pada instalasi
     * baru tidak bergeser. `awalan` dipakai untuk mencegah duplikasi bila
     * nama yang tersimpan berbeda ejaan di bagian akhirnya — pada basis data
     * lokal nama Sport Scientist tersimpan terpotong ("...Keolahragaa").
     */
    public const PERAN_TAMBAHAN = [
        ['jenis' => 'Olahraga Prestasi', 'nama' => 'Tenaga Medis Olahraga'],
        ['jenis' => 'Olahraga Prestasi', 'nama' => 'Manajer Keolahragaan'],
        ['jenis' => 'Olahraga Prestasi', 'nama' => 'Sport Scientist / Praktisi Ilmu Pengetahuan dan Teknologi Keolahragaan', 'awalan' => 'Sport Scientist'],
    ];

    public function run(): void
    {
        foreach (self::JENIS as $nama) {
            Jenis::firstOrCreate(['nama' => $nama]);
        }

        foreach (self::PERAN as $jenisNama => $daftar) {
            $jenis = Jenis::where('nama', $jenisNama)->firstOrFail();
            foreach ($daftar as $nama) {
                Peran::firstOrCreate(['jenis_id' => $jenis->id, 'nama' => $nama]);
            }
        }

        foreach (self::PERAN_TAMBAHAN as $p) {
            $jenis = Jenis::where('nama', $p['jenis'])->firstOrFail();
            $cocok = Peran::where('jenis_id', $jenis->id)
                ->where('nama', 'like', ($p['awalan'] ?? $p['nama']) . '%')
                ->exists();

            if (! $cocok) {
                Peran::create(['jenis_id' => $jenis->id, 'nama' => $p['nama']]);
            }
        }
    }
}
