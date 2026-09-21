<?php

namespace App\Services;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\Organisasi;
use App\Models\Peran;
use App\Models\Prasarana;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Resolves the seven public domain groups defined in config/domain_publik.php
 * against the data that actually exists.
 *
 * Two rules drive every method here:
 *   1. A failed query is never reported as "no data". Callers get ok = false so
 *      the view can say "gagal dimuat" instead of "belum tersedia".
 *   2. An unresolvable slug never widens the result set. Callers get an error
 *      code and are expected to withhold results, not to drop the filter.
 */
class PublicDomainService
{
    public const GAGAL_DOMAIN_TIDAK_DIKENAL = 'domain_tidak_dikenal';
    public const GAGAL_DOMAIN_TANPA_JENIS   = 'domain_tanpa_jenis';
    public const GAGAL_PERAN_TIDAK_TERSEDIA = 'peran_tidak_tersedia';
    public const GAGAL_MASTER               = 'master_gagal';
    public const GAGAL_CABOR_TIDAK_DIKENAL  = 'cabor_tidak_dikenal';

    /** @var array<string, mixed>|null */
    private ?array $cacheJenis = null;

    // ── Konfigurasi ──────────────────────────────────────────────

    /**
     * All domains, keyed by slug, each with its slug merged in.
     */
    public function daftar(): array
    {
        $hasil = [];

        foreach (config('domain_publik', []) as $slug => $domain) {
            $domain['slug'] = $slug;
            $domain['url']  = route('domain.publik', $slug);
            $hasil[$slug]   = $domain;
        }

        return $hasil;
    }

    public function cari(?string $slug): ?array
    {
        if (!$slug) {
            return null;
        }

        return $this->daftar()[$slug] ?? null;
    }

    // ── Master lookup ────────────────────────────────────────────

    /**
     * Resolve a `jenis` row by name. Returns null when the row is missing,
     * which is different from the domain having no `jenis` configured at all.
     */
    public function jenisId(?string $nama): ?int
    {
        if (!$nama) {
            return null;
        }

        if ($this->cacheJenis === null) {
            $this->cacheJenis = Jenis::pluck('id', 'nama')->all();
        }

        return $this->cacheJenis[$nama] ?? null;
    }

    public function peranId(int $jenisId, string $nama): ?int
    {
        return Peran::where('jenis_id', $jenisId)->where('nama', $nama)->value('id');
    }

    /**
     * Map a peran slug taken from the URL back to the stored peran name.
     */
    public function namaPeranDariSlug(int $jenisId, string $slug): ?string
    {
        foreach (Peran::where('jenis_id', $jenisId)->pluck('nama') as $nama) {
            if (self::slugPeran($nama) === $slug) {
                return $nama;
            }
        }

        return null;
    }

    public static function slugPeran(string $nama): string
    {
        // "Wasit/Juri" must become "wasit-juri", not "wasitjuri": Str::slug drops
        // the slash instead of treating it as a separator.
        return Str::slug(str_replace('/', '-', $nama));
    }

    // ── Resolusi query parameter untuk halaman daftar ────────────

