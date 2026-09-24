<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Jenis;
use App\Models\Organisasi;
use App\Models\Peran;
use App\Models\Prasarana;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Angka dasbor menurut cakupan akun yang sedang masuk.
 *
 * Aturan penghitungan yang ditetapkan pengguna:
 *
 *  - Setiap kartu menghitung ORANG UNIK (`COUNT(DISTINCT orang_id)`), bukan
 *    baris status. Total bukan penjumlahan kartu, karena satu orang dapat
 *    memegang beberapa peran.
 *  - Domain, wilayah, dan cabor mengikuti AccessScope. Domain dan cabor
 *    dicocokkan pada BARIS STATUS YANG SAMA.
 *  - Tenaga Medis Olahraga dan Sport Scientist bersifat umum lintas cabor:
 *    kartunya tidak dibatasi cabor akun, tetapi tetap dibatasi wilayah dan
 *    domain. Pengecualian ini hanya untuk angka agregat — kartunya tidak
 *    menautkan ke daftar orang bagi akun bercabor, dan daftar/detail orang
 *    tetap disaring TenancyScope seperti biasa.
 *
 * Tidak ada cache di sini. Bila kelak ditambahkan, kuncinya wajib memuat
 * {@see AccessScope::tandaTangan()} dan bidang yang dipilih.
 */
final class StatistikDasbor
{
    /**
     * Kartu peran dasbor Olahraga Prestasi.
     *
     * Nama dicocokkan dengan master `peran` pada domain Olahraga Prestasi.
     * Sport Scientist dicocokkan dengan awalan karena nama lengkapnya pada
     * master panjang ("Sport Scientist / Praktisi Ilmu Pengetahuan dan
     * Teknologi Keolahraga..."). Peran yang tidak ditemukan ditampilkan "—"
     * dengan keterangan, bukan 0.
     */
    private const KARTU_PRESTASI = [
        ['kunci' => 'atlet',           'label' => 'Total Atlet',           'peran' => 'Atlet',                 'ikon' => 'bi-lightning-fill',     'warna' => '#b45309', 'latar' => '#fef3c7'],
        ['kunci' => 'pelatih',         'label' => 'Total Pelatih',         'peran' => 'Pelatih',               'ikon' => 'bi-person-workspace',   'warna' => '#047857', 'latar' => '#d1fae5'],
        ['kunci' => 'wasit',           'label' => 'Total Wasit/Juri',      'peran' => 'Wasit/Juri',            'ikon' => 'bi-person-badge-fill',  'warna' => '#6d28d9', 'latar' => '#ede9fe'],
        ['kunci' => 'manajer',         'label' => 'Manajer Keolahragaan',  'peran' => 'Manajer Keolahragaan',  'ikon' => 'bi-briefcase-fill',     'warna' => '#1d4ed8', 'latar' => '#dbeafe'],
        ['kunci' => 'medis',           'label' => 'Tenaga Medis Olahraga', 'peran' => 'Tenaga Medis Olahraga', 'ikon' => 'bi-heart-pulse-fill',   'warna' => '#be123c', 'latar' => '#ffe4e6', 'lintas_cabor' => true],
        ['kunci' => 'sport_scientist', 'label' => 'Sport Scientist',       'awalan' => 'Sport Scientist',      'ikon' => 'bi-clipboard2-pulse',   'warna' => '#0e7490', 'latar' => '#cffafe', 'lintas_cabor' => true],
    ];

    private function __construct(
        private readonly AccessScope $scope,
        private readonly ?int $jenisEfektif,
    ) {
    }

    /**
     * @param  mixed  $bidangDiminta  pilihan bidang dasbor dari query string;
     *                                hanya dipakai bila akun tidak terkunci
     *                                pada satu bidang.
     */
    public static function untuk(AccessScope $scope, $bidangDiminta = null): self
    {
        $jenis = $scope->jenisId();

        if ($jenis === null && $bidangDiminta !== null && $bidangDiminta !== ''
            && ctype_digit((string) $bidangDiminta)
            && Jenis::whereKey((int) $bidangDiminta)->exists()) {
            $jenis = (int) $bidangDiminta;
        }

        return new self($scope, $jenis);
    }

