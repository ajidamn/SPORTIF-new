<?php

namespace App\Support;

use App\Models\Event;

/**
 * Satu-satunya tempat yang memutuskan bagaimana sebuah kegiatan dikelola.
 *
 * Sebelumnya pemeriksaan `jenis_event` tersebar sebagai perbandingan string di
 * controller, Blade, dan JavaScript, sehingga halaman peserta menampilkan
 * klasemen medali untuk Pelatihan. Seluruh keputusan itu sekarang dijawab dari
 * sini: controller, validasi, dan tampilan membaca objek yang sama.
 *
 * Dua pertanyaan dibedakan dengan sengaja:
 *
 *  - `mode()` — bagaimana keikutsertaan dikelola di area admin.
 *  - `bentukPublik()` — kalimat apa yang dipakai halaman publik. "multi event"
 *    di sana sengaja tetap netral karena penanda itu hanya menyatakan struktur
 *    cabor, bukan bahwa kegiatannya perlombaan; keputusan lama itu dijaga tes
 *    publik dan tidak diubah di sini.
 */
final class ModeKegiatan
{
    public const KOMPETISI = 'kompetisi';
    public const PELATIHAN = 'pelatihan';
    public const UMUM      = 'umum';

    /** Nilai enum `events.jenis_event` yang dikelola sebagai kompetisi. */
    private const JENIS_KOMPETISI = ['single event', 'multi event', 'perlombaan'];

    /** Nilai enum yang dikelola sebagai pelatihan. */
    private const JENIS_PELATIHAN = ['pelatihan'];

    /**
     * Domain (`jenis.nama`) yang tidak mengenal cabang olahraga. Kegiatannya
     * tetap boleh memakai kategori dan hasil, hanya tanpa cabor dan tanpa
     * klasemen medali olahraga.
     */
    private const DOMAIN_TANPA_CABOR = ['Kepemudaan', 'Kepramukaan'];

    private function __construct(
        private readonly string $mode,
        private readonly bool $caborBerlaku,
        private readonly ?string $namaDomain,
        private readonly string $jenisEvent,
    ) {
    }

    public static function untuk(Event $event): self
    {
        // relationLoaded dipakai supaya pemanggil yang sudah memuat relasi
        // tidak memicu query tambahan.
        $namaDomain = $event->relationLoaded('jenis')
            ? $event->jenis?->nama
            : $event->jenis()->value('nama');

        return self::dariNilai((string) $event->jenis_event, $namaDomain);
    }

    /**
     * Mode untuk nilai yang belum tersimpan.
     *
     * Dipakai validasi perubahan event: mode calon dihitung dari payload lalu
     * dibandingkan dengan mode tersimpan, tanpa menulis apa pun lebih dulu.
     */
    public static function dariNilai(string $jenisEvent, ?string $namaDomain): self
    {
        $mode = match (true) {
            in_array($jenisEvent, self::JENIS_PELATIHAN, true) => self::PELATIHAN,
            in_array($jenisEvent, self::JENIS_KOMPETISI, true) => self::KOMPETISI,
            default                                            => self::UMUM,
        };

        $caborBerlaku = ! in_array((string) $namaDomain, self::DOMAIN_TANPA_CABOR, true);

        return new self($mode, $caborBerlaku, $namaDomain, $jenisEvent);
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function adalahPelatihan(): bool
    {
        return $this->mode === self::PELATIHAN;
    }

    public function adalahKompetisi(): bool
    {
        return $this->mode === self::KOMPETISI;
    }

    /** Domain kegiatan mengenal cabang olahraga. */
    public function caborBerlaku(): bool
    {
        return $this->caborBerlaku;
    }

    /**
     * Medali dan klasemen hanya bermakna untuk kompetisi pada domain yang
     * mengenal cabang olahraga. Kompetisi Kepemudaan/Kepramukaan tetap boleh
     * mencatat kategori dan prestasi, tetapi tanpa klasemen medali.
     */
    public function medaliBerlaku(): bool
    {
        return $this->adalahKompetisi() && $this->caborBerlaku;
    }

    /** Kolom pengelompokan keikutsertaan dipakai kedua mode dengan nama berbeda. */
    public function labelPengelompokan(): string
    {
        return $this->adalahPelatihan() ? 'Subkegiatan' : 'Nomor / Kategori';
    }

    public function contohPengelompokan(): string
    {
        return $this->adalahPelatihan()
            ? 'Contoh: Kewirausahaan, Pemasaran Digital'
            : 'Contoh: -60kg Putra, 100m Gaya Bebas';
    }

    public function judulPeserta(): string
    {
        return match ($this->mode) {
            self::PELATIHAN => 'Manajemen Peserta Pelatihan',
            self::KOMPETISI => $this->medaliBerlaku()
                ? 'Manajemen Peserta & Klasemen Medali'
                : 'Manajemen Peserta & Hasil',
            default         => 'Peserta Kegiatan',
        };
    }

    public function judulDaftar(): string
    {
        return match ($this->mode) {
            self::PELATIHAN => 'Daftar Peserta Pelatihan',
            self::KOMPETISI => "Daftar Peserta & Hasil",
            default         => 'Peserta Kegiatan',
        };
    }

    /**
     * Penanda yang dipakai halaman publik.
     *
     * Sengaja tidak sama dengan mode(): "single event" dan "multi event" hanya
     * menyatakan struktur cabor, bukan bahwa kegiatannya perlombaan, sehingga
     * halaman publik menyebutnya netral. Keputusan itu sudah ada sebelum
     * pekerjaan ini dan dijaga oleh tes publik.
     */
    public function bentukPublik(): string
    {
        return match ($this->jenisEvent) {
            'perlombaan' => 'kompetisi',
            'pelatihan'  => 'pelatihan',
            default      => 'netral',
        };
    }

    public function namaDomain(): ?string
    {
        return $this->namaDomain;
    }

    /** Bentuk yang dikirim ke Blade dan JavaScript agar tampilan tidak menebak. */
    public function toArray(): array
    {
        return [
            'mode'                 => $this->mode,
            'adalah_pelatihan'     => $this->adalahPelatihan(),
            'adalah_kompetisi'     => $this->adalahKompetisi(),
            'cabor_berlaku'        => $this->caborBerlaku(),
            'medali_berlaku'       => $this->medaliBerlaku(),
            'label_pengelompokan'  => $this->labelPengelompokan(),
            'contoh_pengelompokan' => $this->contohPengelompokan(),
            'judul_peserta'        => $this->judulPeserta(),
            'judul_daftar'         => $this->judulDaftar(),
            'domain'               => $this->namaDomain,
        ];
    }
}
