<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Cabor;
use App\Models\Event;
use App\Models\Informasi;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\Organisasi;
use App\Models\Peran;
use App\Models\Prasarana;
use App\Models\Skala;
use App\Services\PublicDomainService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class LandingController extends Controller
{
    /** Banyak kartu venue yang dirender di halaman bidang (kelipatan 2 dan 3). */
    private const JUMLAH_KARTU_VENUE = 12;

    public function __construct(private PublicDomainService $domain)
    {
    }

    /**
     * Beranda publik — "Satu Data Kepemudaan dan Keolahragaan Integratif".
     *
     * Every figure is computed at render time. A failed query is reported as a
     * failure, never as an empty result.
     */
    public function index()
    {
        $ringkasan = $this->domain->ringkasanBeranda();
        $peran     = $this->domain->jumlahOrangMenurutPeran();

        $kartuDomain = [];
        foreach ($this->domain->daftar() as $item) {
            $kartuDomain[] = [
                'domain' => $item,
                'status' => $this->domain->ringkasanDomain($item)['status'],
            ];
        }

        return view('public.beranda', [
            'ringkasan'   => $ringkasan,
            'peran'       => $peran,
            'kartuDomain' => $kartuDomain,
            'kalender'    => $this->domain->kalenderAgenda(),
            'informasi'   => $this->informasiTerbaru(6),
        ]);
    }

    /**
     * Halaman pengantar satu bidang.
     */
    public function domainShow(string $slug)
    {
        $domain = $this->domain->cari($slug);

        abort_if(!$domain, 404);

        $ringkas = $this->domain->ringkasanDomain($domain);
        $jenisId = $domain['jenis'] ? $this->domain->jenisId($domain['jenis']) : null;

        return view('public.domain', [
            'domain'       => $domain,
            'domainAktif'  => $slug,
            'ringkas'      => $ringkas,
            'agenda'       => $jenisId ? $this->agendaTerdekat(3, $jenisId) : null,
            'titikPeta'    => $jenisId ? $this->titikPrasarana($jenisId) : null,
        ]);
    }

    // ── Halaman konten ───────────────────────────────────────────

    public function informasiIndex(Request $request)
    {
        // Hanya artikel terbit yang dapat diakses publik (T-1).
        $query = Informasi::where('status', 'published');

        $kata = trim((string) $request->query('q', ''));
        if ($kata !== '') {
            $query->where('judul', 'like', '%' . Str::limit($kata, 100, '') . '%');
        }

        $informasi = $query->latest()
            ->paginate(12, ['id', 'judul', 'slug', 'gambar', 'isi', 'created_at'])
            ->withQueryString();

        return view('public.informasi-index', compact('informasi'));
    }

    public function informasiShow($slug)
    {
        // T-1: only published articles are reachable from the public site.
        // Draft articles must not be readable by guessing the slug.
        $item = Informasi::where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        // Artikel lain yang juga sudah terbit, untuk tautan lanjutan.
        $lainnya = Informasi::where('status', 'published')
            ->where('id', '!=', $item->id)
            ->latest()
            ->take(3)
            ->get(['id', 'judul', 'slug', 'gambar', 'created_at']);

        return view('public.informasi-show', compact('item', 'lainnya'));
    }

    // ── Halaman daftar (tema lama, menerima query parameter) ─────

    /**
     * /data-orang — daftar insan olahraga.
     *
     * Dirender di sisi server supaya daftar tetap terbaca tanpa JavaScript,
     * penyaringan tetap tercermin pada URL, dan paginasi memakai view publik.
     * Kolom yang diambil dibatasi pada yang benar-benar ditampilkan; `nik`,
     * `telp`, `alamat`, dan `tgl_lahir` tidak pernah ikut terbaca.
     */
    public function orangIndex(Request $request)
    {
        $filter  = $this->filterDari($request);
        $jenis   = Jenis::orderBy('nama')->get(['id', 'nama']);
        $kabKota = KabKota::orderBy('name')->get(['id', 'name']);

        // Pilihan peran dan cabor mengikuti bidang yang sedang dipilih; tanpa
        // bidang, keduanya tidak ditawarkan karena namanya bisa berulang.
        $peran  = collect();
        $cabors = collect();

        if ($filter['jenis_id']) {
            try {
                $peran = Peran::where('jenis_id', $filter['jenis_id'])
                    ->orderBy('nama')->get(['id', 'nama']);
                $cabors = Cabor::whereHas('orangStatus', fn ($q) => $q->where('jenis_id', $filter['jenis_id']))
                    ->orderBy('nama')->get(['id', 'nama']);
            } catch (Throwable $e) {
                Log::warning('Pilihan penyaring orang gagal dimuat', ['pesan' => $e->getMessage()]);
            }
        }

        return view('public.orang', [
            'filter'  => $filter,
            'jenis'   => $jenis,
            'kabKota' => $kabKota,
            'peran'   => $peran,
            'cabors'  => $cabors,
            'hasil'   => $this->daftarOrang($filter),
        ]);
    }

    /**
     * Kueri daftar orang untuk halaman publik.
     *
     * @return array{ok: bool, data: \Illuminate\Contracts\Pagination\LengthAwarePaginator|null}
     */
    private function daftarOrang(array $filter): array
    {
        if ($filter['tahan']) {
            return ['ok' => true, 'data' => null];
        }

        try {
            $query = Orang::query()
                ->where('is_active', true)
                ->with([
                    'domisili:id,name',
                    'statusList' => fn ($q) => $q->where('is_active', true)
                        ->select('id', 'orang_id', 'jenis_id', 'peran_id', 'cabor_id'),
                    'statusList.peran:id,nama',
                    'statusList.cabor:id,nama',
                    'statusList.jenis:id,nama',
                ]);

            if ($filter['q']) {
                // Pencarian publik hanya atas nama dan ID SPORTIF. NIK tidak
                // pernah bisa dicari dari permukaan publik.
                $kata = $filter['q'];
                $query->where(function ($q) use ($kata) {
                    $q->where('nama', 'like', '%' . $kata . '%')
                      ->orWhere('sportif_id', 'like', '%' . $kata . '%');
                });
            }

            if ($filter['jenis_id'] || $filter['peran_id'] || $filter['cabor_id']) {
                $query->whereHas('statusList', function ($q) use ($filter) {
                    $q->where('is_active', true);
                    if ($filter['jenis_id']) $q->where('jenis_id', $filter['jenis_id']);
                    if ($filter['peran_id']) $q->where('peran_id', $filter['peran_id']);
                    if ($filter['cabor_id']) $q->where('cabor_id', $filter['cabor_id']);
                });
            }

            if ($filter['kabkota_id']) {
                $query->where('domisili_id', $filter['kabkota_id']);
            }

            $data = $query->orderBy('nama')
                ->paginate(20, ['id', 'sportif_id', 'nama', 'gender', 'disabilitas', 'domisili_id'])
                ->withQueryString();

            return ['ok' => true, 'data' => $data];
        } catch (Throwable $e) {
            Log::warning('Daftar orang publik gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'data' => null];
        }
    }


    /**
     * /prasarana — peta dan daftar venue.
     *
     * Dirender di sisi server: peta, kartu venue, dan paginasi memakai data
     * yang sama, sehingga daftar tetap terbaca tanpa JavaScript. Kolom
     * narahubung dan teleponnya tidak pernah ikut terbaca.
     */
    public function prasaranaIndex(Request $request)
    {
        $filter  = $this->filterDari($request);
        $kabKota = KabKota::orderBy('name')->get(['id', 'name']);

        // Pilihan kategori/standar/pengelola dibangun dari nilai yang benar-benar
        // ada pada data, sehingga tidak ada pilihan yang pasti tidak berhasil.
        $pilihan = ['kategori' => collect(), 'standar' => collect(), 'pengelola' => collect()];
        $cabors  = collect();

        try {
            foreach (array_keys($pilihan) as $kolom) {
                $pilihan[$kolom] = Prasarana::whereNotNull($kolom)->where($kolom, '!=', '')
                    ->distinct()->orderBy($kolom)->pluck($kolom);
            }
            $cabors = Cabor::whereHas('prasarana')->orderBy('nama')->get(['id', 'nama']);
        } catch (Throwable $e) {
            Log::warning('Pilihan penyaring prasarana gagal dimuat', ['pesan' => $e->getMessage()]);
        }

        $tambahan = [
            'kategori'  => $request->string('kategori')->toString() ?: null,
            'standar'   => $request->string('standar')->toString() ?: null,
            'pengelola' => $request->string('pengelola')->toString() ?: null,
        ];

        return view('public.prasarana', [
            'filter'   => $filter,
            'tambahan' => $tambahan,
            'kabKota'  => $kabKota,
            'cabors'   => $cabors,
            'pilihan'  => $pilihan,
            'hasil'    => $this->daftarPrasarana($filter, $tambahan),
        ]);
    }

    /**
     * Kueri prasarana untuk halaman publik: titik peta + kartu berpaginasi.
     *
     * @return array{ok: bool, titik: array, data: mixed, total: int, berkoordinat: int}
     */
    private function daftarPrasarana(array $filter, array $tambahan): array
    {
        $kosong = ['ok' => true, 'titik' => [], 'data' => null, 'total' => 0, 'berkoordinat' => 0];

        if ($filter['tahan']) {
            return $kosong;
        }

        try {
            $dasar = function () use ($filter, $tambahan) {
                $q = Prasarana::query();

                if ($filter['q']) {
                    $kata = $filter['q'];
                    $q->where(fn ($w) => $w->where('nama', 'like', '%' . $kata . '%')
                                           ->orWhere('alamat', 'like', '%' . $kata . '%'));
                }
                if ($filter['jenis_id'])   $q->where('jenis_id', $filter['jenis_id']);
                if ($filter['kabkota_id']) $q->where('lokasi_id', $filter['kabkota_id']);
                if ($filter['cabor_id'])   $q->whereHas('cabors', fn ($c) => $c->where('cabors.id', $filter['cabor_id']));

                // Nilai tak dikenal menyempitkan hasil menjadi kosong, tidak
                // pernah melebarkannya.
                foreach (['kategori', 'standar', 'pengelola'] as $kolom) {
                    if ($tambahan[$kolom]) $q->where($kolom, $tambahan[$kolom]);
                }

                return $q;
            };

            $total = $dasar()->count();

            // Titik peta: seluruh hasil penyaring yang koordinatnya masuk akal
            // untuk wilayah Indonesia, bukan hanya satu halaman paginasi.
            $titik = $dasar()
                ->with(['lokasi:id,name', 'cabors:id,nama'])
                ->whereNotNull('latitude')->whereNotNull('longitude')
                ->get(['id', 'nama', 'lokasi_id', 'pengelola', 'latitude', 'longitude'])
                ->map(fn ($p) => [
                    'id'        => $p->id,
                    'nama'      => $p->nama,
                    'lokasi'    => $p->lokasi->name ?? null,
                    'cabor'     => $p->cabors->pluck('nama')->values()->all(),
                    'pengelola' => $p->pengelola,
                    'lat'       => (float) $p->latitude,
                    'lng'       => (float) $p->longitude,
                ])
                ->filter(fn ($t) => $t['lat'] >= -12 && $t['lat'] <= 7 && $t['lng'] >= 94 && $t['lng'] <= 142)
                ->values()
                ->all();

            // Kartu venue: seluruh prasarana hasil penyaring, termasuk yang
            // belum berkoordinat. Yang sudah berfoto ditampilkan lebih dulu.
            $data = $dasar()
                ->with(['lokasi:id,name', 'cabors:id,nama', 'fotos:id,prasarana_id,foto'])
                ->withCount('fotos')
                ->orderByDesc('fotos_count')
                ->orderBy('nama')
                ->paginate(12, ['id', 'nama', 'lokasi_id', 'kategori', 'pengelola', 'latitude', 'longitude'])
                ->withQueryString();

            $data->getCollection()->transform(function ($p) {
                $foto  = $p->fotos->first();
                $cabor = $p->cabors->pluck('nama')->all();

                return [
                    'id'        => $p->id,
                    'nama'      => $p->nama,
                    'lokasi'    => $p->lokasi->name ?? null,
                    'kategori'  => $p->kategori,
                    'pengelola' => $p->pengelola,
                    'foto'      => $foto ? asset('storage/' . $foto->foto) : null,
                    'cabor'     => array_slice($cabor, 0, 3),
                    'sisaCabor' => max(0, count($cabor) - 3),
                ];
            });

            return [
                'ok'           => true,
                'titik'        => $titik,
                'data'         => $data,
                'total'        => $total,
                'berkoordinat' => count($titik),
            ];
        } catch (Throwable $e) {
            Log::warning('Daftar prasarana publik gagal dimuat', ['pesan' => $e->getMessage()]);
            return array_merge($kosong, ['ok' => false]);
        }
    }


    /**
     * /organisasi — daftar organisasi keolahragaan dan kepemudaan.
     *
     * Dirender di sisi server. Kolom kontak (`narahubung`, `telp`, `email`)
     * tidak pernah ikut terbaca, dan pengurus tidak dimuat di daftar.
     */
    public function organisasiIndex(Request $request)
    {
        $filter  = $this->filterDari($request);
        $kabKota = KabKota::orderBy('name')->get(['id', 'name']);
        $skala   = collect();

        try {
            $skala = Skala::orderBy('nama')->get(['id', 'nama']);
        } catch (Throwable $e) {
            Log::warning('Pilihan skala organisasi gagal dimuat', ['pesan' => $e->getMessage()]);
        }

        return view('public.organisasi', [
            'filter'  => $filter,
            'kabKota' => $kabKota,
            'skala'   => $skala,
            'skalaId' => $request->integer('skala') ?: null,
            'hasil'   => $this->daftarOrganisasi($filter, $request->integer('skala') ?: null),
        ]);
    }

    /**
     * @return array{ok: bool, data: mixed}
     */
    private function daftarOrganisasi(array $filter, ?int $skalaId): array
    {
        if ($filter['tahan']) {
            return ['ok' => true, 'data' => null];
        }

        try {
            $query = Organisasi::query()
                ->whereIn('status', ['Aktif', 'aktif'])
                ->with(['jenis:id,nama', 'kabKota:id,name', 'skala:id,nama']);

            if ($filter['q']) {
                $kata = $filter['q'];
                $query->where('nama', 'like', '%' . $kata . '%');
            }
            if ($filter['jenis_id'])   $query->where('jenis_id', $filter['jenis_id']);
            if ($filter['kabkota_id']) $query->where('kab_kota_id', $filter['kabkota_id']);
            if ($skalaId)              $query->where('skala_id', $skalaId);

            $data = $query->orderBy('nama')
                ->paginate(12, ['id', 'jenis_id', 'kab_kota_id', 'skala_id', 'nama', 'status', 'sk_pendirian', 'logo'])
                ->withQueryString();

            return ['ok' => true, 'data' => $data];
        } catch (Throwable $e) {
            Log::warning('Daftar organisasi publik gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'data' => null];
        }
    }

    /**
     * /agenda — kegiatan publik.
     *
     * Hanya event `approval_status = approved` yang muncul. Event yang sudah
     * disetujui lalu dibatalkan tetap terdaftar dengan label "Dibatalkan",
     * tetapi tidak pernah masuk blok agenda mendatang.
     */
    public function agendaIndex(Request $request)
    {
        $filter = $this->filterDari($request);
        $tahun  = $request->integer('tahun') ?: null;

        $daftarTahun = collect();
        try {
            $daftarTahun = Event::terpublikasi()
                ->whereNotNull('tahun')->distinct()->orderByDesc('tahun')->pluck('tahun');
        } catch (Throwable $e) {
            Log::warning('Daftar tahun agenda gagal dimuat', ['pesan' => $e->getMessage()]);
        }

        return view('public.agenda', [
            'filter'      => $filter,
            'tahun'       => $tahun,
            'daftarTahun' => $daftarTahun,
            'mendatang'   => $this->agendaTerdekat(6, $filter['jenis_id']),
            'hasil'       => $this->daftarAgenda($filter, $tahun),
        ]);
    }

    /**
     * @return array{ok: bool, data: mixed}
     */
    private function daftarAgenda(array $filter, ?int $tahun): array
    {
        if ($filter['tahan']) {
            return ['ok' => true, 'data' => null];
        }

        try {
            $query = Event::terpublikasi()
                ->with(['jenis:id,nama', 'skala:id,nama', 'cabors:id,nama']);

            if ($filter['q']) {
                $kata = $filter['q'];
                $query->where(fn ($w) => $w->where('nama', 'like', '%' . $kata . '%')
                                           ->orWhere('lokasi_kegiatan', 'like', '%' . $kata . '%'));
            }
            if ($filter['jenis_id']) $query->where('jenis_id', $filter['jenis_id']);
            if ($tahun)              $query->where('tahun', $tahun);
            if ($filter['cabor_id']) $query->whereHas('cabors', fn ($c) => $c->where('cabors.id', $filter['cabor_id']));

            $data = $query->orderByDesc('tanggal_mulai')
                ->paginate(12, ['id', 'jenis_id', 'skala_id', 'nama', 'tahun', 'jenis_event',
                                'penyelenggara', 'lokasi_kegiatan', 'tanggal_mulai',
                                'tanggal_selesai', 'status'])
                ->withQueryString();

            return ['ok' => true, 'data' => $data];
        } catch (Throwable $e) {
            Log::warning('Daftar agenda publik gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'data' => null];
        }
    }

    /**
     * /agenda/{event} — detail kegiatan publik.
     *
     * Kebijakan aksesnya sama persis dengan daftar agenda: hanya kegiatan
     * `approval_status = approved` yang dapat dibuka. Kegiatan `pending` atau
     * `rejected` menghasilkan 404 walau id-nya ditebak lewat URL langsung.
     */
    public function agendaShow(Request $request, int $id)
    {
        $event = Event::terpublikasi()
            ->with(['jenis:id,nama', 'skala:id,nama', 'cabors:id,nama'])
            ->find($id, ['id', 'jenis_id', 'skala_id', 'kab_kota_id', 'nama', 'tahun',
                         'jenis_event', 'penyelenggara', 'lokasi_kegiatan',
                         'tanggal_mulai', 'tanggal_selesai', 'status', 'disabilitas',
                         'kapasitas_peserta']);

        abort_if(!$event, 404);

        return view('public.agenda-show', [
            'event'      => $event,
            'wilayah'    => $event->kab_kota_id ? KabKota::find($event->kab_kota_id)?->name : null,
            'bentuk'     => $this->bentukKegiatan($event),
            'hasil'      => $this->pesertaKegiatan($event, trim((string) $request->query('q', ''))),
            'rekapMedali'=> $this->rekapMedali($event),
            'kataKunci'  => trim((string) $request->query('q', '')),
        ]);
    }

    /**
     * Bentuk penyajian peserta/hasil, dibaca dari penanda `jenis_event` yang
     * memang sudah ada pada tabel events.
     *
     * Nilai `single event` dan `multi event` hanya menyatakan struktur cabor,
     * bukan perlombaan atau pelatihan, sehingga keduanya jatuh ke tampilan
     * netral. Jenis kegiatan tidak pernah ditebak dari judul.
     */
    private function bentukKegiatan(Event $event): string
    {
        return match ($event->jenis_event) {
            'perlombaan' => 'kompetisi',
            'pelatihan'  => 'pelatihan',
            default      => 'netral',
        };
    }

    /**
     * Peserta dan hasil kegiatan.
     *
     * Kolom yang dibaca dibatasi pada yang ditampilkan. Nama peserta diambil
     * lewat proyeksi `id,nama` saja — objek Orang utuh tidak pernah dimuat.
     * Kontingen memakai `riwayat_event.kab_kota_id`, bukan domisili orang.
     *
     * @return array{ok: bool, data: mixed}
     */
    private function pesertaKegiatan(Event $event, string $kata): array
    {
        try {
            $query = $event->riwayat()
                ->with([
                    'orang:id,nama',
                    'cabor:id,nama',
                    'kab_kota:id,name',
                ]);

            if ($kata !== '') {
                $potong = Str::limit($kata, 100, '');
                $query->where(function ($q) use ($potong) {
                    $q->whereHas('orang', fn ($o) => $o->where('nama', 'like', '%' . $potong . '%'))
                      ->orWhere('kategori', 'like', '%' . $potong . '%')
                      ->orWhere('prestasi', 'like', '%' . $potong . '%');
                });
            }

            $data = $query
                // Peraih medali lebih dulu, lalu menurut nomor pertandingan.
                // CASE dipakai, bukan FIELD(), supaya urutannya sama pada MySQL
                // (operasional) maupun SQLite (pengujian).
                ->orderByRaw("CASE medali WHEN 'emas' THEN 1 WHEN 'perak' THEN 2 ".
                             "WHEN 'perunggu' THEN 3 ELSE 4 END")
                ->orderBy('kategori')
                ->orderBy('id')
                ->paginate(20, ['id', 'event_id', 'orang_id', 'cabor_id', 'kab_kota_id',
                                'kategori', 'prestasi', 'medali'])
                ->withQueryString();

            return ['ok' => true, 'data' => $data];
        } catch (Throwable $e) {
            Log::warning('Peserta kegiatan publik gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'data' => null];
        }
    }

    /**
     * Rekap medali kegiatan. Menghitung ulang dari baris riwayat yang sama
     * dengan yang ditampilkan; tidak menyentuh perhitungan operasional.
     *
     * @return array<string, int>
     */
    private function rekapMedali(Event $event): array
    {
        try {
            $hitung = $event->riwayat()
                ->whereIn('medali', ['emas', 'perak', 'perunggu'])
                ->selectRaw('medali, COUNT(*) as jumlah')
                ->groupBy('medali')
                ->pluck('jumlah', 'medali');

            return [
                'emas'     => (int) $hitung->get('emas', 0),
                'perak'    => (int) $hitung->get('perak', 0),
                'perunggu' => (int) $hitung->get('perunggu', 0),
            ];
        } catch (Throwable $e) {
            Log::warning('Rekap medali publik gagal dihitung', ['pesan' => $e->getMessage()]);
            return ['emas' => 0, 'perak' => 0, 'perunggu' => 0];
        }
    }

    /**
     * /cabang-olahraga — daftar cabang olahraga.
     *
     * Daftar mengikuti bidang yang dipilih lewat `?domain=`. Bidang yang tidak
     * memiliki pemetaan tipe cabor menahan hasil, bukan menampilkan semuanya.
     */
    public function caborIndex(Request $request)
    {
        $filter = $this->filterDari($request);

        return view('public.cabor', [
            'filter' => $filter,
            'hasil'  => $this->daftarCabor($filter),
        ]);
    }

    /**
     * @return array{ok: bool, data: mixed, tanpaTipe: bool}
     */
    private function daftarCabor(array $filter): array
    {
        if ($filter['tahan']) {
            return ['ok' => true, 'data' => null, 'tanpaTipe' => false];
        }

        // Bidang yang dipilih menentukan tipe cabor. Bidang tanpa pemetaan tipe
        // tidak boleh jatuh ke "tampilkan semua cabor".
        $tipe = $filter['domain']['cabor_tipe'] ?? null;
        if ($filter['domain'] && !$tipe) {
            return ['ok' => true, 'data' => null, 'tanpaTipe' => true];
        }

        try {
            $query = Cabor::query()
                ->withCount(['orangStatus as jumlah_insan' => fn ($q) => $q->where('is_active', true)])
                ->withCount('prasarana as jumlah_prasarana');

            if ($tipe) {
                $query->where('tipe', $tipe);
            }
            if ($filter['q']) {
                $query->where('nama', 'like', '%' . $filter['q'] . '%');
            }

            $data = $query->orderBy('nama')
                ->paginate(24, ['id', 'nama', 'tipe', 'nama_pengprov', 'logo'])
                ->withQueryString();

            return ['ok' => true, 'data' => $data, 'tanpaTipe' => false];
        } catch (Throwable $e) {
            Log::warning('Daftar cabor publik gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'data' => null, 'tanpaTipe' => false];
        }
    }

    // ── Pembantu ─────────────────────────────────────────────────

    private function filterDari(Request $request): array
    {
        return $this->domain->resolusiFilter(
            $request->only(['q', 'domain', 'peran', 'kabkota', 'cabor'])
        );
    }

    /**
     * Agenda terdekat. Cancelled events stay listed on the public event list
     * but never appear here, because this block is about what is still coming.
     *
     * @return array{ok: bool, item: \Illuminate\Support\Collection}
     */
    private function agendaTerdekat(int $batas = 3, ?int $jenisId = null): array
    {
        try {
            $query = Event::agendaMendatang()->with(['jenis:id,nama', 'skala:id,nama']);

            if ($jenisId) {
                $query->where('jenis_id', $jenisId);
            }

            return [
                'ok'   => true,
                'item' => $query->orderBy('tanggal_mulai')->take($batas)->get(),
            ];
        } catch (Throwable $e) {
            Log::warning('Agenda publik gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'item' => collect()];
        }
    }

    /**
     * @return array{ok: bool, item: \Illuminate\Support\Collection}
     */
    private function informasiTerbaru(int $batas = 3): array
    {
        try {
            return [
                'ok'   => true,
                'item' => Informasi::where('status', 'published')->latest()->take($batas)->get(),
            ];
        } catch (Throwable $e) {
            Log::warning('Informasi terbaru gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'item' => collect()];
        }
    }

    /**
     * Koordinat prasarana dalam lingkup satu bidang.
     *
     * @return array{ok: bool, titik: array, venue: array, total: int, berkoordinat: int}
     */
    private function titikPrasarana(int $jenisId): array
    {
        try {
            // Kolom yang diambil dibatasi pada yang dipakai marker dan popup.
            // Narahubung dan teleponnya tidak pernah ikut ke payload peta.
            $titik = Prasarana::with(['lokasi:id,name', 'cabors:id,nama'])
                ->where('jenis_id', $jenisId)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->get(['id', 'nama', 'lokasi_id', 'pengelola', 'latitude', 'longitude'])
                ->map(fn ($p) => [
                    'id'        => $p->id,
                    'nama'      => $p->nama,
                    'lokasi'    => $p->lokasi->name ?? null,
                    'cabor'     => $p->cabors->pluck('nama')->values()->all(),
                    'pengelola' => $p->pengelola,
                    'lat'       => (float) $p->latitude,
                    'lng'       => (float) $p->longitude,
                ])
                // Hanya koordinat yang masuk akal untuk wilayah Indonesia.
                ->filter(fn ($t) => $t['lat'] >= -12 && $t['lat'] <= 7 && $t['lng'] >= 94 && $t['lng'] <= 142)
                ->values()
                ->all();

            // Kartu venue pendamping peta: tetap terbaca walau ubin peta gagal
            // dimuat, dan venue tanpa koordinat pun tetap muncul di sini.
            // Kolom narahubung/telepon sengaja tidak diambil.
            $venue = Prasarana::with([
                    'lokasi:id,name',
                    'cabors:id,nama',
                    'fotos:id,prasarana_id,foto',
                ])
                ->where('jenis_id', $jenisId)
                ->withCount('fotos')
                // Venue yang sudah berfoto didahulukan supaya petak kartu tidak
                // seluruhnya berisi placeholder; sisanya menurut nama. Urutan ini
                // disebutkan pada keterangan di atas petak kartu.
                ->orderByDesc('fotos_count')
                ->orderBy('nama')
                ->take(self::JUMLAH_KARTU_VENUE)
                ->get(['id', 'nama', 'lokasi_id', 'kategori', 'pengelola', 'latitude', 'longitude'])
                ->map(function ($p) {
                    $foto = $p->fotos->first();
                    $cabor = $p->cabors->pluck('nama')->all();

                    return [
                        'id'          => $p->id,
                        'nama'        => $p->nama,
                        'lokasi'      => $p->lokasi->name ?? null,
                        'kategori'    => $p->kategori,
                        'pengelola'   => $p->pengelola,
                        'foto'        => $foto ? asset('storage/' . $foto->foto) : null,
                        'cabor'       => array_slice($cabor, 0, 3),
                        'sisaCabor'   => max(0, count($cabor) - 3),
                        'berkoordinat' => $p->latitude !== null && $p->longitude !== null,
                    ];
                })
                ->all();

            return [
                'ok'           => true,
                'titik'        => $titik,
                'venue'        => $venue,
                'total'        => Prasarana::where('jenis_id', $jenisId)->count(),
                'berkoordinat' => count($titik),
            ];
        } catch (Throwable $e) {
            Log::warning('Titik prasarana gagal dimuat', ['pesan' => $e->getMessage()]);
            return ['ok' => false, 'titik' => [], 'venue' => [], 'total' => 0, 'berkoordinat' => 0];
        }
    }
}