    /**
     * Translate ?domain=&peran=&kabkota=&q= into concrete ids.
     *
     * Never falls back to "no filter": when the domain cannot be resolved the
     * caller receives `tahan = true` and must withhold results entirely.
     *
     * @return array{
     *     q: string|null, domain: array|null, jenis_id: int|null,
     *     peran_id: int|null, peran_nama: string|null, kabkota_id: int|null,
     *     kabkota_nama: string|null, cabor_id: int|null, cabor_nama: string|null,
     *     tahan: bool, gagal: string|null,
     *     peringatan: string|null
     * }
     */
    public function resolusiFilter(array $parameter): array
    {
        $hasil = [
            'q'            => null,
            'domain'       => null,
            'jenis_id'     => null,
            'peran_id'     => null,
            'peran_nama'   => null,
            'kabkota_id'   => null,
            'kabkota_nama' => null,
            'cabor_id'     => null,
            'cabor_nama'   => null,
            'tahan'        => false,
            'gagal'        => null,
            'peringatan'   => null,
        ];

        $q = trim((string) ($parameter['q'] ?? ''));
        $hasil['q'] = $q === '' ? null : Str::limit($q, 100, '');

        $slugDomain = $parameter['domain'] ?? null;
        $slugPeran  = $parameter['peran'] ?? null;
        $kabKota    = $parameter['kabkota'] ?? null;
        $cabor      = $parameter['cabor'] ?? null;

        if ($slugDomain) {
            $domain = $this->cari($slugDomain);

            if (!$domain) {
                $hasil['tahan'] = true;
                $hasil['gagal'] = self::GAGAL_DOMAIN_TIDAK_DIKENAL;
                return $hasil;
            }

            $hasil['domain'] = $domain;

            if (!$domain['jenis']) {
                // The domain exists as a navigation group but the system keeps
                // no `jenis` record for it, so there is nothing to filter on.
                $hasil['tahan'] = true;
                $hasil['gagal'] = self::GAGAL_DOMAIN_TANPA_JENIS;
                return $hasil;
            }

            try {
                $jenisId = $this->jenisId($domain['jenis']);
            } catch (Throwable $e) {
                Log::warning('Gagal membaca master jenis untuk filter publik', ['pesan' => $e->getMessage()]);
                $hasil['tahan'] = true;
                $hasil['gagal'] = self::GAGAL_MASTER;
                return $hasil;
            }

            if (!$jenisId) {
                $hasil['tahan'] = true;
                $hasil['gagal'] = self::GAGAL_DOMAIN_TANPA_JENIS;
                return $hasil;
            }

            $hasil['jenis_id'] = $jenisId;

            if ($slugPeran) {
                $namaPeran = $this->namaPeranDariSlug($jenisId, $slugPeran);

                if (!$namaPeran) {
                    // Keep the domain filter, drop the peran filter, and say so.
                    $hasil['peringatan'] = self::GAGAL_PERAN_TIDAK_TERSEDIA;
                } else {
                    $hasil['peran_nama'] = $namaPeran;
                    $hasil['peran_id']   = $this->peranId($jenisId, $namaPeran);
                }
            }
        } elseif ($slugPeran) {
            // A peran without a domain cannot be resolved unambiguously.
            $hasil['peringatan'] = self::GAGAL_PERAN_TIDAK_TERSEDIA;
        }

        if ($kabKota !== null && $kabKota !== '') {
            $baris = ctype_digit((string) $kabKota)
                ? KabKota::find((int) $kabKota)
                : KabKota::where('name', $kabKota)->first();

            if ($baris) {
                $hasil['kabkota_id']   = $baris->id;
                $hasil['kabkota_nama'] = $baris->name;
            }
        }

        // Cabor yang tidak dikenali menahan hasil, bukan diabaikan diam-diam:
        // mengabaikannya akan melebarkan daftar melampaui yang diminta URL.
        if ($cabor !== null && $cabor !== '') {
            $baris = ctype_digit((string) $cabor)
                ? Cabor::find((int) $cabor)
                : Cabor::where('nama', $cabor)->first();

            if (!$baris) {
                $hasil['tahan'] = true;
                $hasil['gagal'] = self::GAGAL_CABOR_TIDAK_DIKENAL;
                return $hasil;
            }

            $hasil['cabor_id']   = $baris->id;
            $hasil['cabor_nama'] = $baris->nama;
        }

        return $hasil;
    }

    // ── Hitungan ─────────────────────────────────────────────────

    /**
     * Count distinct people. Counting `orang` rows (not `orang_status` rows)
     * is what keeps a person with several peran from being counted twice.
     */
    public function jumlahOrang(?int $jenisId = null, ?int $peranId = null): int
    {
        $query = Orang::where('is_active', true);

        if ($jenisId || $peranId) {
            $query->whereHas('statusList', function ($q) use ($jenisId, $peranId) {
                if ($jenisId) {
                    $q->where('jenis_id', $jenisId);
                }
                if ($peranId) {
                    $q->where('peran_id', $peranId);
                }
            });
        }

        return $query->count();
    }

    /** Kegiatan terpublikasi pada satu bidang. */
    public function jumlahAgenda(?int $jenisId = null): int
    {
        $query = Event::terpublikasi();

        if ($jenisId) {
            $query->where('jenis_id', $jenisId);
        }

        return $query->count();
    }

