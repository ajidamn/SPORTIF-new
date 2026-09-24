<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\LogSistem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * CRUD User & Role, perlindungan SuperAdmin terakhir, serta tindakan dukungan
 * akun (reset MFA dan reset password) dari halaman User & Role.
 */
class UserRoleCrudDanResetKeamananTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI_SUPERADMIN = 'Sandi-SuperAdmin-2026!';

    private User $superadmin;
    private string $secretSuperadmin;
    private KabKota $surabaya;
    private Jenis $prestasi;
    private Cabor $renang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->surabaya = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->prestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $this->renang   = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->firstOrFail();

        $this->secretSuperadmin = app('pragmarx.google2fa')->generateSecretKey();

        $this->superadmin = $this->akun('SuperAdmin', [
            'password' => Hash::make(self::SANDI_SUPERADMIN),
        ]);
        $this->superadmin->forceFill(['google2fa_secret' => $this->secretSuperadmin])->save();
        $this->superadmin->refresh();
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function akun(string $role, array $atribut = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active'            => true,
            'google2fa_secret'     => 'SECRET1234567890',
            'auth_session_version' => 1,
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

    private function sebagaiSuperadmin()
    {
        return $this->masuk($this->superadmin);
    }

    private function otpSuperadmin(): string
    {
        return app('pragmarx.google2fa')->getCurrentOtp($this->secretSuperadmin);
    }

    /** @return array<string, string> */
    private function isianTindakan(User $sasaran, array $timpa = []): array
    {
        return array_merge([
            'current_password'    => self::SANDI_SUPERADMIN,
            'one_time_password'   => $this->otpSuperadmin(),
            'alasan'              => 'Permintaan operator, identitas terverifikasi.',
            'konfirmasi_username' => $sasaran->username,
        ], $timpa);
    }

    // ── CRUD User & Role ─────────────────────────────────────────────────

    public function test_akun_tersimpan_dan_dapat_dibuka_ulang_dengan_cakupan_yang_sama()
    {
        $buat = $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'        => 'Admin Pengprov Renang',
            'username'    => 'pengprov_renang',
            'email'       => 'pengprov_renang@contoh.test',
            'password'    => 'Sportif2026!',
            'role'        => 'Admin Pengprov',
            'jenis_id'    => $this->prestasi->id,
            'cabor_id'    => $this->renang->id,
            'kab_kota_id' => '',
        ]);

        $buat->assertCreated();
        $id = $buat->json('id');

        // Dibuka ulang: nilai yang tersimpan benar-benar yang dikirim.
        $detail = $this->sebagaiSuperadmin()->getJson("/api/v1/users/{$id}");
        $detail->assertOk()
            ->assertJsonPath('username', 'pengprov_renang')
            ->assertJsonPath('jenis_id', $this->prestasi->id)
            ->assertJsonPath('cabor_id', $this->renang->id)
            ->assertJsonPath('kab_kota_id', null)
            ->assertJsonPath('roles.0.name', 'Admin Pengprov');

        // Password tidak pernah ikut pada respons detail.
        $this->assertArrayNotHasKey('password', $detail->json());

        // Terlihat pada daftar dan dapat disaring menurut rolenya.
        $daftar = $this->sebagaiSuperadmin()->getJson('/api/v1/users?role=Admin Pengprov&per_page=100');
        $daftar->assertOk();
        $this->assertContains('pengprov_renang', collect($daftar->json('data'))->pluck('username')->all());
    }

    public function test_dimensi_cakupan_kosong_tidak_menggagalkan_penyimpanan()
    {
        // Formulir mengirim string kosong untuk dimensi yang tidak diisi.
        // Nilai itu harus menjadi NULL, bukan '' yang ditolak kolom integer.
        $r = $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'        => 'Admin Provinsi Tanpa Cakupan',
            'username'    => 'prov_tanpa_cakupan',
            'password'    => 'Sportif2026!',
            'role'        => 'Admin Dispora Provinsi',
            'jenis_id'    => '',
            'cabor_id'    => '',
            'kab_kota_id' => '',
            'email'       => '',
        ]);

        $r->assertCreated();

        $user = User::where('username', 'prov_tanpa_cakupan')->firstOrFail();
        $this->assertNull($user->jenis_id);
        $this->assertNull($user->cabor_id);
        $this->assertNull($user->kab_kota_id);
        // Email memang boleh kosong: akun tidak boleh bergantung pada email.
        $this->assertNull($user->email);
    }

    public function test_admin_bidang_provinsi_dapat_diberi_domain_dan_domainnya_wajib()
    {
        // Tanpa domain: ditolak dengan pesan pada field yang benar.
        $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'     => 'Admin Bidang Tanpa Domain',
            'username' => 'bidang_tanpa_domain',
            'password' => 'Sportif2026!',
            'role'     => 'Admin Bidang Provinsi',
            'jenis_id' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['jenis_id']);

        $this->assertDatabaseMissing('users', ['username' => 'bidang_tanpa_domain']);

        // Dengan domain: tersimpan dan terbaca kembali.
        $r = $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'     => 'Admin Bidang Prestasi',
            'username' => 'bidang_prestasi',
            'password' => 'Sportif2026!',
            'role'     => 'Admin Bidang Provinsi',
            'jenis_id' => $this->prestasi->id,
        ]);

        $r->assertCreated()->assertJsonPath('jenis_id', $this->prestasi->id);
    }

    /**
     * Keputusan UAT 23 September 2026: Admin Dispora Kab/Kota menaungi SEMUA
     * bidang di wilayahnya. Wilayah tetap wajib; domain tidak dipilih dan
     * tidak disimpan ("Semua Bidang" berasal dari role, bukan dari payload).
     */
    public function test_admin_dispora_kab_kota_wajib_wilayah_dan_menaungi_semua_bidang()
    {
        // Wilayah ada, domain kosong → sah; domain tidak disimpan.
        $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'        => 'Kab Tanpa Domain',
            'username'    => 'kab_tanpa_domain',
            'password'    => 'Sportif2026!',
            'role'        => 'Admin Dispora Kab/Kota',
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => '',
        ])->assertCreated()->assertJsonPath('jenis_id', null);

        // Domain ada, wilayah kosong → ditolak pada field wilayah.
        $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'        => 'Kab Tanpa Wilayah',
            'username'    => 'kab_tanpa_wilayah',
            'password'    => 'Sportif2026!',
            'role'        => 'Admin Dispora Kab/Kota',
            'kab_kota_id' => '',
            'jenis_id'    => $this->prestasi->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['kab_kota_id']);

        $this->assertDatabaseMissing('users', ['username' => 'kab_tanpa_wilayah']);

        // Domain yang dikirim tidak mempersempit dan tidak disimpan; cabor
        // juga tidak dipakai role ini.
        $r = $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'        => 'Kab Lengkap',
            'username'    => 'kab_lengkap',
            'password'    => 'Sportif2026!',
            'role'        => 'Admin Dispora Kab/Kota',
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'cabor_id'    => '',
        ]);

        $r->assertCreated()
          ->assertJsonPath('kab_kota_id', $this->surabaya->id)
          ->assertJsonPath('jenis_id', null)
          ->assertJsonPath('cabor_id', null);
    }

    public function test_akun_lama_yang_belum_lengkap_ditandai_disaring_dan_ditahan()
    {
        // Akun warisan: role wajib domain, tetapi domainnya kosong. Dibuat
        // langsung lewat model, meniru data lama yang sudah ada di basis data.
        $lama = $this->akun('Admin Bidang Provinsi', [
            'username'    => 'akun_lama_kab',
            'jenis_id'    => null,
            'email'       => 'lama@contoh.test',
        ]);

        $lengkap = $this->akun('Admin Bidang Provinsi', [
            'username'    => 'akun_kab_lengkap',
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'lengkap@contoh.test',
        ]);

        // Admin Dispora Kab/Kota lama tanpa domain TIDAK lagi dianggap belum
        // lengkap: role ini menaungi semua bidang di wilayahnya.
        $disporaLama = $this->akun('Admin Dispora Kab/Kota', [
            'username'    => 'dispora_lama',
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => null,
            'email'       => 'dispora_lama@contoh.test',
        ]);

        // Ditandai pada daftar, beserta alasannya.
        $daftar = $this->sebagaiSuperadmin()->getJson('/api/v1/users?per_page=100');
        $daftar->assertOk();

        $baris = collect($daftar->json('data'))->keyBy('username');
        $this->assertFalse($baris['akun_lama_kab']['cakupan_lengkap']);
        $this->assertStringContainsString('domain', strtolower($baris['akun_lama_kab']['cakupan_kekurangan'][0]));
        $this->assertTrue($baris['akun_kab_lengkap']['cakupan_lengkap']);

        // Dapat disaring agar SuperAdmin menemukan yang perlu dilengkapi.
        $saring = $this->sebagaiSuperadmin()->getJson('/api/v1/users?cakupan=belum_lengkap&per_page=100');
        $saring->assertOk();
        $username = collect($saring->json('data'))->pluck('username')->all();
        $this->assertContains('akun_lama_kab', $username);
        $this->assertNotContains('akun_kab_lengkap', $username);
        $this->assertNotContains('dispora_lama', $username);
        $this->assertTrue($baris['dispora_lama']['cakupan_lengkap']);
        // SuperAdmin tidak pernah ikut tertandai.
        $this->assertNotContains($this->superadmin->username, $username);

        // Ditahan dari data operasional sampai dilengkapi — tidak ada akses
        // lintas domain yang diberikan diam-diam.
        $this->masuk($lama)->getJson('/api/v1/orang')
            ->assertForbidden()
            ->assertJson(['code' => 'ACCOUNT_DOMAIN_INCOMPLETE']);

        // Tidak ada perubahan massal: akunnya tetap apa adanya.
        $lama->refresh();
        $this->assertNull($lama->jenis_id);
        $this->assertNull($disporaLama->refresh()->jenis_id);

        // Sesudah SuperAdmin melengkapinya, akun langsung dapat bekerja.
        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$lama->id}", [
            'name'        => $lama->name,
            'username'    => $lama->username,
            'email'       => $lama->email,
            'role'        => 'Admin Bidang Provinsi',
            'jenis_id'    => $this->prestasi->id,
        ])->assertOk();

        $this->masuk($lama->refresh())->getJson('/api/v1/orang')->assertOk();

        $this->assertTrue($lengkap->exists);
    }

    public function test_superadmin_tidak_dapat_mengubah_kewenangan_akunnya_sendiri()
    {
        // Masih ada SuperAdmin aktif lain, jadi yang berbicara adalah larangan
        // mengubah kewenangan sendiri, bukan perlindungan SuperAdmin terakhir.
        $this->akun('SuperAdmin');

        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$this->superadmin->id}", [
            'name'     => $this->superadmin->name,
            'username' => $this->superadmin->username,
            'email'    => $this->superadmin->email,
            'role'     => 'Admin Dispora Provinsi',
        ])->assertStatus(422)->assertJsonValidationErrors(['role']);

        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$this->superadmin->id}", [
            'name'      => $this->superadmin->name,
            'username'  => $this->superadmin->username,
            'email'     => $this->superadmin->email,
            'role'      => 'SuperAdmin',
            'is_active' => false,
        ])->assertStatus(422)->assertJsonValidationErrors(['is_active']);

        $this->superadmin->refresh();
        $this->assertTrue($this->superadmin->hasRole('SuperAdmin'));
        $this->assertTrue((bool) $this->superadmin->is_active);

        // Mengubah data non-kewenangan pada akun sendiri tetap boleh.
        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$this->superadmin->id}", [
            'name'     => 'Nama Baru Superadmin',
            'username' => $this->superadmin->username,
            'email'    => $this->superadmin->email,
            'role'     => 'SuperAdmin',
        ])->assertOk();

        $this->assertSame('Nama Baru Superadmin', $this->superadmin->refresh()->name);
    }

    public function test_role_lintas_domain_tidak_menyimpan_cakupan_yang_menyesatkan()
    {
        $r = $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'        => 'Admin Provinsi Dengan Sisa Cakupan',
            'username'    => 'prov_sisa',
            'password'    => 'Sportif2026!',
            'role'        => 'Admin Dispora Provinsi',
            'jenis_id'    => $this->prestasi->id,
            'cabor_id'    => $this->renang->id,
            'kab_kota_id' => $this->surabaya->id,
        ]);

        $r->assertCreated();

        $user = User::where('username', 'prov_sisa')->firstOrFail();
        $this->assertNull($user->jenis_id);
        $this->assertNull($user->cabor_id);
        $this->assertNull($user->kab_kota_id);
    }

    public function test_edit_tanpa_password_mempertahankan_password_lama()
    {
        $target = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'password'    => Hash::make('Sandi-Lama-2026!'),
            'email'       => 'edit@contoh.test',
        ]);

        $hashLama = $target->password;

        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$target->id}", [
            'name'        => 'Nama Diperbarui',
            'username'    => $target->username,
            'email'       => $target->email,
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            // password sengaja tidak dikirim
        ])->assertOk();

        $target->refresh();
        $this->assertSame('Nama Diperbarui', $target->name);
        $this->assertSame($hashLama, $target->password);
        $this->assertTrue(Hash::check('Sandi-Lama-2026!', $target->password));
    }

    public function test_akun_dapat_dinonaktifkan_dan_diaktifkan_kembali()
    {
        $target = $this->akun('Admin Dispora Provinsi');

        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$target->id}", [
            'name'      => $target->name,
            'username'  => $target->username,
            'email'     => $target->email,
            'is_active' => false,
        ])->assertOk();

        $this->assertFalse((bool) $target->refresh()->is_active);

        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$target->id}", [
            'name'      => $target->name,
            'username'  => $target->username,
            'email'     => $target->email,
            'is_active' => true,
        ])->assertOk();

        $this->assertTrue((bool) $target->refresh()->is_active);
    }

    public function test_username_yang_dipakai_akun_terhapus_ditolak_dengan_penjelasan()
    {
        $terhapus = $this->akun('Admin Dispora Provinsi', ['username' => 'bekas_akun']);
        $terhapus->delete();

        $r = $this->sebagaiSuperadmin()->postJson('/api/v1/users', [
            'name'     => 'Akun Baru',
            'username' => 'bekas_akun',
            'password' => 'Sportif2026!',
            'role'     => 'Admin Dispora Provinsi',
        ]);

        $r->assertStatus(422)->assertJsonValidationErrors(['username']);
        $this->assertStringContainsString('dihapus', $r->json('errors.username.0'));
    }

    // ── Perlindungan SuperAdmin terakhir ─────────────────────────────────

    public function test_superadmin_aktif_terakhir_tidak_dapat_dihapus_dinonaktifkan_atau_kehilangan_rolenya()
    {
        // Seeder sudah membuat satu akun SuperAdmin bawaan. Ia dinonaktifkan
        // lebih dulu supaya tes benar-benar sampai pada keadaan "tersisa satu".
        User::role('SuperAdmin')->where('id', '!=', $this->superadmin->id)
            ->update(['is_active' => false]);

        $lain = $this->akun('SuperAdmin');

        // Selama masih ada SuperAdmin aktif lain, perubahan diizinkan.
        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$lain->id}", [
            'name'     => $lain->name,
            'username' => $lain->username,
            'email'    => $lain->email,
            'role'     => 'Admin Dispora Provinsi',
        ])->assertOk();

        $this->assertTrue($lain->refresh()->hasRole('Admin Dispora Provinsi'));

        // Kini superadmin yang tersisa hanya satu.
        $sisa = $this->superadmin;

        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$sisa->id}", [
            'name'     => $sisa->name,
            'username' => $sisa->username,
            'email'    => $sisa->email,
            'role'     => 'Admin Dispora Provinsi',
        ])->assertStatus(422)->assertJsonValidationErrors(['role']);

        $this->sebagaiSuperadmin()->putJson("/api/v1/users/{$sisa->id}", [
            'name'      => $sisa->name,
            'username'  => $sisa->username,
            'email'     => $sisa->email,
            'role'      => 'SuperAdmin',
            'is_active' => false,
        ])->assertStatus(422)->assertJsonValidationErrors(['role']);

        $this->sebagaiSuperadmin()->deleteJson("/api/v1/users/{$sisa->id}")
            ->assertStatus(422);

        $sisa->refresh();
        $this->assertTrue($sisa->hasRole('SuperAdmin'));
        $this->assertTrue((bool) $sisa->is_active);
        $this->assertNull($sisa->deleted_at);
    }

    // ── Reset MFA ────────────────────────────────────────────────────────

    public function test_reset_mfa_hanya_dapat_dilakukan_superadmin()
    {
        $sasaran = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'email'       => 'sasaran@contoh.test',
        ]);

        $bukanSuperadmin = $this->akun('Admin Dispora Provinsi');

        $this->masuk($bukanSuperadmin)
            ->post("/admin/users/{$sasaran->id}/reset-mfa", $this->isianTindakan($sasaran))
            ->assertForbidden();

        $this->assertNotNull($sasaran->refresh()->google2fa_secret);
    }

    public function test_reset_mfa_menghapus_secret_dan_recovery_code_serta_membatalkan_sesi_lama()
    {
        $sasaran = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'email'       => 'mfa@contoh.test',
        ]);

        $versiLama = $sasaran->auth_session_version;
        $hashPasswordLama = $sasaran->password;
        $emailLama = $sasaran->email;

        DB::table('mfa_recovery_codes')->insert([
            'user_id'    => $sasaran->id,
            'code_hash'  => Hash::make('KODE-PEMULIHAN'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = $sasaran->createToken('uji')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $r = $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-mfa", $this->isianTindakan($sasaran));

        $r->assertOk();

        $sasaran->refresh();
        $this->assertNull($sasaran->google2fa_secret);
        $this->assertSame(0, DB::table('mfa_recovery_codes')->where('user_id', $sasaran->id)->count());
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Password dan email tetap.
        $this->assertSame($hashPasswordLama, $sasaran->password);
        $this->assertSame($emailLama, $sasaran->email);

        // Sesi lama tidak dapat dipakai lagi.
        $this->assertGreaterThan($versiLama, $sasaran->auth_session_version);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($sasaran, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $sasaran->id,
            'auth_session_version' => $versiLama,
            'password_hash_web'    => $sasaran->getAuthPassword(),
        ])->getJson('/api/v1/orang')->assertStatus(401);

        // Sesi baru pun tetap diminta memasang MFA lebih dulu.
        $this->masuk($sasaran)->getJson('/api/v1/orang')
            ->assertForbidden()
            ->assertJson(['code' => 'MFA_SETUP_REQUIRED']);

        // Audit mencatat pelaku dan sasaran, tanpa rahasia apa pun.
        $log = LogSistem::where('action', 'MFA_ADMIN_RESET')->latest('id')->firstOrFail();
        $this->assertStringContainsString($this->superadmin->username, $log->description);
        $this->assertStringContainsString($sasaran->username, $log->description);
        $this->assertStringNotContainsString('KODE-PEMULIHAN', $log->description);
        $this->assertStringNotContainsString($this->secretSuperadmin, $log->description);

        // Token lama yang sudah dihapus tidak dapat dipakai lagi.
        $this->assertNotEmpty($token);
    }

    public function test_reset_mfa_menolak_password_atau_otp_superadmin_yang_salah()
    {
        $sasaran = $this->akun('Admin Dispora Provinsi');

        $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-mfa", $this->isianTindakan($sasaran, [
                'current_password' => 'sandi-salah',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-mfa", $this->isianTindakan($sasaran, [
                'one_time_password' => '000000',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['one_time_password']);

        $this->assertNotNull($sasaran->refresh()->google2fa_secret);
    }

    public function test_reset_menolak_akun_sasaran_yang_sudah_berubah_atau_dihapus()
    {
        $sasaran = $this->akun('Admin Dispora Provinsi', ['username' => 'sasaran_berubah']);

        // Dialog dibuka saat username masih lama, lalu usernamenya berganti.
        $isian = $this->isianTindakan($sasaran);
        $sasaran->forceFill(['username' => 'sasaran_sudah_lain'])->save();

        $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-mfa", $isian)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['konfirmasi_username']);

        $this->assertNotNull($sasaran->refresh()->google2fa_secret);

        // Akun yang sudah dihapus tidak ditemukan sama sekali.
        $sasaran->delete();

        $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-mfa", $this->isianTindakan($sasaran))
            ->assertNotFound();
    }

    public function test_klik_ganda_reset_mfa_tidak_menghasilkan_tindakan_ganda()
    {
        $sasaran = $this->akun('Admin Dispora Provinsi');

        $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-mfa", $this->isianTindakan($sasaran))
            ->assertOk()
            ->assertJson(['diubah' => true]);

        $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-mfa", $this->isianTindakan($sasaran))
            ->assertOk()
            ->assertJson(['diubah' => false]);

        $this->assertSame(1, LogSistem::where('action', 'MFA_ADMIN_RESET')->count());
    }

    // ── Reset password ───────────────────────────────────────────────────

    public function test_reset_password_hanya_superadmin_dan_mempertahankan_mfa()
    {
        $sasaran = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'email'       => 'pw@contoh.test',
            'password'    => Hash::make('Sandi-Lama-2026!'),
        ]);

        $secretSebelum = $sasaran->google2fa_secret;
        $versiLama = $sasaran->auth_session_version;

        DB::table('mfa_recovery_codes')->insert([
            'user_id'    => $sasaran->id,
            'code_hash'  => Hash::make('KODE-PEMULIHAN'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Bukan SuperAdmin: ditolak, tidak ada yang berubah.
        $bukanSuperadmin = $this->akun('Admin Dispora Provinsi');
        $this->masuk($bukanSuperadmin)
            ->post("/admin/users/{$sasaran->id}/reset-password", $this->isianTindakan($sasaran))
            ->assertForbidden();

        $this->assertTrue(Hash::check('Sandi-Lama-2026!', $sasaran->refresh()->password));

        // SuperAdmin: berhasil.
        $r = $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-password", $this->isianTindakan($sasaran));

        $r->assertOk();

        $passwordSementara = $r->json('password_sementara');
        $this->assertNotEmpty($passwordSementara);
        $this->assertGreaterThanOrEqual(12, strlen($passwordSementara));

        $sasaran->refresh();

        // Password lama tidak berlaku lagi; password sementara berlaku.
        $this->assertFalse(Hash::check('Sandi-Lama-2026!', $sasaran->password));
        $this->assertTrue(Hash::check($passwordSementara, $sasaran->password));

        // MFA tetap aktif: reset password tidak mereset MFA.
        $this->assertSame($secretSebelum, $sasaran->google2fa_secret);
        $this->assertSame(1, DB::table('mfa_recovery_codes')->where('user_id', $sasaran->id)->count());

        // Sesi lama dibatalkan.
        $this->assertGreaterThan($versiLama, $sasaran->auth_session_version);

        // Password baru maupun lama tidak pernah masuk audit log.
        $log = LogSistem::where('action', 'PASSWORD_ADMIN_RESET')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString($passwordSementara, $log->description);
        $this->assertStringNotContainsString('Sandi-Lama-2026!', $log->description);
        $this->assertStringContainsString($this->superadmin->username, $log->description);
    }

    public function test_password_sementara_wajib_diganti_sebelum_membuka_pendataan()
    {
        $sasaran = $this->akun('Admin Dispora Provinsi');

        $reset = $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-password", $this->isianTindakan($sasaran));

        $reset->assertOk();
        $passwordSementara = $reset->json('password_sementara');

        $sasaran->refresh();
        $this->assertTrue((bool) $sasaran->must_change_password);

        // Fitur pendataan tertutup selama password sementara belum diganti.
        $this->masuk($sasaran)->getJson('/api/v1/orang')
            ->assertForbidden()
            ->assertJson(['code' => 'PASSWORD_CHANGE_REQUIRED']);

        // Halaman pengaturan tetap terbuka supaya password dapat diganti.
        $this->masuk($sasaran)->get('/admin')->assertRedirect(route('admin.pengaturan'));
        $this->masuk($sasaran)->get('/admin/pengaturan')->assertOk();

        // Sesudah diganti sendiri, kewajiban itu selesai.
        $this->masuk($sasaran)->post(route('admin.profile.password'), [
            'old_password'              => $passwordSementara,
            'new_password'              => 'Sandi-Baru-2026!',
            'new_password_confirmation' => 'Sandi-Baru-2026!',
        ])->assertRedirect(route('admin.login'));

        $sasaran->refresh();
        $this->assertFalse((bool) $sasaran->must_change_password);
        $this->assertTrue(Hash::check('Sandi-Baru-2026!', $sasaran->password));
        $this->assertNotNull($sasaran->password_changed_at);
    }

    public function test_password_sementara_tidak_pernah_muncul_pada_daftar_atau_detail_user()
    {
        $sasaran = $this->akun('Admin Dispora Provinsi');

        $r = $this->sebagaiSuperadmin()
            ->postJson("/admin/users/{$sasaran->id}/reset-password", $this->isianTindakan($sasaran));

        $passwordSementara = $r->json('password_sementara');

        $daftar = $this->sebagaiSuperadmin()->getJson('/api/v1/users?per_page=100');
        $daftar->assertOk();
        $daftar->assertDontSee($passwordSementara, false);

        $detail = $this->sebagaiSuperadmin()->getJson("/api/v1/users/{$sasaran->id}");
        $detail->assertOk();
        $detail->assertDontSee($passwordSementara, false);
        $this->assertArrayNotHasKey('password', $detail->json());
    }

    public function test_halaman_user_dan_role_hanya_terbuka_untuk_superadmin_dan_benar_benar_dirender()
    {
        // Sekaligus menjaga agar Blade halaman ini tetap dapat dikompilasi.
        $halaman = $this->sebagaiSuperadmin()->get('/admin/users');
        $halaman->assertOk()
            ->assertSee('Manajemen User & Roles')
            ->assertSee('resetMfaAkun', false)
            ->assertSee('resetPasswordAkun', false);

        $bukanSuperadmin = $this->akun('Admin Dispora Provinsi');
        $this->masuk($bukanSuperadmin)->get('/admin/users')->assertForbidden();
        $this->masuk($bukanSuperadmin)->get('/admin/log-sistem')->assertForbidden();
    }

    public function test_daftar_role_dibaca_dari_basis_data_beserta_kebutuhan_cakupannya()
    {
        $r = $this->sebagaiSuperadmin()->getJson('/api/v1/roles');
        $r->assertOk();

        $roles = collect($r->json('data'))->keyBy('name');

        // Seluruh role pada tabel `roles` ditawarkan, termasuk yang dulu tidak
        // pernah muncul pada formulir.
        $this->assertTrue($roles->has('Admin Bidang Provinsi'));
        $this->assertSame('wajib', $roles['Admin Bidang Provinsi']['cakupan']['jenis']);
        // Admin Bidang menaungi seluruh wilayah dan cabor dalam bidangnya.
        $this->assertSame('semua', $roles['Admin Bidang Provinsi']['cakupan']['kab_kota']);

        $this->assertSame('wajib', $roles['Admin Pengprov']['cakupan']['cabor']);
        $this->assertSame('wajib', $roles['Admin Dispora Kab/Kota']['cakupan']['kab_kota']);

        $this->assertTrue($roles['Admin Dispora Provinsi']['lintas_domain']);
        $this->assertSame('semua', $roles['Admin Dispora Provinsi']['cakupan']['cabor']);

        $this->assertTrue($roles['Kepala Dinas Provinsi']['hanya_baca']);

        // Keputusan UAT 23 September 2026: Admin Dispora Kab/Kota menaungi
        // semua bidang di wilayahnya; Admin Pengprov tetap wajib domain.
        $this->assertSame('semua', $roles['Admin Dispora Kab/Kota']['cakupan']['jenis']);
        $this->assertSame('wajib', $roles['Admin Pengprov']['cakupan']['jenis']);

        // Permission granular tidak ditegakkan backend, jadi tidak pernah
        // ditawarkan sebagai pengaturan.
        $this->assertArrayNotHasKey('permissions', $roles['SuperAdmin']);
        $this->assertArrayHasKey('permission_granular', $r->json('catatan'));

        // Kewenangan yang ditampilkan berasal dari middleware route yang aktif.
        $kewenanganSuperadmin = $roles['SuperAdmin']['kewenangan_khusus'];
        $this->assertNotEmpty($kewenanganSuperadmin);
        $this->assertContains('GET /api/v1/users', $kewenanganSuperadmin);
        $this->assertContains('POST /admin/users/{user}/reset-password', $kewenanganSuperadmin);

        // Role tanpa route khusus tidak diberi kewenangan karangan, dan role
        // yang disebut middleware route menampilkan route itu apa adanya.
        $this->assertSame([], $roles['Kepala Bidang Olahraga Prestasi']['kewenangan_khusus']);
        $this->assertContains('POST /api/v1/prasarana', $roles['Admin Kwarcab']['kewenangan_khusus']);
    }

    public function test_tindakan_reset_menolak_metode_get()
    {
        $sasaran = $this->akun('Admin Dispora Provinsi');

        $this->sebagaiSuperadmin()->get("/admin/users/{$sasaran->id}/reset-mfa")->assertStatus(405);
        $this->sebagaiSuperadmin()->get("/admin/users/{$sasaran->id}/reset-password")->assertStatus(405);
    }

}
