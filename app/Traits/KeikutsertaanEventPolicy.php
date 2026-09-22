<?php

namespace App\Traits;

use App\Models\Event;
use App\Models\RiwayatEvent;
use App\Support\ModeKegiatan;

/**
 * Aturan bersama untuk setiap jalur tulis keikutsertaan peserta.
 *
 * Tambah tunggal, tambah massal, dan edit menulis ke tabel yang sama, sehingga
 * aturannya harus sama pula. Sebelumnya hanya jalur massal yang menormalkan
 * nilai pengelompokan, memeriksa duplikat, dan mengunci baris event — jalur
 * tunggal dan edit bisa menembus semuanya.
 *
 * Identitas keikutsertaan adalah kombinasi
 * (event_id, orang_id, cabor_id, kategori). Satu orang boleh muncul lagi pada
 * nomor/kategori atau subkegiatan yang berbeda, tetapi tidak pada kombinasi
 * yang sama.
 */
trait KeikutsertaanEventPolicy
{
    /**
     * Nomor/kategori dan subkegiatan memakai kolom `kategori` yang sama, jadi
     * nilainya dinormalkan agar "Kewirausahaan" dan "Kewirausahaan  " tidak
     * menjadi dua kelompok berbeda dan lolos pemeriksaan duplikat.
     */
    protected function normalkanPengelompokan(?string $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }

        $bersih = trim(preg_replace('/\s+/u', ' ', $nilai));

        return $bersih === '' ? null : $bersih;
    }

    /**
     * Mengunci baris event di dalam transaksi berjalan.
     *
     * Ini titik serialisasi untuk seluruh jalur tulis: dua permintaan yang
     * menyentuh event yang sama akan berbaris, sehingga pemeriksaan duplikat
     * tidak dapat dilewati dua permintaan yang berjalan berbarengan. Beberapa
     * event dikunci menurut urutan id untuk menghindari deadlock silang.
     *
     * @param  int[]  $eventIds
     */
    protected function kunciEvent(array $eventIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $eventIds))));
        sort($ids);

        foreach ($ids as $id) {
            Event::withoutGlobalScope('tenancy')->whereKey($id)->lockForUpdate()->first();
        }
    }

    /**
     * Id orang yang sudah memiliki keikutsertaan dengan identitas yang sama.
     *
     * Perbandingan NULL ditulis eksplisit karena `=` tidak pernah cocok dengan
     * NULL di SQL. `$kecualiRiwayatId` dipakai saat memperbarui satu baris agar
     * baris itu sendiri tidak dianggap duplikat dirinya.
     *
     * @param  int[]  $orangIds
     * @return int[]
     */
    protected function keikutsertaanSudahAda(
        int $eventId,
        array $orangIds,
        ?int $caborId,
        ?string $kategori,
        ?int $kecualiRiwayatId = null
    ): array {
        return RiwayatEvent::where('event_id', $eventId)
            ->whereIn('orang_id', $orangIds)
            ->when($caborId === null,
                fn ($q) => $q->whereNull('cabor_id'),
                fn ($q) => $q->where('cabor_id', $caborId))
            ->when($kategori === null,
                fn ($q) => $q->whereNull('kategori'),
                fn ($q) => $q->where('kategori', $kategori))
            ->when($kecualiRiwayatId !== null,
                fn ($q) => $q->where('id', '!=', $kecualiRiwayatId))
            ->pluck('orang_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Memeriksa apakah sebuah cabor boleh dipakai pada event tertentu.
     *
     * Dua aturan berbeda dipisahkan dengan sengaja:
     *
     *  - Domain tanpa cabor: nilainya mustahil, jadi selalu ditolak.
     *  - Cabor tidak terdaftar pada event: hanya ditegakkan ketika pemanggil
     *    benar-benar memilih cabor itu (`$caborDipilihEksplisit`). Saat sebuah
     *    riwayat lama dipindahkan antar event tanpa menyentuh cabornya,
     *    memaksakan aturan daftar akan menolak alur yang sudah sah sejak dulu
     *    dan bukan kesalahan yang dibuat permintaan ini.
     *
     * @return string|null  pesan penolakan, atau null bila sah
     */
    protected function periksaCaborUntukEvent(
        Event $event,
        ?int $caborId,
        ?string $konteks = null,
        bool $caborDipilihEksplisit = true
    ): ?string {
        if ($caborId === null) {
            return null;
        }

        $mode = ModeKegiatan::untuk($event);
        $awalan = $konteks ? "{$konteks}: " : '';

        if (! $mode->caborBerlaku()) {
            return $awalan . 'Kegiatan pada domain ' . ($mode->namaDomain() ?? 'ini')
                . ' tidak memakai cabang olahraga.';
        }

        if ($caborDipilihEksplisit && ! $event->cabors()->whereKey($caborId)->exists()) {
            return $awalan . 'Cabang olahraga tersebut tidak terdaftar pada kegiatan ini.';
        }

        return null;
    }

    /** Penyebutan kelompok yang sesuai mode, untuk pesan penolakan. */
    protected function sebutanPengelompokan(Event $event): string
    {
        return ModeKegiatan::untuk($event)->adalahPelatihan() ? 'subkegiatan' : 'nomor/kategori';
    }
}
