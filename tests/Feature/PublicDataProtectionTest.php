<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Informasi;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\Organisasi;
use App\Models\PengurusOrganisasi;
use App\Models\Skala;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tahap 1 — perlindungan data pada permukaan publik.
 *
 * T-1  draft article must not be readable by guessing the slug
 * T-3  unapproved events must never reach a public surface; approved but
 *      cancelled events stay listed and are excluded only from the agenda
 * T-4  public organisation detail must not serialise full Orang records
 */
class PublicDataProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
    }

    private function jenisPrestasi(): Jenis
    {
        return Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
    }

    private function buatEvent(string $nama, string $approval, string $status, string $mulai, string $selesai): Event
    {
        return Event::create([
            'jenis_id'        => $this->jenisPrestasi()->id,
            'kab_kota_id'     => KabKota::first()->id,
            'nama'            => $nama,
            'tahun'           => (int) substr($mulai, 0, 4),
            'skala_id'        => Skala::where('nama', 'Provinsi')->first()->id,
            'jenis_event'     => 'perlombaan',
            'penyelenggara'   => 'Dispora Jawa Timur',
            'lokasi_kegiatan' => 'Surabaya',
            'tanggal_mulai'   => $mulai,
            'tanggal_selesai' => $selesai,
            'status'          => $status,
            'approval_status' => $approval,
        ]);
    }

    // ── T-1 ──────────────────────────────────────────────────────

    public function test_artikel_draft_tidak_dapat_diakses_publik(): void
    {
        Informasi::create([
            'judul'  => 'Draf Internal',
            'isi'    => 'Belum boleh terbit.',
            'slug'   => 'draf-internal',
            'status' => 'draft',
        ]);

        $this->get('/informasi/draf-internal')->assertNotFound();
    }

    public function test_artikel_published_tetap_dapat_diakses_publik(): void
    {
        Informasi::create([
            'judul'  => 'Siaran Resmi',
            'isi'    => 'Sudah terbit.',
            'slug'   => 'siaran-resmi',
            'status' => 'published',
        ]);

        $this->get('/informasi/siaran-resmi')
            ->assertOk()
            ->assertSee('Siaran Resmi', false);
    }

    // ── T-3 ──────────────────────────────────────────────────────

    public function test_event_belum_disetujui_tidak_muncul_di_api_publik(): void
    {
        $this->buatEvent('Kejuaraan Disetujui', 'approved', 'aktif', '2026-10-01', '2026-10-05');
        $this->buatEvent('Kejuaraan Menunggu', 'pending', 'aktif', '2026-10-01', '2026-10-05');
        $this->buatEvent('Kejuaraan Ditolak', 'rejected', 'aktif', '2026-10-01', '2026-10-05');

        $nama = collect($this->getJson('/api/v1/public/events')->assertOk()->json('data'))
            ->pluck('nama');

        $this->assertContains('Kejuaraan Disetujui', $nama->all());
        $this->assertNotContains('Kejuaraan Menunggu', $nama->all());
        $this->assertNotContains('Kejuaraan Ditolak', $nama->all());
    }

    public function test_filter_bulan_tidak_meloloskan_event_belum_disetujui(): void
    {
        // Regression guard: the month window uses an orWhere internally, so it
        // must stay grouped or it would escape the approval filter.
        $this->buatEvent('Menunggu Selesai Oktober', 'pending', 'aktif', '2026-09-20', '2026-10-03');

        $nama = collect($this->getJson('/api/v1/public/events?month=10&year=2026')->assertOk()->json('data'))
            ->pluck('nama');

        $this->assertNotContains('Menunggu Selesai Oktober', $nama->all());
    }

    public function test_event_disetujui_yang_dibatalkan_tetap_terdaftar(): void
    {
        $this->buatEvent('Kejuaraan Dibatalkan', 'approved', 'dibatalkan', '2026-11-01', '2026-11-03');

        $nama = collect($this->getJson('/api/v1/public/events')->assertOk()->json('data'))
            ->pluck('nama');

        $this->assertContains('Kejuaraan Dibatalkan', $nama->all());
    }

    public function test_scope_agenda_mendatang_mengecualikan_yang_dibatalkan_dan_belum_disetujui(): void
    {
        $mulai   = now()->addDays(7)->toDateString();
        $selesai = now()->addDays(9)->toDateString();

        $this->buatEvent('Agenda Sah', 'approved', 'aktif', $mulai, $selesai);
        $this->buatEvent('Agenda Dibatalkan', 'approved', 'dibatalkan', $mulai, $selesai);
        $this->buatEvent('Agenda Menunggu', 'pending', 'aktif', $mulai, $selesai);
        $this->buatEvent('Agenda Lampau', 'approved', 'aktif', '2020-01-01', '2020-01-02');

        $nama = Event::agendaMendatang()->pluck('nama')->all();

        $this->assertSame(['Agenda Sah'], $nama);
    }

    public function test_hitungan_kegiatan_terpublikasi_mengikuti_persetujuan_bukan_pembatalan(): void
    {
        $this->buatEvent('Sah A', 'approved', 'aktif', '2026-10-01', '2026-10-02');
        $this->buatEvent('Sah B Dibatalkan', 'approved', 'dibatalkan', '2026-10-01', '2026-10-02');
        $this->buatEvent('Belum Disetujui', 'pending', 'aktif', '2026-10-01', '2026-10-02');

        $this->assertSame(2, Event::terpublikasi()->count());
    }

    public function test_beranda_tidak_menampilkan_event_belum_disetujui(): void
    {
        $mulai   = now()->addDays(3)->toDateString();
        $selesai = now()->addDays(4)->toDateString();

        $this->buatEvent('Jangan Tampil Di Beranda', 'pending', 'aktif', $mulai, $selesai);
        $this->buatEvent('Boleh Tampil Di Beranda', 'approved', 'aktif', $mulai, $selesai);

        $this->get('/')
            ->assertOk()
            ->assertSee('Boleh Tampil Di Beranda', false)
            ->assertDontSee('Jangan Tampil Di Beranda', false);
    }

    // ── T-4 ──────────────────────────────────────────────────────

    public function test_detail_organisasi_publik_tidak_membocorkan_identitas_pengurus(): void
    {
        $ketua = Orang::create([
            'nama'        => 'Ketua Uji',
            'nik'         => '3578010101800001',
            'telp'        => '081200000001',
            'alamat'      => 'Jalan Rahasia 1',
            'tgl_lahir'   => '1980-01-01',
            'gender'      => 'L',
            'domisili_id' => KabKota::first()->id,
            'is_active'   => true,
        ]);

        $organisasi = Organisasi::create([
            'jenis_id'    => $this->jenisPrestasi()->id,
            'nama'        => 'Organisasi Uji',
            'status'      => 'Aktif',
            'kab_kota_id' => KabKota::first()->id,
        ]);

        PengurusOrganisasi::create([
            'organisasi_id' => $organisasi->id,
            'ketua_id'      => $ketua->id,
            'tgl_awal'      => '2026-01-01',
            'tgl_akhir'     => '2030-01-01',
        ]);

        $respons = $this->getJson("/api/v1/public/organisasi/{$organisasi->id}")->assertOk();

        // Payload pengurus dipersempit lagi: yang dikirim hanya namanya,
        // bukan objek Orang maupun pasangan id+nama.
        $pengurus = $respons->json('pengurus.0');

        $this->assertSame(['ketua', 'sekretaris', 'bendahara', 'periode'], array_keys($pengurus));
        $this->assertSame('Ketua Uji', $pengurus['ketua']);

        $mentah = $respons->getContent();
        $this->assertStringNotContainsString('3578010101800001', $mentah);
        $this->assertStringNotContainsString('081200000001', $mentah);
        $this->assertStringNotContainsString('Jalan Rahasia 1', $mentah);
    }

    // ── Detail venue publik (modal halaman bidang) ───────────────

    private function buatPrasarana(array $ganti = []): \App\Models\Prasarana
    {
        return \App\Models\Prasarana::create(array_merge([
            'jenis_id'        => $this->jenisPrestasi()->id,
            'lokasi_id'       => KabKota::first()->id,
            'nama'            => 'GOR Uji Publik',
            'kategori'        => 'GOR (Serbaguna)',
            'pengelola'       => 'Pemerintah Provinsi',
            'alamat'          => 'Jalan Uji 1, Surabaya',
            'kapasitas'       => 1500,
            'latitude'        => -7.2500000,
            'longitude'       => 112.7500000,
            'narahubung'      => 'Narahubung Rahasia',
            'telp_narahubung' => '081200000009',
        ], $ganti));
    }

    public function test_detail_venue_publik_tidak_membocorkan_narahubung(): void
    {
        $prasarana = $this->buatPrasarana();

        $respons = $this->getJson("/api/v1/public/prasarana/{$prasarana->id}")->assertOk();

        $this->assertArrayNotHasKey('narahubung', $respons->json());
        $this->assertArrayNotHasKey('telp_narahubung', $respons->json());

        $mentah = $respons->getContent();
        $this->assertStringNotContainsString('Narahubung Rahasia', $mentah);
        $this->assertStringNotContainsString('081200000009', $mentah);

        // Kolom publik yang dibutuhkan modal tetap terkirim.
        $this->assertSame('GOR Uji Publik', $respons->json('nama'));
        $this->assertSame('Jalan Uji 1, Surabaya', $respons->json('alamat'));
        $this->assertSame(-7.25, $respons->json('latitude'));
    }

    public function test_detail_venue_publik_menolak_koordinat_di_luar_indonesia(): void
    {
        // Koordinat kacau tidak boleh diteruskan, karena tombol peta akan
        // mengantar pengunjung ke titik yang keliru.
        $prasarana = $this->buatPrasarana(['latitude' => 51.5, 'longitude' => -0.12]);

        $respons = $this->getJson("/api/v1/public/prasarana/{$prasarana->id}")->assertOk();

        $this->assertNull($respons->json('latitude'));
        $this->assertNull($respons->json('longitude'));
    }

    public function test_detail_venue_publik_mengembalikan_404_untuk_id_tak_dikenal(): void
    {
        $this->getJson('/api/v1/public/prasarana/999999')->assertNotFound();
    }

    public function test_venue_tanpa_koordinat_tetap_tampil_di_halaman_bidang(): void
    {
        $berkoordinat = $this->buatPrasarana(['nama' => 'Aula Berkoordinat Uji']);
        $tanpaTitik   = $this->buatPrasarana([
            'nama'      => 'Aula Tanpa Koordinat Uji',
            'latitude'  => null,
            'longitude' => null,
        ]);

        $respons = $this->get('/olahraga-prestasi')->assertOk();

        $respons->assertSee('Aula Berkoordinat Uji', false);
        $respons->assertSee('Aula Tanpa Koordinat Uji', false);
        $respons->assertSee('data-venue="' . $tanpaTitik->id . '"', false);
    }

    public function test_halaman_bidang_tidak_memuat_narahubung_prasarana(): void
    {
        $this->buatPrasarana(['nama' => 'Aula Narahubung Uji']);

        $respons = $this->get('/olahraga-prestasi')->assertOk();

        $respons->assertSee('Aula Narahubung Uji', false);
        $respons->assertDontSee('Narahubung Rahasia', false);
        $respons->assertDontSee('081200000009', false);
    }
}
