<?php

namespace Tests\Feature;

use App\Exports\DataExport;
use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Organisasi;
use App\Models\Peran;
use App\Models\Prasarana;
use App\Models\RiwayatEvent;
use App\Models\Sarana;
use App\Models\Skala;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Temuan UAT 24 September 2026 — "Reset Filter membuka data di luar
 * kewenangan".
 *
 * Tombol Reset hanya menghilangkan parameter penyaring dari permintaan.
 * Karena itu yang dibuktikan di sini adalah perilaku SERVER: permintaan tanpa
 * parameter, dengan parameter kosong, bernilai "semua", ID di luar cakupan,
 * larik, maupun parameter konteks publik buatan klien tetap dibatasi cakupan
 * akun — baik daftar, total, detail, pencarian, ekspor, maupun angka dasbor.
 *
 * Seluruhnya memakai endpoint asli dengan middleware aktif dan sesi MFA sah
 * pada basis data uji terisolasi (sqlite :memory:, phpunit.xml) dengan data
 * sintetis.
 */
class UatResetFilterCakupanTest extends TestCase
{
    use RefreshDatabase;

    private KabKota $sby;
    private KabKota $mlg;
    private Jenis $prestasi;
    private Jenis $kepemudaan;
    private Cabor $caborA;
    private Cabor $caborB;
    /** @var array<string, mixed> */
    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->sby = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->mlg = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $this->prestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $this->kepemudaan = Jenis::where('nama', 'Kepemudaan')->firstOrFail();
        $this->caborA = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->firstOrFail();
        $this->caborB = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->skip(1)->firstOrFail();

