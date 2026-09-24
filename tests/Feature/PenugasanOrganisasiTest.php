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
use App\Models\Skala;
use App\Models\User;
use App\Support\AccessScope;
use Database\Seeders\PeranMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Keputusan 23 September 2026 (putaran kedua): penugasan organisasi eksplisit
 * untuk role organisasi, Kwarda/Kwarcab terkunci Kepramukaan, Master dalam
 * cakupan bidang, seeder peran idempoten, dan halaman akun pribadi tetap
 * terjangkau bagi akun yang cakupannya belum lengkap.
 *
 * Basis data uji terisolasi (sqlite :memory:), fixture sintetis, middleware
 * aktif, dan sesi MFA sah. Setiap aturan diuji dua sisi.
 */
class PenugasanOrganisasiTest extends TestCase
{
    use RefreshDatabase;

    private KabKota $surabaya;
    private KabKota $malang;
    private Jenis $prestasi;
    private Jenis $kepramukaan;
    private Cabor $renang;
    private Cabor $atletik;
    private int $skalaDaerah;
    private int $skalaProvinsi;
    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->surabaya    = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->malang      = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $this->prestasi    = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $this->kepramukaan = Jenis::where('nama', 'Kepramukaan')->firstOrFail();
        $this->renang      = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->firstOrFail();
        $this->atletik     = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->skip(1)->firstOrFail();
        $this->skalaDaerah   = Skala::where('nama', 'Daerah')->value('id');
        $this->skalaProvinsi = Skala::where('nama', 'Provinsi')->value('id');
        $this->superadmin  = $this->akun('SuperAdmin');
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function akun(string $role, array $atribut = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active' => true, 'email' => 'uji' . uniqid() . '@contoh.test',
            'google2fa_secret' => 'SECRET1234567890', 'auth_session_version' => 1,
            'kab_kota_id' => null, 'jenis_id' => null, 'cabor_id' => null,
        ], $atribut));
        $user->assignRole($role);

        return $user->refresh();
    }

    private function masuk(User $user)
    {
        $user = $user->fresh();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->withSession([
            'mfa_verified' => true, 'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
            'password_hash_web' => $user->getAuthPassword(),
        ]);
    }

    private function org(string $nama, array $atribut = []): Organisasi
    {
        return Organisasi::withoutGlobalScope('tenancy')->create(array_merge([
            'nama' => $nama, 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id,
            'skala_id' => $this->skalaProvinsi,
        ], $atribut));
    }

    private function pengprov(): User
    {
        return $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
    }

    /** Menugaskan lewat User & Role, seperti yang dilakukan SuperAdmin. */
    private function tugaskan(User $akun, array $ids)
    {
        return $this->masuk($this->superadmin)->putJson("/api/v1/users/{$akun->id}", [
            'name' => $akun->name, 'username' => $akun->username, 'organisasi_ids' => $ids,
        ]);
    }

    private function ubahOrg(User $akun, Organisasi $o, string $nama)
    {
        return $this->masuk($akun)->putJson("/api/v1/organisasi/{$o->id}", [
            'nama' => $nama, 'jenis_id' => $o->jenis_id, 'cabor_id' => $o->cabor_id, 'skala_id' => $o->skala_id,
        ]);
    }

    // ── Kwarda dan Kwarcab ───────────────────────────────────────────────

    public function test_kwarda_dan_kwarcab_terkunci_kepramukaan_dan_wilayahnya()
    {
        $this->assertSame('Kepramukaan', Jenis::whereKey(AccessScope::JENIS_KEPRAMUKAAN)->value('nama'));
        $this->assertSame('Olahraga Prestasi', Jenis::whereKey(AccessScope::JENIS_OLAHRAGA_PRESTASI)->value('nama'));

        Prasarana::withoutGlobalScope('tenancy')->create(['nama' => 'Buper Surabaya', 'jenis_id' => $this->kepramukaan->id, 'lokasi_id' => $this->surabaya->id]);
        Prasarana::withoutGlobalScope('tenancy')->create(['nama' => 'Buper Malang', 'jenis_id' => $this->kepramukaan->id, 'lokasi_id' => $this->malang->id]);
        Prasarana::withoutGlobalScope('tenancy')->create(['nama' => 'Stadion Surabaya', 'jenis_id' => $this->prestasi->id, 'lokasi_id' => $this->surabaya->id]);

        // Kolom domain/cabor sisa konfigurasi lama tidak berpengaruh.
        $kwarda = $this->akun('Admin Kwarda', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $this->masuk($kwarda)->getJson('/api/v1/cakupan-akun')
            ->assertJsonPath('jenis_id', $this->kepramukaan->id)
            ->assertJsonPath('kab_kota_id', null)
            ->assertJsonPath('cabor_id', null);
        $nama = collect($this->masuk($kwarda)->getJson('/api/v1/prasarana?per_page=50')->json('data'))->pluck('nama')->sort()->values()->all();
        $this->assertSame(['Buper Malang', 'Buper Surabaya'], $nama);
        $this->masuk($kwarda)->postJson('/api/v1/prasarana', ['nama' => 'Salah Domain', 'jenis_id' => $this->prestasi->id])->assertForbidden();

        $kwarcab = $this->akun('Admin Kwarcab', ['kab_kota_id' => $this->malang->id]);
        $nama = collect($this->masuk($kwarcab)->getJson('/api/v1/prasarana?per_page=50')->json('data'))->pluck('nama')->all();
        $this->assertSame(['Buper Malang'], $nama);
        $this->masuk($kwarcab)->postJson('/api/v1/prasarana', ['nama' => 'Buper Baru', 'lokasi_id' => $this->malang->id])
            ->assertCreated()->assertJsonPath('jenis_id', $this->kepramukaan->id);

        // Kwarcab tanpa wilayah ditahan; formulir akun menolak domain lain.
        $this->masuk($this->akun('Admin Kwarcab'))->getJson('/api/v1/prasarana')->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DOMAIN_INCOMPLETE');
        $this->masuk($this->superadmin)->postJson('/api/v1/users', [
            'name' => 'Kwarcab Salah', 'username' => 'kwarcab_salah', 'password' => 'Rahasia#2026',
            'role' => 'Admin Kwarcab', 'kab_kota_id' => $this->malang->id, 'jenis_id' => $this->prestasi->id,
        ])->assertStatus(422)->assertJsonValidationErrors('jenis_id');
    }

    // ── Penugasan oleh SuperAdmin ────────────────────────────────────────

    public function test_superadmin_menugaskan_organisasi_dan_penugasan_di_luar_cakupan_ditolak()
    {
        $akun = $this->pengprov();
        $sah = $this->org('Pengprov Renang');
        $caborLain = $this->org('Pengprov Atletik', ['cabor_id' => $this->atletik->id]);
        $domainLain = $this->org('Kwartir', ['jenis_id' => $this->kepramukaan->id, 'cabor_id' => null]);
        $tingkatLain = $this->org('Klub Renang Daerah', ['skala_id' => $this->skalaDaerah]);

        foreach ([$caborLain, $domainLain, $tingkatLain] as $o) {
            $this->tugaskan($akun, [$sah->id, $o->id])->assertStatus(422)->assertJsonValidationErrors('organisasi_ids');
        }
        $this->assertSame(0, DB::table('organisasi_user')->count());

        $this->tugaskan($akun, [$sah->id])->assertOk()->assertJsonPath('organisasi_ditugaskan.0.id', $sah->id);
        $this->assertDatabaseHas('organisasi_user', ['user_id' => $akun->id, 'organisasi_id' => $sah->id, 'ditugaskan_oleh' => $this->superadmin->id]);

        // Wilayah: akun kab/kota hanya menerima organisasi di wilayahnya.
        $inorgaKab = $this->akun('Admin Inorga Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $diMalang = $this->org('Inorga Malang', ['cabor_id' => null, 'kab_kota_id' => $this->malang->id, 'skala_id' => $this->skalaDaerah]);
        $this->tugaskan($inorgaKab, [$diMalang->id])->assertStatus(422);

        // Role yang tidak memakai penugasan ditolak.
        $bidang = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->prestasi->id]);
        $this->tugaskan($bidang, [$sah->id])->assertStatus(422)->assertJsonValidationErrors('organisasi_ids');

        // Pencarian kandidat hanya menawarkan organisasi yang sah.
        $nama = collect($this->masuk($this->superadmin)->getJson('/api/v1/penugasan-organisasi/kandidat?' . http_build_query([
            'role' => 'Admin Pengprov', 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id,
        ]))->assertOk()->json('data'))->pluck('nama')->all();
        $this->assertSame(['Pengprov Renang'], $nama);

        // Hanya SuperAdmin yang dapat menugaskan.
        $this->masuk($akun)->putJson("/api/v1/users/{$akun->id}", ['name' => 'x', 'username' => $akun->username, 'organisasi_ids' => [$caborLain->id]])
            ->assertForbidden();
        $this->masuk($akun)->getJson('/api/v1/penugasan-organisasi/kandidat?role=Admin%20Pengprov')->assertForbidden();
    }

    public function test_akun_dengan_beberapa_organisasi_hanya_mengelola_yang_ditugaskan_dan_pencabutan_langsung_berlaku()
    {
        $akun = $this->pengprov();
        $a = $this->org('Pengprov A');
        $b = $this->org('Pengprov B');
        $c = $this->org('Pengprov C');
        $this->tugaskan($akun, [$a->id, $b->id])->assertOk();

        $this->ubahOrg($akun, $a, 'A Diubah')->assertOk();
        $this->ubahOrg($akun, $b, 'B Diubah')->assertOk();
        $this->ubahOrg($akun, $c, 'C Diambil')->assertForbidden()
            ->assertJsonPath('message', 'Organisasi ini belum ditugaskan kepada akun Anda. Hubungi SuperAdmin untuk penugasan organisasi.');
        $this->masuk($akun)->deleteJson("/api/v1/organisasi/{$c->id}")->assertForbidden();
        $this->assertSame('Pengprov C', $c->fresh()->nama);
        $this->assertNull($c->fresh()->deleted_at);

        // Daftar menandai baris yang boleh dikelola.
        $tanda = collect($this->masuk($akun)->getJson('/api/v1/organisasi?per_page=50')->json('data'))->pluck('boleh_kelola', 'id');
        $this->assertTrue($tanda[$a->id]);
        $this->assertFalse($tanda[$c->id]);

        // Pencabutan: permintaan berikutnya langsung ditolak.
        $this->tugaskan($akun, [$a->id])->assertOk();
        $this->ubahOrg($akun, $b, 'B Lagi')->assertForbidden();
        $this->assertSame('B Diubah', $b->fresh()->nama);
        $this->ubahOrg($akun, $a, 'A Lagi')->assertOk();

        // Perubahan cakupan akun mencabut hak atas organisasi di luar cakupan
        // barunya, dan penugasan yang tidak lagi sah dilepas serta dilaporkan.
        $this->masuk($this->superadmin)->putJson("/api/v1/users/{$akun->id}", [
            'name' => $akun->name, 'username' => $akun->username, 'cabor_id' => $this->atletik->id,
        ])->assertOk()->assertJsonPath('penugasan_dilepas', [$a->id]);
        $this->ubahOrg($akun, $a, 'A Terakhir')->assertNotFound();
    }

    public function test_payload_manipulatif_tidak_dapat_menugaskan_organisasi_sendiri()
    {
        $akun = $this->pengprov();
        $lama = $this->org('Organisasi Lama');
        $lain = $this->pengprov();

        // Kolom penugasan pada payload organisasi diabaikan.
        $r = $this->masuk($akun)->postJson('/api/v1/organisasi', [
            'nama' => 'Klub Baru', 'jenis_id' => $this->prestasi->id,
            'organisasi_ids' => [$lama->id], 'pengelola' => [$lain->id], 'user_id' => $lain->id,
        ])->assertCreated();
        $baru = $r->json('id');
        $this->assertSame([$baru], DB::table('organisasi_user')->where('user_id', $akun->id)->pluck('organisasi_id')->all());
        $this->assertSame(0, DB::table('organisasi_user')->where('user_id', $lain->id)->count());

        // Edit organisasi yang ditugaskan tidak dapat mengubah penugasan.
        $this->masuk($akun)->putJson("/api/v1/organisasi/{$baru}", [
            'nama' => 'Klub Baru', 'jenis_id' => $this->prestasi->id, 'organisasi_ids' => [$lama->id], 'pengelola' => [$lain->id],
        ])->assertOk();
        $this->assertSame([$baru], DB::table('organisasi_user')->where('user_id', $akun->id)->pluck('organisasi_id')->all());
        $this->ubahOrg($akun, $lama, 'Diambil')->assertForbidden();

        // Cabor di luar cakupan akun ditolak walau organisasinya baru.
        $this->masuk($akun)->postJson('/api/v1/organisasi', ['nama' => 'Klub Atletik', 'jenis_id' => $this->prestasi->id, 'cabor_id' => $this->atletik->id])
            ->assertForbidden();
        // Tingkat: akun provinsi tidak membuat organisasi berskala Daerah.
        $this->masuk($akun)->postJson('/api/v1/organisasi', ['nama' => 'Klub Daerah', 'jenis_id' => $this->prestasi->id, 'skala_id' => $this->skalaDaerah])
            ->assertStatus(422)->assertJsonValidationErrors('skala_id');
        $this->assertDatabaseMissing('organisasi', ['nama' => 'Klub Daerah']);
    }

    public function test_organisasi_baru_dan_penugasan_pembuat_tersimpan_atomik()
    {
        $akun = $this->pengprov();

        $this->masuk($akun)->postJson('/api/v1/organisasi', ['nama' => 'Klub Atomik', 'jenis_id' => $this->prestasi->id])->assertCreated();
        $o = Organisasi::withoutGlobalScope('tenancy')->where('nama', 'Klub Atomik')->firstOrFail();
        $this->assertSame($this->renang->id, (int) $o->cabor_id);
        $this->assertDatabaseHas('organisasi_user', ['user_id' => $akun->id, 'organisasi_id' => $o->id, 'ditugaskan_oleh' => $akun->id]);

        // Kegagalan sesudah baris organisasi tertulis membatalkan seluruhnya.
        Organisasi::created(function (Organisasi $org) {
            if ($org->nama === 'Klub Gagal') {
                throw new \RuntimeException('Gagal buatan');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->masuk($akun)->postJson('/api/v1/organisasi', ['nama' => 'Klub Gagal', 'jenis_id' => $this->prestasi->id]);
            $this->fail('Seharusnya gagal.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Gagal buatan', $e->getMessage());
        }
        $this->assertDatabaseMissing('organisasi', ['nama' => 'Klub Gagal']);
        $this->assertSame(1, DB::table('organisasi_user')->where('user_id', $akun->id)->count());
    }

    public function test_pengurus_dan_logo_mengikuti_hak_organisasi_induk()
    {
        Storage::fake('public');
        $akun = $this->pengprov();
        $milik = $this->org('Milik');
        $bukan = $this->org('Bukan Milik');
        $this->tugaskan($akun, [$milik->id])->assertOk();

        $pengurus = ['sk_kepengurusan' => 'SK-1', 'tgl_awal' => '2026-01-01', 'ketua_nama' => 'Ketua'];
        $this->masuk($akun)->postJson("/admin/organisasi/{$milik->id}/pengurus", $pengurus)->assertOk();
        $this->masuk($akun)->postJson("/admin/organisasi/{$bukan->id}/pengurus", array_merge($pengurus, ['sk_kepengurusan' => 'SK-2']))->assertForbidden();
        $this->assertDatabaseMissing('pengurus_organisasi', ['sk_kepengurusan' => 'SK-2']);

        $idPengurus = DB::table('pengurus_organisasi')->where('organisasi_id', $milik->id)->value('id');
        $this->tugaskan($akun, [])->assertOk();
        $this->masuk($akun)->deleteJson("/admin/organisasi/{$milik->id}/pengurus/{$idPengurus}")->assertForbidden();
        $this->assertDatabaseHas('pengurus_organisasi', ['id' => $idPengurus]);

        // Logo organisasi yang tidak ditugaskan tidak dapat diganti.
        $this->masuk($akun)->post("/api/v1/organisasi/{$bukan->id}", [
            '_method' => 'PUT', 'nama' => 'Bukan Milik', 'jenis_id' => $this->prestasi->id,
            'logo' => UploadedFile::fake()->image('logo.png'),
        ], ['Accept' => 'application/json'])->assertForbidden();
        $this->assertSame([], Storage::disk('public')->allFiles('organisasi'));
        $this->assertNull($bukan->fresh()->logo);

        // Halaman pengurus baca-saja bagi akun tanpa penugasan.
        $this->masuk($akun)->get("/admin/organisasi/{$bukan->id}/pengurus")->assertOk()->assertViewHas('isReadOnly', true);
    }

    public function test_role_baca_saja_tetap_ditolak_walau_memiliki_penugasan()
    {
        $ketua = $this->akun('Ketua Pengprov Cabor', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->renang->id]);
        $o = $this->org('Pengprov Renang');
        // Penugasan dipaksa langsung di basis data: formulir tidak menawarkannya.
        DB::table('organisasi_user')->insert(['user_id' => $ketua->id, 'organisasi_id' => $o->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->ubahOrg($ketua, $o, 'Diubah Ketua')->assertForbidden();
        $this->masuk($ketua)->postJson('/api/v1/organisasi', ['nama' => 'Baru', 'jenis_id' => $this->prestasi->id])->assertForbidden();
        $this->masuk($ketua)->postJson("/admin/organisasi/{$o->id}/pengurus", ['sk_kepengurusan' => 'SK', 'tgl_awal' => '2026-01-01'])->assertForbidden();
        $this->assertSame('Pengprov Renang', $o->fresh()->nama);

        // Formulir User & Role pun menolak penugasan untuk role ini.
        $this->tugaskan($ketua, [$o->id])->assertStatus(422);
    }

    // ── Master dalam cakupan bidang ──────────────────────────────────────

    public function test_referensi_master_mengikuti_bidang_akun_dan_publik_tidak_terpengaruh()
    {
        $bidang = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->kepramukaan->id]);

        $jenis = collect($this->masuk($bidang)->getJson('/api/v1/jenis?all')->json())->pluck('id')->all();
        $this->assertSame([$this->kepramukaan->id], $jenis);
        $peranJenis = collect($this->masuk($bidang)->getJson('/api/v1/peran?all')->json())->pluck('jenis_id')->unique()->values()->all();
        $this->assertSame([$this->kepramukaan->id], $peranJenis);
        $this->assertSame([], $this->masuk($bidang)->getJson('/api/v1/cabor?all')->json());
        $this->masuk($bidang)->get('/admin/master/peran')->assertOk()->assertViewHas('isReadOnly', true);
        $this->masuk($bidang)->postJson('/api/v1/peran', ['jenis_id' => $this->kepramukaan->id, 'nama' => 'Baru'])->assertForbidden();

        $koni = $this->akun('Admin Koni Provinsi');
        $tipe = collect($this->masuk($koni)->getJson('/api/v1/cabor?all')->json())->pluck('tipe')->unique()->values()->all();
        $this->assertSame(['olahraga_prestasi'], $tipe);

        // Dispora Provinsi dan halaman publik tetap menerima seluruh master.
        $this->assertCount(4, $this->masuk($this->akun('Admin Dispora Provinsi'))->getJson('/api/v1/jenis?all')->json());
        $this->masuk($bidang);
        $this->assertCount(4, $this->getJson('/api/v1/public/jenis?all')->json());
    }

    // ── Seeder peran ─────────────────────────────────────────────────────

    public function test_seeder_peran_idempoten_dan_tidak_menggandakan()
    {
        $hitung = fn () => [Jenis::count(), Peran::count()];
        $awal = $hitung();

        $this->seed(PeranMasterSeeder::class);
        $this->seed(PeranMasterSeeder::class);
        $this->assertSame($awal, $hitung());

        foreach (['Tenaga Medis Olahraga', 'Manajer Keolahragaan', 'Sport Scientist%'] as $nama) {
            $this->assertSame(1, Peran::where('jenis_id', $this->prestasi->id)->where('nama', 'like', $nama)->count(), $nama);
            $this->assertSame(0, Peran::where('jenis_id', '!=', $this->prestasi->id)->where('nama', 'like', $nama)->count(), $nama);
        }

        // Basis data dengan ejaan tersimpan yang berbeda (terpotong) tidak
        // memperoleh duplikat Sport Scientist.
        Peran::where('nama', 'like', 'Sport Scientist%')->update(['nama' => 'Sport Scientist / Praktisi Ilmu Pengetahuan dan Teknologi Keolahragaa']);
        $this->seed(PeranMasterSeeder::class);
        $this->assertSame(1, Peran::where('nama', 'like', 'Sport Scientist%')->count());
    }

    // ── Halaman akun pribadi bagi akun belum lengkap ─────────────────────

    public function test_akun_belum_lengkap_tetap_dapat_membuka_pengaturan_dan_mengganti_password()
    {
        // Wajib wilayah tetapi kosong, dan wajib ganti password hasil reset.
        $akun = $this->akun('Admin Dispora Kab/Kota', ['must_change_password' => true]);

        $this->masuk($akun)->get('/admin')->assertRedirect(route('admin.pengaturan'));
        $this->masuk($akun)->get('/admin/pengaturan')->assertOk();
        $this->masuk($akun)->getJson('/api/v1/orang')->assertForbidden();

        // Rute ganti password tidak lagi tertahan pengikat cakupan.
        $r = $this->masuk($akun)->post('/admin/profile/password', []);
        $this->assertNotSame(403, $r->getStatusCode());
    }

    // ── Regresi: dasbor dan status orang tetap mengikuti cakupan ─────────

    public function test_regresi_dasbor_orang_unik_dan_detail_tetap_tertutup()
    {
        $medis = Peran::where('jenis_id', $this->prestasi->id)->where('nama', 'Tenaga Medis Olahraga')->value('id');
        $atlet = Peran::where('jenis_id', $this->prestasi->id)->where('nama', 'Atlet')->value('id');
        $o1 = Orang::withoutGlobalScope('tenancy')->create(['nama' => 'Atlet Renang', 'domisili_id' => $this->surabaya->id]);
        OrangStatus::create(['orang_id' => $o1->id, 'jenis_id' => $this->prestasi->id, 'peran_id' => $atlet, 'cabor_id' => $this->renang->id, 'is_active' => true]);
        $o2 = Orang::withoutGlobalScope('tenancy')->create(['nama' => 'Dokter Atletik', 'domisili_id' => $this->surabaya->id]);
        OrangStatus::create(['orang_id' => $o2->id, 'jenis_id' => $this->prestasi->id, 'peran_id' => $medis, 'cabor_id' => $this->atletik->id, 'is_active' => true]);

        $akun = $this->pengprov();
        $kartu = collect($this->masuk($akun)->get('/admin')->assertOk()->viewData('kartu'))->pluck('nilai', 'kunci');
        $this->assertSame(1, $kartu['total']);
        $this->assertSame(1, $kartu['medis']);
        $this->masuk($akun)->getJson("/api/v1/orang/{$o2->id}")->assertNotFound();
    }
}
