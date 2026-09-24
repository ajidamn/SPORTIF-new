<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Organisasi;
use App\Models\Peran;
use App\Models\Prasarana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Temuan UAT 23 September 2026: cakupan per role, kunci filter/modal,
 * dasbor, halaman Master, Prasarana, dan Organisasi.
 *
 * Seluruh tes memakai endpoint sungguhan dengan middleware aktif dan sesi MFA
 * sah pada basis data uji terisolasi (sqlite :memory:), dan diuji dua sisi:
 * yang terlarang ditolak tanpa mengubah data, yang sah tetap berhasil.
 */
class UatCakupanRoleSeptemberTest extends TestCase
{
    use RefreshDatabase;

    private KabKota $surabaya;
    private KabKota $malang;
    private Jenis $prestasi;
    private Jenis $masyarakat;
    private Jenis $kepemudaan;
    private Cabor $renang;
    private Cabor $atletik;
    private Cabor $caborMasyarakat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->surabaya   = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->malang     = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $this->prestasi   = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $this->masyarakat = Jenis::where('nama', 'Olahraga Masyarakat')->firstOrFail();
        $this->kepemudaan = Jenis::where('nama', 'Kepemudaan')->firstOrFail();
        $this->renang     = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->firstOrFail();
        $this->atletik    = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->skip(1)->firstOrFail();
        $this->caborMasyarakat = Cabor::where('tipe', 'olahraga_masyarakat')->orderBy('id')->firstOrFail();

        // Tenaga Medis Olahraga, Manajer Keolahragaan, dan Sport Scientist kini
        // disediakan PeranMasterSeeder.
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

    private function peran(Jenis $jenis, string $nama): Peran
    {
        return Peran::where('jenis_id', $jenis->id)->where('nama', 'like', $nama . '%')->firstOrFail();
    }

    /**
     * @param  array<int, array{0: Jenis, 1: string, 2: ?Cabor}>  $status  [jenis, nama peran, cabor]
     */
    private function orang(string $nama, KabKota $domisili, array $status = [], string $gender = 'L'): Orang
    {
        $orang = Orang::withoutGlobalScope('tenancy')->create([
            'nama' => $nama, 'domisili_id' => $domisili->id, 'is_active' => true, 'gender' => $gender,
        ]);

        foreach ($status as [$jenis, $peran, $cabor]) {
            OrangStatus::create([
                'orang_id'  => $orang->id,
                'jenis_id'  => $jenis->id,
                'peran_id'  => $this->peran($jenis, $peran)->id,
                'cabor_id'  => $cabor?->id,
                'is_active' => true,
            ]);
        }

        return $orang;
    }

    /** @return array<int, string> */
    private function daftarOrang(string $query = ''): array
    {
        $r = $this->getJson('/api/v1/orang?per_page=100' . $query);
        $r->assertOk();

        return collect($r->json('data'))->pluck('nama')->sort()->values()->all();
    }

    /** @return array<string, ?int> kunci kartu => nilai */
    private function kartuDasbor(string $query = ''): array
    {
        $r = $this->get('/admin' . $query);
        $r->assertOk();

        return collect($r->viewData('kartu'))->pluck('nilai', 'kunci')->all();
    }

    // ── 1. Login Dispora/Kadispora Kab/Kota ─────────────────────────────

    public function test_dispora_kabkota_tanpa_domain_tidak_lagi_ditahan_pengikat_cakupan()
    {
        $akun = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);

        $this->masuk($akun)->get('/admin')->assertOk()->assertViewIs('admin.dashboard');
        $this->masuk($akun)->getJson('/api/v1/orang')->assertOk();
        $this->masuk($akun)->getJson('/api/v1/cakupan-akun')
            ->assertOk()
            ->assertJsonPath('lengkap', true)
            ->assertJsonPath('semua_bidang', true)
            ->assertJsonPath('jenis_id', null)
            ->assertJsonPath('kab_kota_id', $this->surabaya->id);

        $kadis = $this->akun('Kepala Dinas Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($kadis)->get('/admin')->assertOk();
    }

    public function test_dispora_kabkota_tetap_wajib_mfa_email_dan_wilayah()
    {
        $akun = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);

        // Tanpa verifikasi MFA pada sesi: diarahkan ke tantangan MFA.
        $this->flushSession();
        $this->actingAs($akun, 'web')->get('/admin')->assertRedirect(route('admin.mfa.challenge'));