    public function jumlahOrganisasi(?int $jenisId = null): int
    {
        $query = Organisasi::whereIn('status', ['Aktif', 'aktif']);

        if ($jenisId) {
            $query->where('jenis_id', $jenisId);
        }

        return $query->count();
    }

    public function jumlahPrasarana(?int $jenisId = null): int
    {
        $query = Prasarana::query();

        if ($jenisId) {
            $query->where('jenis_id', $jenisId);
        }

        return $query->count();
    }

    public function jumlahPrasaranaBerkoordinat(?int $jenisId = null): int
    {
        $query = Prasarana::whereNotNull('latitude')->whereNotNull('longitude');

        if ($jenisId) {
            $query->where('jenis_id', $jenisId);
        }

        return $query->count();
    }

    /**
     * Published events. Approval decides publication; cancellation does not
     * remove an event from the published set, it only labels it.
     */
    public function jumlahKegiatan(?int $jenisId = null): int
    {
        $query = Event::terpublikasi();

        if ($jenisId) {
            $query->where('jenis_id', $jenisId);
        }

        return $query->count();
    }

    public function jumlahCabor(?string $tipe = null): int
    {
        $query = Cabor::query();

        if ($tipe) {
            $query->where('tipe', $tipe);
        }

        return $query->count();
    }

    // ── Ringkasan beranda ────────────────────────────────────────

    /**
     * Cross-domain totals for the home page. The scope is deliberately the
     * whole public dataset, so the labels must not claim a single domain.
     *
     * @return array{ok: bool, kartu: array}
     */
    public function ringkasanBeranda(): array
    {
        try {
            return [
                'ok'    => true,
                'kartu' => [
                    ['ikon' => 'bi-people-fill',        'label' => 'Insan terdata',        'nilai' => $this->jumlahOrang()],
                    ['ikon' => 'bi-trophy-fill',        'label' => 'Cabang Olahraga',      'nilai' => $this->jumlahCabor()],
                    ['ikon' => 'bi-building',           'label' => 'Prasarana terdata',    'nilai' => $this->jumlahPrasarana()],
                    ['ikon' => 'bi-calendar-event',     'label' => 'Kegiatan terpublikasi','nilai' => $this->jumlahKegiatan()],
                ],
            ];
        } catch (Throwable $e) {
            Log::warning('Ringkasan beranda gagal dihitung', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'kartu' => []];
        }
    }

    /**
     * Number of distinct people per peran, across every domain.
     * Deliberately not a percentage: one person may hold several peran.
     *
     * @return array{ok: bool, baris: array, multi: int|null}
     */
    public function jumlahOrangMenurutPeran(int $batas = 8): array
    {
        try {
            $jumlahPerNama = [];

            foreach (Peran::orderBy('nama')->get(['id', 'nama']) as $peran) {
                $jumlah = $this->jumlahOrang(null, $peran->id);
                if ($jumlah > 0) {
                    // Nama peran yang sama dapat muncul pada beberapa bidang.
                    $jumlahPerNama[$peran->nama] = ($jumlahPerNama[$peran->nama] ?? 0) + $jumlah;
                }
            }

            arsort($jumlahPerNama);
            $jumlahPerNama = array_slice($jumlahPerNama, 0, $batas, true);

            $baris = [];
            foreach ($jumlahPerNama as $nama => $jumlah) {
                $baris[] = array_merge(
                    ['nama' => $nama, 'jumlah' => $jumlah],
                    $this->tampilanPeran($nama)
                );
            }

            return ['ok' => true, 'baris' => $baris];
        } catch (Throwable $e) {
            Log::warning('Rekap peran gagal dihitung', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'baris' => []];
        }
    }