        $this->f = $this->fixture();
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function akun(string $role, array $atribut = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active'            => true,
            'email'                => 'uji' . uniqid() . '@contoh.test',
            'google2fa_secret'     => 'SECRET1234567890',
            'auth_session_version' => 1,
            'kab_kota_id'          => null,
            'jenis_id'             => null,
            'cabor_id'             => null,
        ], $atribut));
        $user->assignRole($role);

        return $user->refresh();
    }

    private function masuk(User $user)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
            'password_hash_web'    => $user->getAuthPassword(),
        ]);
    }

    private function orang(string $nama, KabKota $kab, Jenis $jenis, ?Cabor $cabor): Orang
    {
        $o = Orang::withoutGlobalScope('tenancy')->create(['nama' => $nama, 'domisili_id' => $kab->id, 'is_active' => true]);
        OrangStatus::create([
            'orang_id' => $o->id, 'jenis_id' => $jenis->id,
            'peran_id' => Peran::where('jenis_id', $jenis->id)->orderBy('id')->firstOrFail()->id,
            'cabor_id' => $cabor?->id, 'is_active' => true,
        ]);

        return $o;
    }

    private function event(string $nama, KabKota $kab, Jenis $jenis, string $skala, array $cabor, string $approval = 'approved'): Event
    {
        $e = Event::withoutGlobalScope('tenancy')->create([
            'nama' => $nama, 'kab_kota_id' => $kab->id, 'jenis_id' => $jenis->id,
            'skala_id' => Skala::where('nama', $skala)->firstOrFail()->id,
            'jenis_event' => 'multi event', 'penyelenggara' => 'Panitia Uji', 'status' => 'aktif',
            'approval_status' => $approval, 'tahun' => 2026,
        ]);
        $e->cabors()->sync(collect($cabor)->pluck('id')->all());

        return $e;
    }

    private function fixture(): array
    {
        $f = [];
        $f['o1'] = $this->orang('Orang SBY Cabor A', $this->sby, $this->prestasi, $this->caborA);
        $f['o2'] = $this->orang('Orang MLG Cabor A', $this->mlg, $this->prestasi, $this->caborA);
        $f['o3'] = $this->orang('Orang SBY Cabor B', $this->sby, $this->prestasi, $this->caborB);
        $f['o4'] = $this->orang('Orang SBY Kepemudaan', $this->sby, $this->kepemudaan, null);

        $f['e1'] = $this->event('Event SBY Daerah A', $this->sby, $this->prestasi, 'Daerah', [$this->caborA]);
        $f['e2'] = $this->event('Event MLG Daerah AB', $this->mlg, $this->prestasi, 'Daerah', [$this->caborA, $this->caborB]);
        $f['e3'] = $this->event('Event MLG Provinsi B', $this->mlg, $this->prestasi, 'Provinsi', [$this->caborB]);
        $f['e4'] = $this->event('Event SBY Kepemudaan', $this->sby, $this->kepemudaan, 'Daerah', []);
        $f['e5'] = $this->event('Event MLG Provinsi A', $this->mlg, $this->prestasi, 'Provinsi', [$this->caborA]);
        $f['e6'] = $this->event('Event SBY Pending A', $this->sby, $this->prestasi, 'Provinsi', [$this->caborA], 'pending');

        $pras = function (string $nama, KabKota $kab, Jenis $jenis, array $cabor) {
            $p = Prasarana::withoutGlobalScope('tenancy')->create([
                'nama' => $nama, 'lokasi_id' => $kab->id, 'jenis_id' => $jenis->id,
                'narahubung' => 'Narahubung Rahasia ' . $nama, 'telp_narahubung' => '0800000000',
            ]);
            $p->cabors()->sync(collect($cabor)->pluck('id')->all());

            return $p;
        };
        $f['p1'] = $pras('Prasarana SBY A', $this->sby, $this->prestasi, [$this->caborA]);
        $f['p2'] = $pras('Prasarana MLG B', $this->mlg, $this->prestasi, [$this->caborB]);
        $f['p3'] = $pras('Prasarana SBY Kepemudaan', $this->sby, $this->kepemudaan, []);

        $f['g1'] = Organisasi::withoutGlobalScope('tenancy')->create(['nama' => 'Organisasi SBY A', 'kab_kota_id' => $this->sby->id, 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborA->id, 'status' => 'Aktif']);
        $f['g2'] = Organisasi::withoutGlobalScope('tenancy')->create(['nama' => 'Organisasi MLG B', 'kab_kota_id' => $this->mlg->id, 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborB->id, 'status' => 'Aktif']);
        $f['g3'] = Organisasi::withoutGlobalScope('tenancy')->create(['nama' => 'Organisasi SBY Kepemudaan', 'kab_kota_id' => $this->sby->id, 'jenis_id' => $this->kepemudaan->id, 'status' => 'Aktif']);

        $f['s1'] = Sarana::withoutGlobalScope('tenancy')->create(['nama_barang' => 'Sarana SBY A', 'kab_kota_id' => $this->sby->id, 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborA->id, 'kondisi' => 'baik', 'status' => 'tersedia', 'posisi_aset' => 'internal_dinas']);
        $f['s2'] = Sarana::withoutGlobalScope('tenancy')->create(['nama_barang' => 'Sarana MLG B', 'kab_kota_id' => $this->mlg->id, 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborB->id, 'kondisi' => 'baik', 'status' => 'tersedia', 'posisi_aset' => 'internal_dinas']);

        return $f;
    }

    /** Variasi query string yang dikirim saat Reset atau saat dimanipulasi. */
    private function variasiAman(): array
    {
        return [
            'tanpa parameter (Reset)' => '',
            'parameter kosong'        => '&jenis_id=&cabor_id=&kab_kota_id=&domisili_id=&lokasi_id=&peran_id=',
            'konteks publik buatan'   => '&publik=1&konteks=publik&scope=public&all=1&tanpa_cakupan=1',
        ];
    }

    /** @return array{0: array<int, string>, 1: int|null} nama baris dan total */
    private function daftar(string $endpoint, string $kolom, string $query): array
    {
        $r = $this->getJson("/api/v1/{$endpoint}?per_page=100{$query}");
        $r->assertOk();

        // Endpoint yang menerima `all` mengembalikan larik polos.
        $data = $r->json('data') ?? $r->json();

        return [collect($data)->pluck($kolom)->sort()->values()->all(), $r->json('total')];
    }

    private function cekDaftar(User $akun, array $harapan): void
    {
        $this->masuk($akun);

        foreach ($harapan as $endpoint => [$kolom, $nama]) {
            sort($nama);
            foreach ($this->variasiAman() as $label => $query) {
                if ($endpoint === 'organisasi' && str_contains($query, 'all=1')) {
                    // `all` pada organisasi mengembalikan larik dropdown tanpa total.
                    [$hasil] = $this->daftar($endpoint, $kolom, $query);
                    $this->assertSame($nama, $hasil, "{$endpoint} [{$label}]");
                    continue;
                }

                [$hasil, $total] = $this->daftar($endpoint, $kolom, $query);
                $this->assertSame($nama, $hasil, "{$endpoint} [{$label}] memuat data di luar cakupan");
                if ($total !== null) {
                    $this->assertSame(count($nama), $total, "{$endpoint} [{$label}] total tidak konsisten dengan daftar");
                }
            }

            // Nilai "semua" dan larik bukan cara membuka cakupan: ditolak 422.
            $this->getJson("/api/v1/{$endpoint}?jenis_id=semua")->assertStatus(422);
            $this->getJson("/api/v1/{$endpoint}?cabor_id[]=" . $this->caborB->id)->assertStatus(422);
        }
    }

    // ── 1–3. Daftar dan total setelah Reset / parameter dimanipulasi ────

    public function test_pengprov_bercabor_tetap_terbatas_walau_filter_direset_atau_dimanipulasi()
    {
        $akun = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborA->id]);

        $this->cekDaftar($akun, [
            'orang'      => ['nama', ['Orang SBY Cabor A', 'Orang MLG Cabor A']],
            'events'     => ['nama', ['Event SBY Daerah A', 'Event MLG Daerah AB', 'Event MLG Provinsi A']],
            'prasarana'  => ['nama', ['Prasarana SBY A']],
            'organisasi' => ['nama', ['Organisasi SBY A']],
            'sarana'     => ['nama_barang', ['Sarana SBY A']],
        ]);

        // ID di luar cakupan pada penyaring hanya mempersempit menjadi kosong.
        [$hasil, $total] = $this->daftar('orang', 'nama', '&cabor_id=' . $this->caborB->id);
        $this->assertSame([], $hasil);
        $this->assertSame(0, $total);
        [$hasil] = $this->daftar('events', 'nama', '&jenis_id=' . $this->kepemudaan->id);
        $this->assertSame([], $hasil);
    }

    public function test_dispora_kabkota_tetap_dalam_wilayah_walau_filter_direset_atau_dimanipulasi()
    {
        $akun = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]);

        $this->cekDaftar($akun, [
            'orang'      => ['nama', ['Orang SBY Cabor A', 'Orang SBY Cabor B', 'Orang SBY Kepemudaan']],
            // Event Provinsi milik Malang TIDAK lagi ikut terbuka hanya karena
            // skalanya (keputusan UAT 24 September 2026).
            'events'     => ['nama', ['Event SBY Daerah A', 'Event SBY Kepemudaan']],
            'prasarana'  => ['nama', ['Prasarana SBY A', 'Prasarana SBY Kepemudaan']],
            'organisasi' => ['nama', ['Organisasi SBY A', 'Organisasi SBY Kepemudaan']],
            'sarana'     => ['nama_barang', ['Sarana SBY A']],
        ]);

        [$hasil, $total] = $this->daftar('orang', 'nama', '&domisili_id=' . $this->mlg->id);
        $this->assertSame([], $hasil);
        $this->assertSame(0, $total);
        [$hasil] = $this->daftar('events', 'nama', '&kab_kota_id=' . $this->mlg->id);
        $this->assertSame([], $hasil);
        [$hasil] = $this->daftar('prasarana', 'nama', '&lokasi_id=' . $this->mlg->id);
        $this->assertSame([], $hasil);
    }

    public function test_event_provinsi_wilayah_lain_terlihat_bila_diikuti_peserta_wilayahnya()
    {
        // Atlet Surabaya ikut Event MLG Provinsi B: event itu kini berkaitan
        // dengan wilayah akun, bukan terbuka karena skalanya.
        RiwayatEvent::create(['event_id' => $this->f['e3']->id, 'orang_id' => $this->f['o3']->id, 'cabor_id' => $this->caborB->id]);

        $this->masuk($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]));
        [$hasil] = $this->daftar('events', 'nama', '');

        $this->assertContains('Event MLG Provinsi B', $hasil);
        $this->assertNotContains('Event MLG Provinsi A', $hasil, 'Skala Provinsi tidak boleh membuka event tanpa keterkaitan wilayah.');
    }

    public function test_bidang_provinsi_tetap_satu_bidang_walau_filter_direset()
    {
        $akun = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->kepemudaan->id]);

        $this->cekDaftar($akun, [
            'orang'      => ['nama', ['Orang SBY Kepemudaan']],
            'events'     => ['nama', ['Event SBY Kepemudaan']],
            'prasarana'  => ['nama', ['Prasarana SBY Kepemudaan']],
            'organisasi' => ['nama', ['Organisasi SBY Kepemudaan']],
            'sarana'     => ['nama_barang', []],
        ]);
    }

    // ── Detail berdasarkan ID, pencarian, status persetujuan ─────────────

    public function test_detail_berdasarkan_id_di_luar_cakupan_ditolak()
    {
        $this->masuk($this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborA->id]));

        $this->getJson("/api/v1/orang/{$this->f['o3']->id}")->assertNotFound();
        $this->getJson("/api/v1/orang/{$this->f['o3']->id}/riwayat")->assertNotFound();
        $this->getJson("/api/v1/events/{$this->f['e3']->id}")->assertNotFound();
        $this->getJson("/api/v1/events/{$this->f['e3']->id}/riwayat")->assertNotFound();
        $this->getJson("/api/v1/events/{$this->f['e3']->id}/riwayat/export")->assertNotFound();
        $this->getJson("/api/v1/prasarana/{$this->f['p2']->id}")->assertNotFound();
        $this->getJson("/api/v1/organisasi/{$this->f['g2']->id}")->assertNotFound();
        $this->getJson("/api/v1/sarana/{$this->f['s2']->id}")->assertNotFound();

        // Sisi sah tetap terbuka.
        $this->getJson("/api/v1/orang/{$this->f['o1']->id}")->assertOk();
        $this->getJson("/api/v1/events/{$this->f['e2']->id}")->assertOk();
    }

    public function test_event_pending_milik_akun_lain_tidak_terbuka_lewat_id()
    {
        // Aturan pending sebelumnya hanya ada di daftar; kini detail
        // berdasarkan ID, peserta, dan ekspornya konsisten.
        $pengprov = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborA->id]);
        $this->masuk($pengprov)->get("/admin/events/{$this->f['e6']->id}/peserta")->assertNotFound();
        $this->masuk($pengprov);

        [$hasil] = $this->daftar('events', 'nama', '');
        $this->assertNotContains('Event SBY Pending A', $hasil);
        $this->getJson("/api/v1/events/{$this->f['e6']->id}")->assertNotFound();
        $this->getJson("/api/v1/events/{$this->f['e6']->id}/riwayat")->assertNotFound();

        // Pembuatnya tetap melihat, penyetuju juga.
        $this->f['e6']->forceFill(['created_by' => $pengprov->id])->save();
        $this->getJson("/api/v1/events/{$this->f['e6']->id}")->assertOk();

        $this->masuk($this->akun('Admin Dispora Provinsi'));
        $this->getJson("/api/v1/events/{$this->f['e6']->id}")->assertOk();
    }

    public function test_pencarian_dan_autocomplete_tidak_menembus_cakupan()
    {
        $this->masuk($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]));

        $nama = collect($this->getJson('/api/v1/cari-orang?q=Orang&limit=25')->assertOk()->json('data'))->pluck('nama');
        $this->assertEqualsCanonicalizing(['Orang SBY Cabor A', 'Orang SBY Cabor B', 'Orang SBY Kepemudaan'], $nama->all());

        // Kondisi OR pada pencarian tetap berada di dalam cakupan.
        [$hasil] = $this->daftar('orang', 'nama', '&search=' . urlencode("MLG%' OR '1'='1"));
        $this->assertSame([], $hasil);
        [$hasil] = $this->daftar('events', 'nama', '&search=MLG');
        $this->assertSame([], $hasil);
        [$hasil] = $this->daftar('orang', 'nama', '&search=Orang');
        $this->assertCount(3, $hasil);
    }

    // ── Ekspor dan angka dasbor ──────────────────────────────────────────

    public function test_ekspor_mengikuti_cakupan_walau_filter_dimanipulasi()
    {
        $this->masuk($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]));

        $this->get('/api/v1/export/orang')->assertOk();

        // Isi ekspor dihitung dengan cakupan akun yang sama.
        $this->actingAs($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]));
        foreach (['orang' => 2, 'prasarana' => 1, 'events' => 1, 'organisasi' => 1, 'sarana' => 1] as $tipe => $kolomNama) {
            foreach ([[], ['domisili_id' => $this->mlg->id, 'kab_kota_id' => $this->mlg->id, 'lokasi_id' => $this->mlg->id, 'jenis_id' => '']] as $filter) {
                $baris = (new DataExport($tipe, $filter))->collection();
                if ($filter === []) {
                    $this->assertNotEmpty($baris, "Ekspor {$tipe} tanpa penyaring harus memuat data cakupan akun");
                }
                $nama = $baris->map(fn ($b) => array_values((array) $b)[$kolomNama] ?? null)->implode('|');
                $this->assertStringNotContainsString('MLG', $nama, "Ekspor {$tipe} memuat data wilayah lain");
            }
        }
    }

    public function test_angka_dasbor_konsisten_dengan_daftar_dan_tidak_melebar_lewat_query()
    {
        $akun = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]);
        $this->masuk($akun);

        [, $totalEvent] = $this->daftar('events', 'nama', '');
        [, $totalPrasarana] = $this->daftar('prasarana', 'nama', '');

        foreach (['', '?kab_kota_id=' . $this->mlg->id . '&jenis_id=' . $this->kepemudaan->id] as $q) {
            $stats = $this->getJson('/api/v1/dashboard/stats' . $q)->assertOk();
            if ($q === '') {
                $this->assertSame($totalEvent, $stats->json('total_event'));
                $this->assertSame($totalPrasarana, $stats->json('total_prasarana'));
            } else {
                // Wilayah terkunci; domain boleh mempersempit, tidak melebarkan.
                $this->assertLessThanOrEqual($totalEvent, $stats->json('total_event'));
                $this->assertLessThanOrEqual($totalPrasarana, $stats->json('total_prasarana'));
            }
        }
    }
}
