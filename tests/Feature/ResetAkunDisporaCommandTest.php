<?php

namespace Tests\Feature;

use App\Console\Commands\ResetAkunDisporaKabKota;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Menguji perintah sportif:reset-akun-dispora pada database tes terisolasi
 * (sqlite :memory: dipaksa oleh phpunit.xml). Tidak ada tes di berkas ini yang
 * menyentuh database operasional.
 */
class ResetAkunDisporaCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PERINTAH = 'sportif:reset-akun-dispora';

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([ResetAkunDisporaKabKota::ROLE_SASARAN, 'SuperAdmin', 'Admin Kwarcab'] as $nama) {
            Role::findOrCreate($nama, 'web');
        }
    }

    private function wilayah(string $nama): int
    {
        return DB::table('kab_kota')->insertGetId([
            'name'       => $nama,
            'code'       => Str::upper(Str::random(6)),
            'type'       => Str::startsWith($nama, 'Kota') ? 'kota' : 'kabupaten',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Akun Dispora lengkap: punya MFA, email, recovery code, token, dan remember. */
    private function akunDispora(int $wilayahId, string $username = 'dispora_uji'): User
    {
        $user = User::factory()->create([
            'username'          => $username,
            'email'             => $username . '@contoh.test',
            'email_verified_at' => now(),
            'password'          => Hash::make('kata-sandi-lama'),
            'kab_kota_id'       => $wilayahId,
            'remember_token'    => Str::random(10),
        ]);
        $user->assignRole(ResetAkunDisporaKabKota::ROLE_SASARAN);
        $user->forceFill(['google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey()])->save();

        DB::table('mfa_recovery_codes')->insert([
            'user_id'    => $user->id,
            'code_hash'  => Hash::make('KODE-LAMA-1'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user->createToken('uji');

        return $user->refresh();
    }

    public function test_dry_run_tidak_mengubah_apa_pun(): void
    {
        $user = $this->akunDispora($this->wilayah('Kabupaten Uji'));
        $sebelum = DB::table('users')->where('id', $user->id)->first();

        $this->artisan(self::PERINTAH)->assertSuccessful();

        $sesudah = DB::table('users')->where('id', $user->id)->first();
        $this->assertEquals((array) $sebelum, (array) $sesudah, 'Dry-run tidak boleh mengubah baris users.');
        $this->assertSame(1, DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count());
    }

    public function test_dry_run_tidak_mencetak_email_atau_rahasia(): void
    {
        $user = $this->akunDispora($this->wilayah('Kabupaten Uji'));

        $this->artisan(self::PERINTAH)->assertSuccessful();
        $keluaran = \Illuminate\Support\Facades\Artisan::output();

        $this->assertStringNotContainsString($user->email, $keluaran);
        $this->assertStringNotContainsString($user->google2fa_secret, $keluaran);
        $this->assertStringNotContainsString($user->getRawOriginal('google2fa_secret'), $keluaran);
        $this->assertStringNotContainsString($user->password, $keluaran);
        $this->assertStringNotContainsString($user->remember_token, $keluaran);
    }

    public function test_eksekusi_mereset_akun_sasaran(): void
    {
        $user = $this->akunDispora($this->wilayah('Kabupaten Uji'));
        $versiLama = (int) DB::table('users')->where('id', $user->id)->value('auth_session_version');

        $this->artisan(self::PERINTAH . ' --execute')->assertSuccessful();

        $baris = DB::table('users')->where('id', $user->id)->first();
        $this->assertNull($baris->google2fa_secret);
        $this->assertNull($baris->email);
        $this->assertNull($baris->email_verified_at);
        $this->assertNull($baris->remember_token);
        $this->assertSame($versiLama + 1, (int) $baris->auth_session_version);
        $this->assertSame(0, DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count());
    }

    public function test_eksekusi_tidak_mengubah_password_username_role_status_dan_wilayah(): void
    {
        $wilayahId = $this->wilayah('Kabupaten Uji');
        $user = $this->akunDispora($wilayahId);
        $hashLama = DB::table('users')->where('id', $user->id)->value('password');

        $this->artisan(self::PERINTAH . ' --execute')->assertSuccessful();

        $baris = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame($hashLama, $baris->password, 'Password tidak boleh berubah.');
        $this->assertSame('dispora_uji', $baris->username);
        $this->assertEquals(1, $baris->is_active);
        $this->assertSame($wilayahId, (int) $baris->kab_kota_id);
        $this->assertTrue($user->fresh()->hasRole(ResetAkunDisporaKabKota::ROLE_SASARAN));
        $this->assertTrue(Hash::check('kata-sandi-lama', $baris->password));
    }

    public function test_superadmin_dengan_role_dispora_dikecualikan_dan_tidak_disentuh(): void
    {
        $wilayahId = $this->wilayah('Kabupaten Uji');
        $super = $this->akunDispora($wilayahId, 'super_uji');
        $super->assignRole('SuperAdmin');

        $lain = $this->akunDispora($this->wilayah('Kota Uji'), 'dispora_lain');
        $sebelumSuper = DB::table('users')->where('id', $super->id)->first();

        $this->artisan(self::PERINTAH . ' --execute')->assertSuccessful();

        $sesudahSuper = DB::table('users')->where('id', $super->id)->first();
        $this->assertEquals((array) $sebelumSuper, (array) $sesudahSuper, 'SuperAdmin tidak boleh tersentuh.');
        $this->assertSame(1, DB::table('mfa_recovery_codes')->where('user_id', $super->id)->count());
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $super->id)->count());

        // Akun sasaran yang sah tetap direset pada eksekusi yang sama.
        $this->assertNull(DB::table('users')->where('id', $lain->id)->value('google2fa_secret'));
    }

    public function test_role_tambahan_menghentikan_eksekusi_tanpa_perubahan(): void
    {
        $user = $this->akunDispora($this->wilayah('Kabupaten Uji'));
        $user->assignRole('Admin Kwarcab');
        $sebelum = DB::table('users')->where('id', $user->id)->first();

        $this->artisan(self::PERINTAH . ' --execute')->assertFailed();

        $this->assertEquals((array) $sebelum, (array) DB::table('users')->where('id', $user->id)->first());
        $this->assertSame(1, DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count());
    }

    public function test_akun_tanpa_wilayah_menghentikan_eksekusi(): void
    {
        $user = $this->akunDispora($this->wilayah('Kabupaten Uji'));
        DB::table('users')->where('id', $user->id)->update(['kab_kota_id' => null]);

        $this->artisan(self::PERINTAH . ' --execute')->assertFailed();

        $this->assertNotNull(DB::table('users')->where('id', $user->id)->value('google2fa_secret'));
    }

    public function test_wilayah_tidak_dikenal_menghentikan_eksekusi(): void
    {
        $user = $this->akunDispora($this->wilayah('Kabupaten Uji'));
        DB::table('users')->where('id', $user->id)->update(['kab_kota_id' => 99999]);

        $this->artisan(self::PERINTAH . ' --execute')->assertFailed();

        $this->assertNotNull(DB::table('users')->where('id', $user->id)->value('google2fa_secret'));
    }

    public function test_dua_akun_pada_wilayah_sama_menghentikan_eksekusi(): void
    {
        $wilayahId = $this->wilayah('Kabupaten Uji');
        $satu = $this->akunDispora($wilayahId, 'dispora_satu');
        $dua = $this->akunDispora($wilayahId, 'dispora_dua');

        $this->artisan(self::PERINTAH . ' --execute')->assertFailed();

        $this->assertNotNull(DB::table('users')->where('id', $satu->id)->value('google2fa_secret'));
        $this->assertNotNull(DB::table('users')->where('id', $dua->id)->value('google2fa_secret'));
    }

    public function test_akun_di_luar_role_sasaran_tidak_disentuh(): void
    {
        $sasaran = $this->akunDispora($this->wilayah('Kabupaten Uji'));

        $luar = User::factory()->create([
            'username'       => 'kwarcab_uji',
            'email'          => 'kwarcab@contoh.test',
            'kab_kota_id'    => $this->wilayah('Kota Luar'),
            'remember_token' => Str::random(10),
        ]);
        $luar->assignRole('Admin Kwarcab');
        $luar->forceFill(['google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey()])->save();
        $sebelumLuar = DB::table('users')->where('id', $luar->id)->first();

        $this->artisan(self::PERINTAH . ' --execute')->assertSuccessful();

        $this->assertEquals((array) $sebelumLuar, (array) DB::table('users')->where('id', $luar->id)->first());
        $this->assertNull(DB::table('users')->where('id', $sasaran->id)->value('email'));
    }

    public function test_akun_terhapus_lunak_dilewati(): void
    {
        $aktif = $this->akunDispora($this->wilayah('Kabupaten Uji'), 'dispora_aktif');
        $terhapus = $this->akunDispora($this->wilayah('Kota Uji'), 'dispora_terhapus');
        $terhapus->delete();
        $sebelumTerhapus = DB::table('users')->where('id', $terhapus->id)->first();

        $this->artisan(self::PERINTAH . ' --execute')->assertSuccessful();

        $this->assertEquals((array) $sebelumTerhapus, (array) DB::table('users')->where('id', $terhapus->id)->first());
        $this->assertNull(DB::table('users')->where('id', $aktif->id)->value('google2fa_secret'));
    }

    public function test_recovery_code_akun_lain_tidak_ikut_terhapus(): void
    {
        $sasaran = $this->akunDispora($this->wilayah('Kabupaten Uji'));

        $lain = User::factory()->create(['username' => 'lain_uji']);
        $lain->assignRole('SuperAdmin');
        DB::table('mfa_recovery_codes')->insert([
            'user_id'    => $lain->id,
            'code_hash'  => Hash::make('KODE-LAIN'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan(self::PERINTAH . ' --execute')->assertSuccessful();

        $this->assertSame(0, DB::table('mfa_recovery_codes')->where('user_id', $sasaran->id)->count());
        $this->assertSame(1, DB::table('mfa_recovery_codes')->where('user_id', $lain->id)->count());
    }
}