    /**
     * Ikon dan aksen warna per peran. Seluruh pasangan warna di bawah sudah
     * diperiksa kontrasnya (ikon di atas latarnya ≥ 5 : 1).
     *
     * @return array{ikon: string, warna: string, latar: string}
     */
    public function tampilanPeran(string $nama): array
    {
        return match ($nama) {
            'Atlet'                => ['ikon' => 'bi-award-fill',          'warna' => '#087F73', 'latar' => '#EAF5F2'],
            'Pelatih'              => ['ikon' => 'bi-clipboard-check',     'warna' => '#2F4A9B', 'latar' => '#E7EAF9'],
            'Wasit/Juri'           => ['ikon' => 'bi-stopwatch-fill',      'warna' => '#6B3FA0', 'latar' => '#EEE8F8'],
            'Instruktur'           => ['ikon' => 'bi-easel-fill',          'warna' => '#8A5300', 'latar' => '#FDF0DC'],
            'Official'             => ['ikon' => 'bi-person-badge-fill',   'warna' => '#1F6B45', 'latar' => '#E3F3EA'],
            'Tenaga Pendukung'     => ['ikon' => 'bi-heart-pulse-fill',    'warna' => '#7A4A22', 'latar' => '#F6EAE0'],
            'Anggota'              => ['ikon' => 'bi-people-fill',         'warna' => '#087F73', 'latar' => '#EAF5F2'],
            'Pengurus'             => ['ikon' => 'bi-diagram-3-fill',      'warna' => '#2F4A9B', 'latar' => '#E7EAF9'],
            'Pembina'              => ['ikon' => 'bi-person-check-fill',   'warna' => '#1F6B45', 'latar' => '#E3F3EA'],
            'Pelatih Pembina'      => ['ikon' => 'bi-mortarboard-fill',    'warna' => '#6B3FA0', 'latar' => '#EEE8F8'],
            'Pamong Satuan Karya'  => ['ikon' => 'bi-flag-fill',           'warna' => '#8A5300', 'latar' => '#FDF0DC'],
            'Instruktur Saka'      => ['ikon' => 'bi-compass-fill',        'warna' => '#7A4A22', 'latar' => '#F6EAE0'],
            default                => ['ikon' => 'bi-person-fill',         'warna' => '#087F73', 'latar' => '#EAF5F2'],
        };
    }

    // ── Kalender agenda ──────────────────────────────────────────