    /** Bidang yang sedang ditampilkan; null berarti ringkasan lintas bidang. */
    public function jenisEfektif(): ?int
    {
        return $this->jenisEfektif;
    }

    /** Akun boleh memilih bidang dasbor (tidak terkunci pada satu bidang). */
    public function bolehPilihBidang(): bool
    {
        return $this->scope->lengkap() && $this->scope->jenisId() === null;
    }

    // ── Kartu ────────────────────────────────────────────────────────────

    /**
     * @return array<int, array{kunci: string, label: string, nilai: ?int, ikon: string, warna: string, latar: string, link: ?string, catatan: ?string}>
     */
    public function kartu(): array
    {
        if (! $this->scope->lengkap()) {
            return [];
        }

        $kartu = $this->jenisEfektif === null
            ? $this->kartuLintasBidang()
            : ($this->jenisEfektif === AccessScope::JENIS_OLAHRAGA_PRESTASI
                ? $this->kartuPrestasi()
                : $this->kartuBidangLain($this->jenisEfektif));

        $kartu[] = $this->buatKartu('organisasi', 'Organisasi', $this->hitungOrganisasi(),
            'bi-building', '#475569', '#f1f5f9', route('admin.organisasi'));

        return $kartu;
    }

    /**
     * Kartu pelengkap di luar data orang.
     *
     * @return array<int, array<string, mixed>>
     */
    public function kartuPelengkap(): array
    {
        if (! $this->scope->lengkap()) {
            return [];
        }

        // Angka event memakai himpunan yang sama dengan daftar event
        // operasional: cakupan akun ditambah status persetujuan/pembatalan.
        $qEvent = Event::query();
        KewenanganEvent::terapkanVisibilitasOperasional($qEvent, $this->scope->user() ?? auth()->user());
        $qPrasarana = Prasarana::query();

        if ($this->jenisEfektif !== null) {
            $qEvent->where('events.jenis_id', $this->jenisEfektif);
            $qPrasarana->where('prasarana.jenis_id', $this->jenisEfektif);
        }

        return [
            $this->buatKartu('event', 'Event', $qEvent->count(), 'bi-calendar-event-fill', '#be185d', '#fce7f3', route('admin.events')),
            $this->buatKartu('prasarana', 'Prasarana', $qPrasarana->count(), 'bi-geo-alt-fill', '#b91c1c', '#fee2e2', route('admin.prasarana')),
        ];
    }

    private function kartuPrestasi(): array
    {
        $jenis = AccessScope::JENIS_OLAHRAGA_PRESTASI;

        $kartu = [$this->buatKartu('total', 'Total Insan Olahraga',
            $this->hitungOrang($this->dasarStatus($jenis, true)),
            'bi-people-fill', '#1e40af', '#dbeafe', route('admin.orang'))];

        foreach (self::KARTU_PRESTASI as $def) {
            $peranIds = $this->peranIds($jenis, $def);
            $lintasCabor = $def['lintas_cabor'] ?? false;

            if ($peranIds === []) {
                $kartu[] = $this->buatKartu($def['kunci'], $def['label'], null, $def['ikon'], $def['warna'], $def['latar'],
                    null, 'Peran ini belum tersedia pada master Peran.');
                continue;
            }

            $q = $this->dasarStatus($jenis, ! $lintasCabor)->whereIn('orang_status.peran_id', $peranIds);

            // Kartu umum lintas cabor tidak menautkan ke daftar orang bagi akun
            // bercabor: angkanya agregat, bukan izin membuka detail.
            $link = ($lintasCabor && $this->scope->caborId() !== null) ? null : route('admin.orang');
            $catatan = ($lintasCabor && $this->scope->caborId() !== null)
                ? 'Angka agregat lintas cabor dalam wilayah Anda.'
                : null;

            $kartu[] = $this->buatKartu($def['kunci'], $def['label'], $this->hitungOrang($q),
                $def['ikon'], $def['warna'], $def['latar'], $link, $catatan);
        }

        return $kartu;
    }

