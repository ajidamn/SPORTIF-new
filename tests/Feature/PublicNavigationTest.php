<?php

namespace Tests\Feature;

use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Peran;
use App\Services\PublicDomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tahap 1 — navigasi publik dan penanganan query parameter.
 *
 * Aturan yang diuji:
 *   - tujuh judul bidang selalu ada dan selalu menuju halaman pengantarnya;
 *   - parameter yang tidak dapat dipetakan MENAHAN hasil, tidak melebar ke
 *     seluruh data;
 *   - bidang tanpa data memakai kalimat "Data belum tersedia", yang berbeda
 *     dari "gagal dimuat";
 *   - tidak ada tautan mati (href="#") pada halaman baru.
 */
class PublicNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
    }

    private function buatAtlet(string $nama = 'Atlet Uji'): Orang
    {
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $peran = Peran::where('jenis_id', $jenis->id)->where('nama', 'Atlet')->firstOrFail();

        $orang = Orang::create([
            'nama'        => $nama,
            'nik'         => '3578010101900001',
            'gender'      => 'L',
            'domisili_id' => KabKota::first()->id,
            'is_active'   => true,
        ]);

        OrangStatus::create([
            'orang_id'  => $orang->id,
            'jenis_id'  => $jenis->id,
            'peran_id'  => $peran->id,
            'is_active' => true,
        ]);

        return $orang;
    }

    // ── Navigasi ─────────────────────────────────────────────────

    public function test_beranda_menampilkan_tujuh_judul_bidang_berurutan(): void
    {
        $respons = $this->get('/')->assertOk();

        $isi    = $respons->getContent();
        $urutan = [
            'Kepemudaan', 'Olahraga Prestasi', 'Olahraga Pendidikan',
            'Olahraga Masyarakat', 'Olahraga Disabilitas', 'Industri Olahraga', 'Kepramukaan',
        ];

        // Urutan diperiksa pada label chip navbar. Mencocokkan '>Judul<' pada
        // seluruh dokumen tidak sahih: chip yang punya submenu membawa ikon
        // chevron di dalam tombolnya, sehingga labelnya tidak diapit '<'.
        $this->assertSame($urutan, $this->labelChipNavbar($isi));

        // Ketujuh bidang juga harus muncul utuh di badan halaman.
        foreach ($urutan as $judul) {
            $this->assertStringContainsString($judul, $isi, "Judul bidang tidak ditemukan: {$judul}");
        }
    }

    /**
     * Label tujuh chip bidang pada navbar, sesuai urutan tampilnya.
     *
     * @return array<int, string>
     */
    private function labelChipNavbar(string $html): array
    {
        // Dicocokkan pada seluruh dokumen: kelas ini hanya dipakai chip bidang
        // pada navbar desktop. Membatasi dulu ke blok <ul class="menu-domain">
        // tidak sahih karena panel submenu adalah <ul> bersarang di dalamnya,
        // sehingga </ul> pertama memotong blok di tengah jalan.
        preg_match_all('/class="menu-domain__pemicu"[^>]*>(.*?)<\/(?:a|button)>/s', $html, $cocok);
        $this->assertNotEmpty($cocok[1], 'Chip bidang tidak ditemukan pada navbar.');

        return array_map(
            fn ($isi) => trim(preg_replace('/\s+/', ' ', strip_tags($isi))),
            $cocok[1]
        );
    }

    public function test_judul_beranda_persis_sesuai_arahan(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Satu Data Kepemudaan dan Keolahragaan Integratif', false);
    }

    public function test_setiap_halaman_bidang_dapat_diakses(): void
    {
        foreach (array_keys(config('domain_publik')) as $slug) {
            $this->get('/' . $slug)->assertOk();
        }
    }

    public function test_slug_di_luar_daftar_bidang_tidak_ditangani(): void
    {
        $this->get('/bidang-yang-tidak-ada')->assertNotFound();
    }

    public function test_beranda_dan_halaman_bidang_tidak_memuat_tautan_mati(): void
    {
        $this->get('/')->assertOk()->assertDontSee('href="#"', false);
        $this->get('/olahraga-prestasi')->assertOk()->assertDontSee('href="#"', false);
        $this->get('/kepramukaan')->assertOk()->assertDontSee('href="#"', false);
    }

    // ── Status ketersediaan ──────────────────────────────────────

    public function test_bidang_tanpa_data_memakai_kalimat_data_belum_tersedia(): void
    {
        $this->get('/kepramukaan')
            ->assertOk()
            ->assertSee('Data belum tersedia', false)
            ->assertDontSee('gagal dimuat', false);
    }

    public function test_bidang_berdata_menampilkan_kartu_akses_data(): void
    {
        $this->buatAtlet();

        $this->get('/olahraga-prestasi')
            ->assertOk()
            ->assertSee('Akses Data', false)
            ->assertSee('Atlet', false);
    }

    public function test_submenu_hanya_muncul_untuk_tujuan_yang_berisi(): void
    {
        $layanan = app(PublicDomainService::class);

        // Butir submenu muncul hanya bila tujuannya sendiri berisi. Diuji pada
        // butir 'Atlet', yang datanya dibuat di tengah pengujian ini. Butir
        // 'Cabang Olahraga' tidak dipakai sebagai acuan karena master cabor
        // memang sudah terisi sejak seeder, jadi butir itu wajar langsung ada.
        $sebelum = array_column($layanan->submenuAktif($layanan->cari('olahraga-prestasi')), 'label');
        $this->assertNotContains('Atlet', $sebelum, 'Submenu tidak boleh muncul saat datanya kosong.');

        $this->buatAtlet();

        $sesudah = array_column(
            app(PublicDomainService::class)->submenuAktif($layanan->cari('olahraga-prestasi')),
            'label'
        );
        $this->assertContains('Atlet', $sesudah);

        // Peran lain tetap tidak muncul karena tidak ada datanya.
        $this->assertNotContains('Pelatih', $sesudah);
        $this->assertNotContains('Wasit/Juri', $sesudah);
    }

    // ── Query parameter ──────────────────────────────────────────

    public function test_domain_tidak_dikenal_menahan_hasil(): void
    {
        $filter = app(PublicDomainService::class)->resolusiFilter(['domain' => 'entah-apa']);

        $this->assertTrue($filter['tahan']);
        $this->assertSame(PublicDomainService::GAGAL_DOMAIN_TIDAK_DIKENAL, $filter['gagal']);
        $this->assertNull($filter['jenis_id']);
    }

    public function test_domain_tanpa_baris_jenis_menahan_hasil(): void
    {
        $filter = app(PublicDomainService::class)->resolusiFilter(['domain' => 'industri-olahraga']);

        $this->assertTrue($filter['tahan']);
        $this->assertSame(PublicDomainService::GAGAL_DOMAIN_TANPA_JENIS, $filter['gagal']);
    }

    public function test_peran_tidak_tersedia_hanya_mengabaikan_peran_bukan_domain(): void
    {
        $filter = app(PublicDomainService::class)->resolusiFilter([
            'domain' => 'olahraga-prestasi',
            'peran'  => 'pembina',
        ]);

        $this->assertFalse($filter['tahan']);
        $this->assertNotNull($filter['jenis_id'], 'Penyaringan bidang harus tetap berlaku.');
        $this->assertNull($filter['peran_id']);
        $this->assertSame(PublicDomainService::GAGAL_PERAN_TIDAK_TERSEDIA, $filter['peringatan']);
    }

    public function test_peran_yang_sah_terpetakan(): void
    {
        $filter = app(PublicDomainService::class)->resolusiFilter([
            'domain' => 'olahraga-prestasi',
            'peran'  => 'wasit-juri',
        ]);

        $this->assertFalse($filter['tahan']);
        $this->assertSame('Wasit/Juri', $filter['peran_nama']);
        $this->assertNotNull($filter['peran_id']);
    }

    public function test_halaman_daftar_menahan_data_saat_domain_tidak_dapat_dipetakan(): void
    {
        $this->buatAtlet('Nama Tidak Boleh Bocor');

        $this->get('/data-orang?domain=industri-olahraga')
            ->assertOk()
            ->assertSee('Daftar sengaja tidak ditampilkan', false);
    }

    public function test_halaman_daftar_menerima_kata_kunci_dan_bidang(): void
    {
        $this->buatAtlet();

        $this->get('/data-orang?domain=olahraga-prestasi&peran=atlet&q=Atlet')
            ->assertOk()
            ->assertDontSee('Daftar sengaja tidak ditampilkan', false);

        $this->get('/organisasi?domain=kepramukaan')->assertOk();
        $this->get('/prasarana?domain=olahraga-prestasi')->assertOk();
    }

    // ── Hitungan orang ───────────────────────────────────────────

    public function test_jumlah_orang_per_peran_menghitung_orang_bukan_status(): void
    {
        $layanan = app(PublicDomainService::class);
        $jenis   = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $atlet   = Peran::where('jenis_id', $jenis->id)->where('nama', 'Atlet')->firstOrFail();
        $pelatih = Peran::where('jenis_id', $jenis->id)->where('nama', 'Pelatih')->firstOrFail();

        $orang = $this->buatAtlet('Ganda Peran');

        // Orang yang sama juga terdaftar sebagai pelatih.
        OrangStatus::create([
            'orang_id'  => $orang->id,
            'jenis_id'  => $jenis->id,
            'peran_id'  => $pelatih->id,
            'is_active' => true,
        ]);

        $this->assertSame(1, $layanan->jumlahOrang($jenis->id, $atlet->id));
        $this->assertSame(1, $layanan->jumlahOrang($jenis->id, $pelatih->id));
        $this->assertSame(1, $layanan->jumlahOrang($jenis->id), 'Orang dengan dua peran tetap satu orang.');
    }
}