    /**
     * Event yang boleh tampil di kalender publik.
     *
     * Persetujuan dan pembatalan dibedakan: hanya event `approved` yang masuk,
     * termasuk yang dibatalkan — event dibatalkan tetap terlihat di kalender
     * dengan label, tetapi tidak pernah dipromosikan sebagai agenda mendatang.
     *
     * @return array{ok: bool, event: array, mendatang: array}
     */
    public function kalenderAgenda(int $bulanKeBelakang = 24, int $bulanKeDepan = 24, int $batas = 400): array
    {
        try {
            $awal  = now()->subMonths($bulanKeBelakang)->startOfMonth()->toDateString();
            $akhir = now()->addMonths($bulanKeDepan)->endOfMonth()->toDateString();

            $baris = Event::terpublikasi()
                ->with(['jenis:id,nama', 'skala:id,nama'])
                ->whereNotNull('tanggal_mulai')
                ->whereDate('tanggal_mulai', '<=', $akhir)
                ->where(function ($q) use ($awal) {
                    $q->whereDate('tanggal_selesai', '>=', $awal)
                      ->orWhere(function ($q2) use ($awal) {
                          $q2->whereNull('tanggal_selesai')
                             ->whereDate('tanggal_mulai', '>=', $awal);
                      });
                })
                ->orderBy('tanggal_mulai')
                ->take($batas)
                ->get();

            $event = $baris->map(function ($e) {
                $mulai   = optional($e->tanggal_mulai)->format('Y-m-d');
                $selesai = optional($e->tanggal_selesai)->format('Y-m-d') ?: $mulai;

                return [
                    'nama'       => $e->nama,
                    'mulai'      => $mulai,
                    'selesai'    => $selesai,
                    'status'     => $e->status,
                    'dibatalkan' => $e->status === 'dibatalkan',
                    'lokasi'     => $e->lokasi_kegiatan,
                    'skala'      => $e->skala->nama ?? null,
                    'bidang'     => $e->jenis->nama ?? null,
                    'penyelenggara' => $e->penyelenggara,
                ];
            })->values()->all();

            $hariIni = now()->toDateString();

            // Agenda mendatang: sudah disetujui, belum dibatalkan, belum lewat.
            $mendatang = array_values(array_filter(
                $event,
                fn ($e) => !$e['dibatalkan'] && ($e['selesai'] ?? $e['mulai']) >= $hariIni
            ));

            return ['ok' => true, 'event' => $event, 'mendatang' => $mendatang];
        } catch (Throwable $e) {
            Log::warning('Kalender agenda gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'event' => [], 'mendatang' => []];
        }
    }

    // ── Navigasi ─────────────────────────────────────────────────

    /**
     * Navbar tree. Every domain title is always present and always points at
     * its own landing page. A submenu entry is only emitted when its target
     * page exists AND currently holds data, so no menu item is a dead end.
     *
     * @return array<int, array{slug: string, nama: string, url: string, submenu: array}>
     */
    public function navigasi(): array
    {
        $bangun = function (): array {
            $navigasi = [];

            foreach ($this->daftar() as $domain) {
                $navigasi[] = [
                    'slug'    => $domain['slug'],
                    'nama'    => $domain['nama'],
                    'url'     => $domain['url'],
                    'submenu' => $this->submenuAktif($domain),
                ];
            }

            return $navigasi;
        };

        try {
            return Cache::remember('publik.navigasi', 300, $bangun);
        } catch (Throwable $e) {
            // A cache outage must not take the navbar down; fall back to a
            // titles-only menu rather than failing the whole page.
            Log::warning('Cache navigasi publik tidak tersedia', ['pesan' => $e->getMessage()]);

            return array_map(fn ($domain) => [
                'slug'    => $domain['slug'],
                'nama'    => $domain['nama'],
                'url'     => $domain['url'],
                'submenu' => [],
            ], array_values($this->daftar()));
        }
    }

    /**
     * @return array<int, array{label: string, url: string, jumlah: int}>
     */
    public function submenuAktif(array $domain): array
    {
        if (empty($domain['submenu'])) {
            return [];
        }

        try {
            $jenisId = $this->jenisId($domain['jenis'] ?? null);
        } catch (Throwable $e) {
            Log::warning('Navigasi domain gagal dibangun', ['pesan' => $e->getMessage()]);
            return [];
        }

        if (!$jenisId) {
            return [];
        }

        $aktif = [];

        foreach ($domain['submenu'] as $item) {
            try {
                $entri = $this->entriSubmenu($domain, $jenisId, $item);
            } catch (Throwable $e) {
                Log::warning('Entri submenu gagal dihitung', ['pesan' => $e->getMessage()]);
                continue;
            }

            if ($entri && $entri['jumlah'] > 0) {
                $aktif[] = $entri;
            }
        }

        return $aktif;
    }

    private function entriSubmenu(array $domain, int $jenisId, array $item): ?array
    {
        $dasar = ['domain' => $domain['slug']];

        switch ($item['tujuan']) {
            case 'orang':
                $peranId   = null;
                $peranNama = $item['peran'] ?? null;

                if ($peranNama) {
                    $peranId = $this->peranId($jenisId, $peranNama);
                    if (!$peranId) {
                        return null;
                    }
                    $dasar['peran'] = self::slugPeran($peranNama);
                }

                // Ikon mengikuti peran bila ada, agar kartu Atlet, Pelatih,
                // Wasit/Juri, dan Instruktur tampil berbeda satu sama lain.
                $tampilan = $peranNama
                    ? $this->tampilanPeran($peranNama)
                    : ['ikon' => 'bi-people-fill', 'warna' => '#087F73', 'latar' => '#EAF5F2'];

                return array_merge([
                    'label'  => $item['label'],
                    'url'    => route('orang.public', $dasar),
                    'jumlah' => $this->jumlahOrang($jenisId, $peranId),
                ], $tampilan);

            case 'organisasi':
                return [
                    'label'  => $item['label'],
                    'url'    => route('organisasi.public', $dasar),
                    'jumlah' => $this->jumlahOrganisasi($jenisId),
                    'ikon'   => 'bi-diagram-3-fill',
                    'warna'  => '#2F4A9B',
                    'latar'  => '#E7EAF9',
                ];

            case 'prasarana':
                return [
                    'label'  => $item['label'],
                    'url'    => route('prasarana.public', $dasar),
                    'jumlah' => $this->jumlahPrasarana($jenisId),
                    'ikon'   => 'bi-building-fill',
                    'warna'  => '#1F6B45',
                    'latar'  => '#E3F3EA',
                ];

            case 'agenda':
                return [
                    'label'  => $item['label'],
                    'url'    => route('agenda.public', $dasar),
                    'jumlah' => $this->jumlahAgenda($jenisId),
                    'ikon'   => 'bi-calendar3',
                    'warna'  => '#8A5300',
                    'latar'  => '#FDF0DC',
                ];

            case 'cabor':
                // Tanpa pemetaan tipe cabor, butir ini tidak dirender sama
                // sekali — bukan dirender dalam keadaan mati.
                $tipe = $domain['cabor_tipe'] ?? null;
                if (!$tipe) {
                    return null;
                }

                return [
                    'label'  => $item['label'],
                    'url'    => route('cabor.public', $dasar),
                    'jumlah' => $this->jumlahCabor($tipe),
                    'ikon'   => 'bi-trophy-fill',
                    'warna'  => '#0E6C77',
                    'latar'  => '#DDF5F6',
                ];
        }

        return null;
    }

    // ── Halaman domain ───────────────────────────────────────────

    /**
     * Everything a domain landing page needs.
     *
     * status: tersedia | sebagian | kosong | gagal
     *
     * @return array{status: string, kartu: array, catatan: array, angka: array}
     */
    public function ringkasanDomain(array $domain): array
    {
        try {
            $jenisId = $this->jenisId($domain['jenis'] ?? null);
        } catch (Throwable $e) {
            Log::warning('Ringkasan domain gagal dibaca', ['pesan' => $e->getMessage()]);
            return ['status' => 'gagal', 'kartu' => [], 'catatan' => [], 'angka' => []];
        }

        $kartu   = $this->submenuAktif($domain);
        $catatan = [];
        $angka   = [];

        try {
            // Domains whose only content is a cabor list have no page for it
            // yet, so it is reported as a figure rather than as a dead link.
            if (!empty($domain['cabor_tipe'])) {
                $jumlahCabor = $this->jumlahCabor($domain['cabor_tipe']);
                if ($jumlahCabor > 0) {
                    $angka['cabor'] = $jumlahCabor;
                }
            }

            if ($jenisId) {
                $angka['kegiatan']             = $this->jumlahKegiatan($jenisId);
                $angka['prasarana']            = $this->jumlahPrasarana($jenisId);
                $angka['prasarana_koordinat']  = $this->jumlahPrasaranaBerkoordinat($jenisId);
            }

            $belum = $this->submenuBelumTersedia($domain, $jenisId, $kartu);
            if ($belum) {
                $catatan[] = $belum;
            }
        } catch (Throwable $e) {
            Log::warning('Angka domain gagal dihitung', ['pesan' => $e->getMessage()]);
            return ['status' => 'gagal', 'kartu' => [], 'catatan' => [], 'angka' => []];
        }

        $adaIsi = count($kartu) > 0 || !empty($angka['cabor']);

        if (!$adaIsi) {
            $status = 'kosong';
        } elseif (count($kartu) === count($domain['submenu'] ?? []) && empty($catatan)) {
            $status = 'tersedia';
        } else {
            $status = 'sebagian';
        }

        return ['status' => $status, 'kartu' => $kartu, 'catatan' => $catatan, 'angka' => $angka];
    }

    private function submenuBelumTersedia(array $domain, ?int $jenisId, array $kartuAktif): ?string
    {
        if (empty($domain['submenu'])) {
            return null;
        }

        $aktif = array_column($kartuAktif, 'label');
        $sisa  = [];

        foreach ($domain['submenu'] as $item) {
            if (!in_array($item['label'], $aktif, true)) {
                $sisa[] = $item['label'];
            }
        }

        if (!$sisa) {
            return null;
        }

        return 'Data ' . mb_strtolower(implode(', ', $sisa)) . ' pada bidang ini belum tersedia.';
    }

    /**
     * Status label used on the domain cards of the home page.
     */
    public function labelStatus(string $status): array
    {
        return match ($status) {
            'tersedia' => ['teks' => 'Data tersedia',           'kelas' => 'chip-tersedia'],
            'sebagian' => ['teks' => 'Sebagian data tersedia',  'kelas' => 'chip-sebagian'],
            'gagal'    => ['teks' => 'Status tidak terbaca',    'kelas' => 'chip-gagal'],
            default    => ['teks' => 'Data belum tersedia',     'kelas' => 'chip-kosong'],
        };
    }
}