    private function kartuBidangLain(int $jenis): array
    {
        $olahraga = isset(\App\Models\Cabor::TIPE_PER_JENIS[$jenis]);

        $kartu = [$this->buatKartu('total', $olahraga ? 'Total Insan Olahraga' : 'Total Orang Terdata',
            $this->hitungOrang($this->dasarStatus($jenis, true)),
            'bi-people-fill', '#1e40af', '#dbeafe', route('admin.orang'))];

        // Kartu per peran mengikuti master Peran bidang itu sendiri, supaya
        // istilahnya sesuai bidang (misalnya Anggota, Pembina, Pengurus).
        $warna = [['#b45309', '#fef3c7'], ['#047857', '#d1fae5'], ['#6d28d9', '#ede9fe'], ['#0e7490', '#cffafe'], ['#be123c', '#ffe4e6'], ['#1d4ed8', '#dbeafe']];

        foreach (Peran::where('jenis_id', $jenis)->orderBy('id')->get(['id', 'nama']) as $i => $peran) {
            [$w, $l] = $warna[$i % count($warna)];
            $q = $this->dasarStatus($jenis, true)->where('orang_status.peran_id', $peran->id);
            $kartu[] = $this->buatKartu('peran_' . $peran->id, $peran->nama, $this->hitungOrang($q),
                'bi-person-fill', $w, $l, route('admin.orang'));
        }

        return $kartu;
    }

    private function kartuLintasBidang(): array
    {
        $kartu = [$this->buatKartu('total', 'Total Orang Terdata (Semua Bidang)',
            $this->hitungOrang($this->dasarStatus(null, true)),
            'bi-people-fill', '#1e40af', '#dbeafe', route('admin.orang'))];

        $warna = [['#b45309', '#fef3c7'], ['#047857', '#d1fae5'], ['#6d28d9', '#ede9fe'], ['#0e7490', '#cffafe']];

        foreach (Jenis::orderBy('id')->get(['id', 'nama']) as $i => $jenis) {
            [$w, $l] = $warna[$i % count($warna)];
            $kartu[] = $this->buatKartu('bidang_' . $jenis->id, $jenis->nama,
                $this->hitungOrang($this->dasarStatus($jenis->id, true)),
                'bi-diagram-3-fill', $w, $l, route('admin.orang'));
        }

        return $kartu;
    }

    // ── Grafik ───────────────────────────────────────────────────────────

    /**
     * Top 10 Cabor menurut jumlah atlet unik pada Olahraga Prestasi.
     *
     * Tampil hanya untuk akun yang menjangkau Olahraga Prestasi dan tidak
     * terikat satu cabor (Pengprov/Pengcab disembunyikan), dan hanya bila
     * dasbor sedang menampilkan Olahraga Prestasi atau ringkasan lintas
     * bidang. Wilayah mengikuti akun: akun kab/kota melihat atlet di
     * wilayahnya, akun provinsi melihat seluruh wilayah.
     */
    public function tampilkanTopCabor(): bool
    {
        return $this->scope->aksesOlahragaPrestasi()
            && $this->scope->caborId() === null
            && ($this->jenisEfektif === null || $this->jenisEfektif === AccessScope::JENIS_OLAHRAGA_PRESTASI);
    }

    /** @return array<int, array{nama: string, total: int}> */
    public function topCabor(): array
    {
        if (! $this->tampilkanTopCabor()) {
            return [];
        }

        $jenis = AccessScope::JENIS_OLAHRAGA_PRESTASI;
        $atlet = $this->peranIds($jenis, ['peran' => 'Atlet']);

        if ($atlet === []) {
            return [];
        }

        return $this->dasarStatus($jenis, true)
            ->join('cabors', 'cabors.id', '=', 'orang_status.cabor_id')
            ->whereIn('orang_status.peran_id', $atlet)
            ->groupBy('cabors.id', 'cabors.nama')
            ->orderByDesc('total')
            ->orderBy('cabors.nama')
            ->limit(10)
            ->get(['cabors.nama', DB::raw('COUNT(DISTINCT orang_status.orang_id) as total')])
            ->map(fn ($r) => ['nama' => $r->nama, 'total' => (int) $r->total])
            ->all();
    }

    /** @return array{L: int, P: int} */
    public function gender(): array
    {
        if (! $this->scope->lengkap()) {
            return ['L' => 0, 'P' => 0];
        }

        $baris = $this->dasarStatus($this->jenisEfektif, true)
            ->whereIn('orang.gender', ['L', 'P'])
            ->groupBy('orang.gender')
            ->get(['orang.gender', DB::raw('COUNT(DISTINCT orang_status.orang_id) as total')])
            ->pluck('total', 'gender');

        return ['L' => (int) ($baris['L'] ?? 0), 'P' => (int) ($baris['P'] ?? 0)];
    }