        // Email kosong: API pendataan ditolak dengan alasan email.
        $tanpaEmail = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id, 'email' => null]);
        $this->masuk($tanpaEmail)->getJson('/api/v1/orang')->assertStatus(403)->assertJsonPath('code', 'EMAIL_REQUIRED');

        // Wilayah tetap wajib: tanpa kab/kota akun ditahan dengan alasan wilayah.
        $tanpaWilayah = $this->akun('Admin Dispora Kab/Kota');
        $this->masuk($tanpaWilayah)->getJson('/api/v1/orang')
            ->assertStatus(403)
            ->assertJsonPath('code', 'ACCOUNT_DOMAIN_INCOMPLETE')
            ->assertJsonPath('kekurangan.0.field', 'kab_kota_id');
    }

    // ── 2. Lintas bidang hanya di wilayah sendiri ────────────────────────

    public function test_dispora_dan_kadispora_kabkota_melihat_semua_bidang_hanya_di_wilayahnya()
    {
        $this->orang('Atlet Surabaya', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->orang('Pemuda Surabaya', $this->surabaya, [[$this->kepemudaan, 'Anggota', null]]);
        $this->orang('Atlet Malang', $this->malang, [[$this->prestasi, 'Atlet', $this->renang]]);

        // Nilai domain/cabor sisa konfigurasi lama pada akun tidak mempersempit.
        $dispora = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id, 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->atletik->id,
        ]);
        $this->masuk($dispora);
        $this->assertSame(['Atlet Surabaya', 'Pemuda Surabaya'], $this->daftarOrang());

        $kadis = $this->akun('Kepala Dinas Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($kadis);
        $this->assertSame(['Atlet Surabaya', 'Pemuda Surabaya'], $this->daftarOrang());

        // Kepala Dinas tetap baca-saja walau melihat seluruh bidang.
        $this->masuk($kadis)->postJson('/api/v1/prasarana', ['nama' => 'X', 'lokasi_id' => $this->surabaya->id])
            ->assertStatus(403);
    }

    // ── 3. Admin Bidang dan KONI terkunci ────────────────────────────────

    public function test_admin_bidang_terkunci_bidang_dan_koni_terkunci_olahraga_prestasi()
    {
        $this->orang('Atlet Surabaya', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->orang('Atlet Malang', $this->malang, [[$this->prestasi, 'Atlet', $this->atletik]]);
        $this->orang('Pemuda Malang', $this->malang, [[$this->kepemudaan, 'Anggota', null]]);

        $bidang = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->kepemudaan->id, 'kab_kota_id' => $this->surabaya->id]);
        $this->masuk($bidang);
        // Seluruh wilayah dalam bidangnya; wilayah sisa pada akun diabaikan.
        $this->assertSame(['Pemuda Malang'], $this->daftarOrang());

        // KONI Provinsi: Olahraga Prestasi di seluruh wilayah, walau kolom
        // domain akunnya berisi domain lain.
        $koniProv = $this->akun('Admin Koni Provinsi', ['jenis_id' => $this->kepemudaan->id]);
        $this->masuk($koniProv);
        $this->assertSame(['Atlet Malang', 'Atlet Surabaya'], $this->daftarOrang());
        $this->masuk($koniProv)->getJson('/api/v1/cakupan-akun')
            ->assertJsonPath('jenis_id', $this->prestasi->id)
            ->assertJsonPath('mode.jenis', 'tetap');

        $koniKab = $this->akun('Admin Koni Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($koniKab);
        $this->assertSame(['Atlet Surabaya'], $this->daftarOrang());

        // Payload lintas domain ditolak untuk KONI.
        $orang = Orang::withoutGlobalScope('tenancy')->where('nama', 'Atlet Surabaya')->first();
        $this->masuk($koniKab)->postJson("/api/v1/orang/{$orang->id}/status", [
            'jenis_id' => $this->kepemudaan->id,
            'peran_id' => $this->peran($this->kepemudaan, 'Anggota')->id,
        ])->assertStatus(403);
        $this->assertSame(1, OrangStatus::where('orang_id', $orang->id)->count());
    }

    public function test_formulir_akun_menerapkan_semua_bidang_dan_domain_tetap()
    {
        $superadmin = $this->akun('SuperAdmin');

        // Dispora Kab/Kota: domain yang dikirim tidak disimpan (Semua Bidang).
        $this->masuk($superadmin)->postJson('/api/v1/users', [
            'name' => 'Dispora Uji', 'username' => 'dispora_uji', 'password' => 'Rahasia#2026',
            'role' => 'Admin Dispora Kab/Kota', 'kab_kota_id' => $this->surabaya->id,
            'jenis_id' => $this->kepemudaan->id, 'cabor_id' => $this->renang->id,
        ])->assertCreated()->assertJsonPath('jenis_id', null)->assertJsonPath('cabor_id', null);

        // KONI Provinsi: domain disimpan Olahraga Prestasi; domain lain ditolak.
        $this->masuk($superadmin)->postJson('/api/v1/users', [
            'name' => 'Koni Uji', 'username' => 'koni_uji', 'password' => 'Rahasia#2026',
            'role' => 'Admin Koni Provinsi',
        ])->assertCreated()->assertJsonPath('jenis_id', $this->prestasi->id);

        $this->masuk($superadmin)->postJson('/api/v1/users', [
            'name' => 'Koni Salah', 'username' => 'koni_salah', 'password' => 'Rahasia#2026',
            'role' => 'Admin Koni Provinsi', 'jenis_id' => $this->kepemudaan->id,
        ])->assertStatus(422)->assertJsonValidationErrors('jenis_id');
        $this->assertDatabaseMissing('users', ['username' => 'koni_salah']);

        // Admin Bidang tetap wajib memilih satu bidang.
        $this->masuk($superadmin)->postJson('/api/v1/users', [
            'name' => 'Bidang Uji', 'username' => 'bidang_uji', 'password' => 'Rahasia#2026',
            'role' => 'Admin Bidang Provinsi',
        ])->assertStatus(422)->assertJsonValidationErrors('jenis_id');

        $roles = collect($this->masuk($superadmin)->getJson('/api/v1/roles')->json('data'))->keyBy('name');
        $this->assertSame('semua', $roles['Admin Dispora Kab/Kota']['cakupan']['jenis']);
        $this->assertSame('wajib', $roles['Admin Dispora Kab/Kota']['cakupan']['kab_kota']);
        $this->assertSame('tetap', $roles['Admin Koni Provinsi']['cakupan']['jenis']);
        $this->assertSame($this->prestasi->id, $roles['Admin Koni Provinsi']['cakupan']['nilai_tetap']['jenis']);
    }

    // ── 4 & 5. Pengprov dan orang multi-status ───────────────────────────

    public function test_pengprov_payload_lintas_domain_atau_cabor_ditolak_dan_yang_sah_tersimpan_atomik()
    {
        $pengprov = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $atlet = $this->peran($this->prestasi, 'Atlet')->id;

        $this->masuk($pengprov)->getJson('/api/v1/cakupan-akun')
            ->assertJsonPath('jenis_id', $this->prestasi->id)
            ->assertJsonPath('cabor_id', $this->renang->id);

        $kirim = fn (array $status) => $this->masuk($pengprov)->postJson('/api/v1/orang', [
            'nama' => 'Calon', 'status_items' => $status,
        ]);

        // Tanpa status: ditolak dengan penjelasan, tidak ada orang yang dibuat.
        $kirim([])->assertStatus(422)->assertJsonValidationErrors('status_items');
        // Domain lain.
        $kirim([['jenis_id' => $this->masyarakat->id, 'peran_id' => $this->peran($this->masyarakat, 'Atlet')->id, 'cabor_id' => $this->renang->id]])
            ->assertStatus(403);
        // Cabor lain.
        $kirim([['jenis_id' => $this->prestasi->id, 'peran_id' => $atlet, 'cabor_id' => $this->atletik->id]])
            ->assertStatus(403);
        // Peran milik domain lain pada baris yang sama.
        $kirim([['jenis_id' => $this->prestasi->id, 'peran_id' => $this->peran($this->kepemudaan, 'Anggota')->id, 'cabor_id' => $this->renang->id]])
            ->assertStatus(422);
        $this->assertSame(0, Orang::withoutGlobalScope('tenancy')->where('nama', 'Calon')->count());

        // Sah: orang dan statusnya tersimpan bersama, dan langsung terlihat.
        $kirim([['jenis_id' => $this->prestasi->id, 'peran_id' => $atlet, 'cabor_id' => $this->renang->id]])
            ->assertCreated();
        $calon = Orang::withoutGlobalScope('tenancy')->where('nama', 'Calon')->firstOrFail();
        $this->assertSame(1, OrangStatus::where('orang_id', $calon->id)->count());
        $this->masuk($pengprov);
        $this->assertSame(['Calon'], $this->daftarOrang());
    }

    public function test_orang_multi_status_tidak_mencocokkan_domain_dan_cabor_dari_baris_berbeda()
    {
        // Domain Prestasi di baris atletik, cabor renang di baris Masyarakat —
        // tidak ada satu baris pun yang (Prestasi, renang).
        $this->orang('Silang', $this->surabaya, [
            [$this->prestasi, 'Atlet', $this->atletik],
            [$this->masyarakat, 'Atlet', $this->renang],
        ]);
        $this->orang('Cocok', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang]]);

        $pengprov = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $this->masuk($pengprov);
        $this->assertSame(['Cocok'], $this->daftarOrang());

        // Penyaring daftar memakai aturan baris yang sama.
        $superadmin = $this->akun('SuperAdmin');
        $this->masuk($superadmin);
        $this->assertSame(['Cocok'], $this->daftarOrang("&jenis_id={$this->prestasi->id}&cabor_id={$this->renang->id}"));
    }

    // ── 6. Orang tanpa status ────────────────────────────────────────────

    public function test_orang_tanpa_status_buatan_akun_lain_tidak_terbuka_bagi_akun_berdomain()
    {
        $dispora = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($dispora)->postJson('/api/v1/orang', ['nama' => 'Tanpa Status', 'domisili_id' => $this->surabaya->id])
            ->assertCreated();
        $orang = Orang::withoutGlobalScope('tenancy')->where('nama', 'Tanpa Status')->firstOrFail();

        // Pembuatnya (lintas bidang di wilayahnya) tetap melihatnya.
        $this->masuk($dispora);
        $this->assertSame(['Tanpa Status'], $this->daftarOrang());

        // Akun berdomain di wilayah yang sama tidak melihatnya lewat daftar,
        // detail, maupun penyuntingan.
        $koniKab = $this->akun('Admin Koni Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($koniKab);
        $this->assertSame([], $this->daftarOrang());
        $this->masuk($koniKab)->getJson("/api/v1/orang/{$orang->id}")->assertNotFound();
        $this->masuk($koniKab)->putJson("/api/v1/orang/{$orang->id}", ['nama' => 'Diubah'])->assertNotFound();
        $this->assertSame('Tanpa Status', $orang->fresh()->nama);

        $pengprov = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $this->masuk($pengprov)->getJson("/api/v1/orang/{$orang->id}")->assertNotFound();
    }

    // ── 7. Dasbor: orang unik, wilayah, cabor, kartu umum ────────────────

    public function test_dasbor_menghitung_orang_unik_dan_mengikuti_wilayah_serta_cabor()
    {
        // Satu orang dua peran pada cabor yang sama.
        $this->orang('Atlet Pelatih', $this->surabaya, [
            [$this->prestasi, 'Atlet', $this->renang],
            [$this->prestasi, 'Pelatih', $this->renang],
        ]);
        $this->orang('Atlet Atletik', $this->surabaya, [[$this->prestasi, 'Atlet', $this->atletik]]);
        $medis = $this->orang('Dokter', $this->surabaya, [[$this->prestasi, 'Tenaga Medis Olahraga', $this->atletik]]);
        $this->orang('Scientist', $this->surabaya, [[$this->prestasi, 'Sport Scientist', null]]);
        $this->orang('Atlet Malang', $this->malang, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->orang('Medis Malang', $this->malang, [[$this->prestasi, 'Tenaga Medis Olahraga', null]]);

        $koniKab = $this->akun('Admin Koni Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($koniKab);
        $k = $this->kartuDasbor();
        $this->assertSame(4, $k['total']);      // orang unik, bukan jumlah baris status
        $this->assertSame(2, $k['atlet']);
        $this->assertSame(1, $k['pelatih']);
        $this->assertSame(1, $k['medis']);      // wilayah tetap berlaku
        $this->assertSame(1, $k['sport_scientist']);
        $this->assertSame(0, $k['manajer']);

        // Akun bercabor: kartu umum medis & sport scientist tidak dibatasi
        // cabor, kartu lain dibatasi cabor.
        $pengcab = $this->akun('Admin Pengprov', [
            'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id, 'kab_kota_id' => $this->surabaya->id,
        ]);
        $this->masuk($pengcab);
        $k = $this->kartuDasbor();
        $this->assertSame(1, $k['total']);
        $this->assertSame(1, $k['atlet']);
        $this->assertSame(1, $k['medis']);
        $this->assertSame(1, $k['sport_scientist']);

        // Pengecualian agregat bukan izin membuka detail pribadi.
        $this->masuk($pengcab)->getJson("/api/v1/orang/{$medis->id}")->assertNotFound();
        $kartuMedis = collect($this->masuk($pengcab)->get('/admin')->viewData('kartu'))->firstWhere('kunci', 'medis');
        $this->assertNull($kartuMedis['link']);
    }

    public function test_dasbor_semua_bidang_dapat_memilih_bidang_tetapi_tetap_dalam_wilayah()
    {
        $this->orang('Atlet Surabaya', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->orang('Pemuda Surabaya', $this->surabaya, [[$this->kepemudaan, 'Anggota', null]]);
        $this->orang('Pemuda Malang', $this->malang, [[$this->kepemudaan, 'Anggota', null]]);

        $dispora = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($dispora);
        $this->assertSame(2, $this->kartuDasbor()['total']);
        $this->assertSame(1, $this->kartuDasbor("?bidang={$this->kepemudaan->id}")['total']);

        // Akun satu bidang tidak dapat berpindah bidang lewat query string.
        $bidang = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->kepemudaan->id]);
        $this->masuk($bidang);
        $this->assertSame(2, $this->kartuDasbor("?bidang={$this->prestasi->id}")['total']);
    }

    // ── 8. Top 10 Cabor ──────────────────────────────────────────────────

    public function test_top_cabor_mengikuti_wilayah_dan_tersembunyi_untuk_role_terlarang()
    {
        $this->orang('A1', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang], [$this->prestasi, 'Pelatih', $this->renang]]);
        $this->orang('A2', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->orang('A3', $this->malang, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->orang('A4', $this->malang, [[$this->prestasi, 'Atlet', $this->atletik]]);

        $prov = $this->akun('Admin Dispora Provinsi');
        $r = $this->masuk($prov)->get('/admin');
        $this->assertTrue($r->viewData('tampilTopCabor'));
        $this->assertSame([['nama' => $this->renang->nama, 'total' => 3], ['nama' => $this->atletik->nama, 'total' => 1]], $r->viewData('topCabor'));
        $r->assertSee('Top 10 Cabor — Jumlah Atlet');
        // Tautan "Lihat Semua" pada bagian ini dihapus.
        $r->assertDontSee('Lihat Semua');

        $kab = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->assertSame([['nama' => $this->renang->nama, 'total' => 2]], $this->masuk($kab)->get('/admin')->viewData('topCabor'));

        $koniProv = $this->akun('Admin Koni Provinsi');
        $this->assertCount(2, $this->masuk($koniProv)->get('/admin')->viewData('topCabor'));

        $pengprov = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $r = $this->masuk($pengprov)->get('/admin');
        $this->assertFalse($r->viewData('tampilTopCabor'));
        $r->assertDontSee('Top 10 Cabor — Jumlah Atlet');

        $bidangPemuda = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->kepemudaan->id]);
        $this->assertFalse($this->masuk($bidangPemuda)->get('/admin')->viewData('tampilTopCabor'));

        $bidangPrestasi = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->prestasi->id]);
        $this->assertTrue($this->masuk($bidangPrestasi)->get('/admin')->viewData('tampilTopCabor'));
    }

    // ── 9. Master ────────────────────────────────────────────────────────

    public function test_halaman_master_hanya_untuk_role_yang_ditetapkan_dan_referensi_tetap_terbuka()
    {
        $kab = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        foreach (['master/cabor', 'master/jenis', 'master/peran', 'master/kab-kota', 'master/skala', 'master/jenis-ekstrakurikuler'] as $halaman) {
            $this->masuk($kab)->get("/admin/{$halaman}")->assertForbidden();
        }
        // Dropdown referensi tetap berfungsi.
        $this->masuk($kab)->getJson('/api/v1/cabor?all')->assertOk();
        $this->masuk($kab)->getJson('/api/v1/peran?all')->assertOk();
        $this->masuk($kab)->getJson('/api/v1/jenis-ekstrakurikuler')->assertOk();
        // Tindakan tulis master ditolak dengan pesan yang jelas.
        $this->masuk($kab)->postJson('/api/v1/cabor', ['nama' => 'Cabor Palsu', 'tipe' => 'olahraga_prestasi'])
            ->assertForbidden()->assertJsonPath('code', 'ROLE_TIDAK_BERWENANG');
        $this->masuk($kab)->postJson('/api/v1/jenis-ekstrakurikuler', ['nama' => 'Palsu', 'kategori' => 'olahraga'])
            ->assertForbidden();
        $this->masuk($kab)->postJson('/api/v1/import/master-jenis-ekstrakurikuler', [])->assertForbidden();
        $this->assertDatabaseMissing('cabors', ['nama' => 'Cabor Palsu']);

        // Admin Bidang dan Kepala Dinas Provinsi dapat membuka, tetapi baca-saja.
        $bidang = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->prestasi->id]);
        $this->masuk($bidang)->get('/admin/master/cabor')->assertOk()->assertViewHas('isReadOnly', true);
        $this->masuk($bidang)->postJson('/api/v1/cabor', ['nama' => 'Cabor Palsu', 'tipe' => 'olahraga_prestasi'])->assertForbidden();

        $kadisProv = $this->akun('Kepala Dinas Provinsi');
        $this->masuk($kadisProv)->get('/admin/master/peran')->assertOk()->assertViewHas('isReadOnly', true);

        $prov = $this->akun('Admin Dispora Provinsi');
        $this->masuk($prov)->get('/admin/master/cabor')->assertOk()->assertViewHas('isReadOnly', false);
        $this->masuk($prov)->postJson('/api/v1/cabor', ['nama' => 'Cabor Sah', 'tipe' => 'olahraga_prestasi'])->assertCreated();

        // Hak masuk Master tidak membuka User & Role.
        $this->masuk($bidang)->get('/admin/users')->assertForbidden();
    }

    // ── 10. Prasarana ────────────────────────────────────────────────────

    public function test_crud_prasarana_mengikuti_daftar_role_dan_wilayah()
    {
        $pSurabaya = Prasarana::withoutGlobalScope('tenancy')->create(['nama' => 'GOR Surabaya', 'lokasi_id' => $this->surabaya->id, 'jenis_id' => $this->prestasi->id]);
        $pMalang = Prasarana::withoutGlobalScope('tenancy')->create(['nama' => 'GOR Malang', 'lokasi_id' => $this->malang->id, 'jenis_id' => $this->prestasi->id]);
        // Terkait cabor renang: prasarana ini TERLIHAT oleh Pengprov renang,
        // sehingga penolakan di bawah memang soal hak tulis, bukan cakupan.
        $pSurabaya->cabors()->attach($this->renang->id);

        // Role di luar daftar: ditolak pada seluruh jalur tulis, walau data
        // itu terlihat baginya.
        $pengprov = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $this->masuk($pengprov)->postJson('/api/v1/prasarana', ['nama' => 'Liar', 'jenis_id' => $this->prestasi->id])->assertForbidden();
        $this->masuk($pengprov)->postJson("/api/v1/prasarana/{$pSurabaya->id}/fasilitas", ['nama' => 'Toilet'])->assertForbidden();
        $this->masuk($pengprov)->deleteJson("/api/v1/prasarana/{$pSurabaya->id}")->assertForbidden();
        $this->masuk($pengprov)->postJson('/api/v1/import/prasarana', [])->assertForbidden();
        $this->assertDatabaseMissing('prasarana', ['nama' => 'Liar']);
        $this->assertNull($pSurabaya->fresh()->deleted_at);

        // Dispora Kab/Kota: hanya wilayahnya.
        $kab = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($kab)->postJson('/api/v1/prasarana', ['nama' => 'Luar Wilayah', 'lokasi_id' => $this->malang->id])->assertForbidden();
        $this->masuk($kab)->postJson('/api/v1/prasarana', ['nama' => 'Dalam Wilayah', 'lokasi_id' => $this->surabaya->id, 'jenis_id' => $this->kepemudaan->id])->assertCreated();
        $this->masuk($kab)->putJson("/api/v1/prasarana/{$pSurabaya->id}", ['nama' => 'Pindah', 'lokasi_id' => $this->malang->id])->assertForbidden();
        $this->assertSame($this->surabaya->id, (int) $pSurabaya->fresh()->lokasi_id);
        $this->masuk($kab)->putJson("/api/v1/prasarana/{$pMalang->id}", ['nama' => 'Ambil Alih', 'lokasi_id' => $this->surabaya->id])->assertNotFound();
        $this->masuk($kab)->postJson("/api/v1/prasarana/{$pSurabaya->id}/fasilitas", ['nama' => 'Toilet'])->assertCreated();

        // KONI Provinsi: hanya Olahraga Prestasi, seluruh wilayah.
        $koni = $this->akun('Admin Koni Provinsi');
        $this->masuk($koni)->postJson('/api/v1/prasarana', ['nama' => 'Buper', 'jenis_id' => $this->kepemudaan->id])->assertForbidden();
        $this->masuk($koni)->postJson('/api/v1/prasarana', ['nama' => 'Kolam', 'jenis_id' => $this->prestasi->id, 'lokasi_id' => $this->malang->id])->assertCreated();

        // Admin Kwarcab masuk daftar dan tetap terikat wilayah.
        $kwarcab = $this->akun('Admin Kwarcab', ['kab_kota_id' => $this->malang->id]);
        $this->masuk($kwarcab)->postJson('/api/v1/prasarana', ['nama' => 'Buper Malang', 'lokasi_id' => $this->malang->id])->assertCreated();
        $this->masuk($kwarcab)->postJson('/api/v1/prasarana', ['nama' => 'Buper Surabaya', 'lokasi_id' => $this->surabaya->id])->assertForbidden();
    }

    // ── 11. Organisasi, cabor, pengurus ──────────────────────────────────

    public function test_crud_organisasi_cabor_dan_pengurus_mengikuti_batas_akun()
    {
        $oMalang = Organisasi::withoutGlobalScope('tenancy')->create(['nama' => 'Klub Malang', 'jenis_id' => $this->prestasi->id, 'kab_kota_id' => $this->malang->id]);

        // Role organisasi (penugasan eksplisit, lihat PenugasanOrganisasiTest):
        // organisasi lama tanpa penugasan tidak dapat diubah, walau terlihat.
        $pengprov = $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $lamaRenang = Organisasi::withoutGlobalScope('tenancy')->create(['nama' => 'Klub Lama Renang', 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $this->masuk($pengprov)->putJson("/api/v1/organisasi/{$lamaRenang->id}", ['nama' => 'Diambil', 'jenis_id' => $this->prestasi->id])->assertForbidden();
        $this->assertSame('Klub Lama Renang', $lamaRenang->fresh()->nama);

        $kab = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($kab)->postJson('/api/v1/organisasi', ['nama' => 'Luar', 'jenis_id' => $this->prestasi->id, 'kab_kota_id' => $this->malang->id])->assertForbidden();

        // Cabor harus cocok dengan domain.
        $this->masuk($kab)->postJson('/api/v1/organisasi', ['nama' => 'Karang Taruna', 'jenis_id' => $this->kepemudaan->id, 'cabor_id' => $this->renang->id])
            ->assertStatus(422)->assertJsonValidationErrors('cabor_id');
        $this->masuk($kab)->postJson('/api/v1/organisasi', ['nama' => 'Klub Salah', 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborMasyarakat->id])
            ->assertStatus(422)->assertJsonValidationErrors('cabor_id');

        $r = $this->masuk($kab)->postJson('/api/v1/organisasi', ['nama' => 'Klub Renang', 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $r->assertCreated();
        $klub = Organisasi::withoutGlobalScope('tenancy')->findOrFail($r->json('id'));
        $this->assertSame($this->surabaya->id, (int) $klub->kab_kota_id);
        $this->assertSame($this->renang->id, (int) $klub->cabor_id);

        // Berganti domain tanpa melepas cabor: ditolak, bukan dibiarkan.
        $this->masuk($kab)->putJson("/api/v1/organisasi/{$klub->id}", ['nama' => 'Klub Renang', 'jenis_id' => $this->kepemudaan->id])
            ->assertStatus(422)->assertJsonValidationErrors('cabor_id');
        $this->assertSame($this->prestasi->id, (int) $klub->fresh()->jenis_id);
        $this->masuk($kab)->putJson("/api/v1/organisasi/{$klub->id}", ['nama' => 'Klub Renang', 'jenis_id' => $this->kepemudaan->id, 'cabor_id' => null])
            ->assertOk();
        $this->assertNull($klub->fresh()->cabor_id);

        // Organisasi wilayah lain tidak terjangkau: detail, ubah, hapus, pengurus.
        $this->masuk($kab)->getJson("/api/v1/organisasi/{$oMalang->id}")->assertNotFound();
        $this->masuk($kab)->deleteJson("/api/v1/organisasi/{$oMalang->id}")->assertNotFound();
        $this->masuk($kab)->postJson("/admin/organisasi/{$oMalang->id}/pengurus", ['sk_kepengurusan' => 'SK', 'tgl_awal' => '2026-01-01'])->assertNotFound();

        // Pengurus: pengelola sah berhasil; role organisasi dan role baca-saja ditolak.
        $this->masuk($kab)->postJson("/admin/organisasi/{$klub->id}/pengurus", ['sk_kepengurusan' => 'SK-1', 'tgl_awal' => '2026-01-01', 'ketua_nama' => 'Ketua Uji'])->assertOk();
        $kadis = $this->akun('Kepala Dinas Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($kadis)->postJson("/admin/organisasi/{$klub->id}/pengurus", ['sk_kepengurusan' => 'SK-2', 'tgl_awal' => '2026-01-01'])->assertForbidden();
        $this->assertDatabaseMissing('pengurus_organisasi', ['sk_kepengurusan' => 'SK-2']);

        // Pilihan organisasi pada status orang dibatasi cakupan akun.
        $orang = $this->orang('Atlet Surabaya', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->masuk($kab)->postJson("/api/v1/orang/{$orang->id}/status", [
            'jenis_id' => $this->prestasi->id, 'peran_id' => $this->peran($this->prestasi, 'Pelatih')->id,
            'organisasi_id' => $oMalang->id,
        ])->assertStatus(422)->assertJsonValidationErrors('organisasi_id');

        // Akun bercabor hanya melihat organisasi cabornya.
        Organisasi::withoutGlobalScope('tenancy')->create(['nama' => 'Klub Atletik', 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->atletik->id]);
        Organisasi::withoutGlobalScope('tenancy')->create(['nama' => 'Klub Renang Prov', 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $nama = collect($this->masuk($pengprov)->getJson('/api/v1/organisasi?per_page=100')->json('data'))->pluck('nama')->sort()->values()->all();
        $this->assertSame(['Klub Lama Renang', 'Klub Renang Prov'], $nama);
    }

    // ── 12. Perubahan role berlaku pada permintaan berikutnya ────────────

    public function test_perubahan_role_dan_cakupan_berlaku_pada_permintaan_berikutnya()
    {
        $this->orang('Atlet Surabaya', $this->surabaya, [[$this->prestasi, 'Atlet', $this->renang]]);
        $this->orang('Pemuda Surabaya', $this->surabaya, [[$this->kepemudaan, 'Anggota', null]]);
        $this->orang('Atlet Malang', $this->malang, [[$this->prestasi, 'Atlet', $this->renang]]);

        $target = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($target);
        $this->assertSame(['Atlet Surabaya', 'Pemuda Surabaya'], $this->daftarOrang());

        $superadmin = $this->akun('SuperAdmin');
        $this->masuk($superadmin)->putJson("/api/v1/users/{$target->id}", [
            'name' => $target->name, 'username' => $target->username,
            'role' => 'Admin Koni Kab/Kota', 'kab_kota_id' => $this->malang->id,
        ])->assertOk();

        // Sesi lama dibatalkan; setelah masuk ulang cakupan baru berlaku.
        $target = $target->fresh();
        $this->masuk($target);
        $this->assertSame(['Atlet Malang'], $this->daftarOrang());
        $this->masuk($target);
        $this->assertSame(1, $this->kartuDasbor()['total']);
    }
}