    /** @return array<int, array{nama: string, total: int}> */
    public function perBidang(): array
    {
        if (! $this->scope->lengkap()) {
            return [];
        }

        $jenisList = Jenis::orderBy('id')->get(['id', 'nama']);
        if ($this->jenisEfektif !== null) {
            $jenisList = $jenisList->where('id', $this->jenisEfektif);
        }

        return $jenisList->map(fn ($j) => [
            'nama'  => $j->nama,
            'total' => $this->hitungOrang($this->dasarStatus($j->id, true)),
        ])->values()->all();
    }

    /** @return array<int, array{nama: string, total: int}> */
    public function perKabKota(): array
    {
        if (! $this->scope->lengkap()) {
            return [];
        }

        return $this->dasarStatus($this->jenisEfektif, true)
            ->join('kab_kota', 'kab_kota.id', '=', 'orang.domisili_id')
            ->groupBy('kab_kota.id', 'kab_kota.name')
            ->orderByDesc('total')
            ->limit(15)
            ->get(['kab_kota.name as nama', DB::raw('COUNT(DISTINCT orang_status.orang_id) as total')])
            ->map(fn ($r) => ['nama' => $r->nama, 'total' => (int) $r->total])
            ->all();
    }

    public function totalOrang(): int
    {
        return $this->scope->lengkap() ? $this->hitungOrang($this->dasarStatus($this->jenisEfektif, true)) : 0;
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    /**
     * Baris status aktif milik orang yang tidak terhapus, dalam wilayah akun.
     *
     * Dibangun dengan query builder (bukan model) supaya TenancyScope pada
     * Orang tidak ikut memaksakan pencocokan cabor — pengecualian kartu umum
     * lintas cabor harus dapat dihitung. Seluruh batas cakupan diterapkan
     * eksplisit di sini.
     */
    private function dasarStatus(?int $jenis, bool $batasiCabor): Builder
    {
        $q = DB::table('orang_status')
            ->join('orang', 'orang.id', '=', 'orang_status.orang_id')
            ->whereNull('orang.deleted_at')
            ->where('orang_status.is_active', true);

        if ($this->scope->kabKotaId() !== null) {
            $q->where('orang.domisili_id', $this->scope->kabKotaId());
        }

        if ($this->scope->disabilitasSaja()) {
            $q->where('orang.disabilitas', true);
        }

        // Domain akun selalu berlaku; bidang yang dipilih mempersempit lagi.
        if ($this->scope->jenisId() !== null) {
            $q->where('orang_status.jenis_id', $this->scope->jenisId());
        }
        if ($jenis !== null) {
            $q->where('orang_status.jenis_id', $jenis);
        }

        if ($batasiCabor && $this->scope->caborId() !== null) {
            $q->where('orang_status.cabor_id', $this->scope->caborId());
        }

        return $q;
    }

    private function hitungOrang(Builder $q): int
    {
        return (int) $q->distinct()->count('orang_status.orang_id');
    }

    private function hitungOrganisasi(): int
    {
        // Organisasi memakai TenancyScope milik akun (domain, wilayah, cabor).
        $q = Organisasi::query();

        if ($this->jenisEfektif !== null) {
            $q->where('organisasi.jenis_id', $this->jenisEfektif);
        }

        return $q->count();
    }

    /**
     * ID peran pada sebuah domain menurut nama persis atau awalan.
     *
     * @param  array{peran?: string, awalan?: string}  $def
     * @return array<int, int>
     */
    private function peranIds(int $jenis, array $def): array
    {
        $q = Peran::where('jenis_id', $jenis);

        if (isset($def['awalan'])) {
            $q->where('nama', 'like', $def['awalan'] . '%');
        } else {
            $q->where('nama', $def['peran']);
        }

        return $q->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function buatKartu(string $kunci, string $label, ?int $nilai, string $ikon, string $warna, string $latar, ?string $link, ?string $catatan = null): array
    {
        return compact('kunci', 'label', 'nilai', 'ikon', 'warna', 'latar', 'link', 'catatan');
    }
}
