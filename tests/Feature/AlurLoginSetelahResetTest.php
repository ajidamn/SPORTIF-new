<?php

namespace Tests\Feature;

use App\Console\Commands\ResetAkunDisporaKabKota;
use App\Models\User;
use App\Services\MfaRecoveryCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Feature\Auth\Concerns\MocksTurnstile;
use Tests\TestCase;

/**
 * Memverifikasi alur masuk pertama operator sesudah perintah
 * sportif:reset-akun-dispora dijalankan, pada database tes terisolasi.
 */
class AlurLoginSetelahResetTest extends TestCase
{
    use MocksTurnstile;
    use RefreshDatabase;

    private const KATA_SANDI = 'kata-sandi-operator';

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([ResetAkunDisporaKabKota::ROLE_SASARAN, 'SuperAdmin'] as $nama) {
            Role::findOrCreate($nama, 'web');
        }
    }

    private function wilayah(string $nama = 'Kabupaten Uji'): int
    {
        return DB::table('kab_kota')->insertGetId([
            'name'       => $nama,
            'code'       => Str::upper(Str::random(6)),
            'type'       => Str::startsWith($nama, 'Kota') ? 'kota' : 'kabupaten',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Domain akun. Role Admin Dispora Kab/Kota wajib terikat satu domain,
     * sehingga akun uji tanpa domain akan ditahan sebelum sampai ke perilaku
     * yang diuji berkas ini (alur email sesudah reset).
     */
    private function domain(string $nama = 'Olahraga Prestasi'): int
    {
        $ada = DB::table('jenis')->where('nama', $nama)->value('id');

        return $ada ?: DB::table('jenis')->insertGetId([
            'nama'       => $nama,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Operator lengkap sebelum reset: punya MFA, email, dan recovery code. */
    private function operatorSebelumReset(string $username = 'dispora_uji'): array
    {
        $user = User::factory()->create([
            'username'          => $username,
            'email'             => $username . '@contoh.test',
            'email_verified_at' => now(),
            'password'          => Hash::make(self::KATA_SANDI),
            'kab_kota_id'       => $this->wilayah(),
            'jenis_id'          => $this->domain(),
        ]);
        $user->assignRole(ResetAkunDisporaKabKota::ROLE_SASARAN);
        $user->forceFill(['google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey()])->save();

        $kode = app(MfaRecoveryCodeService::class)->generateForUser($user->refresh());

        return [$user->refresh(), $kode[0]];
    }

    private function jalankanReset(): void
    {
        $this->artisan('sportif:reset-akun-dispora --execute')->assertSuccessful();
    }

    /** Sesi yang sudah lolos MFA, seperti sesudah operator memasang MFA baru. */
    private function sesiTerverifikasi(User $user): array
    {
        return [
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'mfa_verified_at'      => now(),
            'auth_session_version' => (int) $user->auth_session_version,
        ];
    }

    public function test_operator_tetap_dapat_masuk_dengan_username_dan_password_yang_sama(): void
    {
        [$user] = $this->operatorSebelumReset();
        $this->jalankanReset();
        $this->mockTurnstileSuccess();

        $respons = $this->post('/admin/login', [
            'login_id'              => $user->username,
            'password'              => self::KATA_SANDI,
            'cf-turnstile-response' => 'TOKEN_UJI',
        ]);

        $respons->assertRedirect(route('admin.mfa.setup'));
        $respons->assertSessionHas('mfa_pending_user_id', $user->id);
    }

    public function test_email_lama_tidak_lagi_dapat_dipakai_sebagai_identitas_masuk(): void
    {
        [$user] = $this->operatorSebelumReset();
        $emailLama = $user->email;
        $this->jalankanReset();
        $this->mockTurnstileSuccess();

        $respons = $this->post('/admin/login', [
            'login_id'              => $emailLama,
            'password'              => self::KATA_SANDI,
            'cf-turnstile-response' => 'TOKEN_UJI',
        ]);

        $respons->assertSessionHasErrors('login_id');
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());
    }

    public function test_mfa_kosong_mewajibkan_setup_sebelum_fitur_pendataan(): void
    {
        [$user] = $this->operatorSebelumReset();
        $this->jalankanReset();

        $this->actingAs($user->fresh(), 'web')->get('/admin/orang')->assertRedirect(route('admin.mfa.setup'));
        $this->actingAs($user->fresh(), 'web')->get('/admin')->assertRedirect(route('admin.mfa.setup'));
        $this->actingAs($user->fresh(), 'web')->getJson('/api/v1/orang')
            ->assertStatus(403)
            ->assertJson(['code' => 'MFA_SETUP_REQUIRED']);
    }

    public function test_recovery_code_lama_tidak_berlaku(): void
    {
        [$user, $kodeLama] = $this->operatorSebelumReset();
        $this->jalankanReset();
        $segar = $user->fresh();

        $this->assertFalse(
            app(MfaRecoveryCodeService::class)->verifyAndConsume($segar, $kodeLama),
            'Kode pemulihan lama harus ditolak sesudah reset.'
        );

        $respons = $this->withSession([
            'mfa_pending_user_id'          => $segar->id,
            'mfa_pending_at'               => now()->timestamp,
            'mfa_pending_session_version'  => (int) $segar->auth_session_version,
        ])->post('/admin/mfa/recovery', ['recovery_code' => $kodeLama]);

        $respons->assertSessionHasErrors('recovery_code');
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());
    }

    public function test_sesi_lama_ditolak_karena_versi_sesi_naik(): void
    {
        [$user] = $this->operatorSebelumReset();
        $sesiLama = $this->sesiTerverifikasi($user);   // versi sebelum reset

        $this->jalankanReset();

        $respons = $this->actingAs($user->fresh(), 'web')->withSession($sesiLama)->get('/admin/orang');

        $respons->assertRedirect(route('admin.login'));
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check(), 'Sesi lama harus dicabut.');
    }

    public function test_token_sanctum_lama_tidak_membuka_api_pendataan(): void
    {
        [$user] = $this->operatorSebelumReset();
        $token = $user->createToken('perangkat-lama')->plainTextToken;

        $this->jalankanReset();

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/orang')
            ->assertStatus(401);
    }

    public function test_superadmin_tetap_memakai_autentikasi_semula(): void
    {
        [$operator] = $this->operatorSebelumReset();

        $super = User::factory()->create([
            'username' => 'super_uji',
            'email'    => 'super@contoh.test',
            'password' => Hash::make(self::KATA_SANDI),
        ]);
        $super->assignRole('SuperAdmin');
        $super->forceFill(['google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey()])->save();
        $super->refresh();
        $rahasiaSuper = $super->google2fa_secret;
        $versiSuper = (int) $super->auth_session_version;

        $this->jalankanReset();
        $this->mockTurnstileSuccess();

        $segar = $super->fresh();
        $this->assertSame($rahasiaSuper, $segar->google2fa_secret, 'MFA SuperAdmin tidak boleh terhapus.');
        $this->assertSame($versiSuper, (int) $segar->auth_session_version, 'Sesi SuperAdmin tidak boleh dicabut.');
        $this->assertNotNull($segar->email, 'Email SuperAdmin tidak boleh dikosongkan.');

        // SuperAdmin tetap diarahkan ke tantangan MFA, bukan ke setup ulang.
        $this->post('/admin/login', [
            'login_id'              => $super->username,
            'password'              => self::KATA_SANDI,
            'cf-turnstile-response' => 'TOKEN_UJI',
        ])->assertRedirect(route('admin.mfa.challenge'));

        // Operator yang direset memang berubah jalurnya.
        $this->assertNull($operator->fresh()->google2fa_secret);
    }

    public function test_mfa_baru_dapat_dipasang_dan_membuka_pendataan(): void
    {
        [$user] = $this->operatorSebelumReset();
        $this->jalankanReset();
        $segar = $user->fresh();

        $rahasiaBaru = app('pragmarx.google2fa')->generateSecretKey();
        $otp = app('pragmarx.google2fa')->getCurrentOtp($rahasiaBaru);

        $respons = $this->withSession([
            'mfa_pending_user_id'         => $segar->id,
            'mfa_pending_at'              => now()->timestamp,
            'mfa_pending_session_version' => (int) $segar->auth_session_version,
            'mfa_setup_secret'            => $rahasiaBaru,
        ])->post('/admin/mfa/verify', ['one_time_password' => $otp]);

        $respons->assertRedirect();
        $this->assertNotNull($segar->fresh()->google2fa_secret, 'MFA baru harus tersimpan.');
        $this->assertTrue(\Illuminate\Support\Facades\Auth::check());
    }

    /**
     * Operator yang sudah menyelesaikan MFA baru tetapi emailnya masih kosong.
     */
    private function operatorSesudahMfaTanpaEmail(): User
    {
        [$user] = $this->operatorSebelumReset();
        $this->jalankanReset();

        $user->fresh()->forceFill([
            'google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey(),
        ])->save();

        $segar = $user->fresh();
        $this->assertNull($segar->email, 'Prasyarat: email memang kosong sesudah reset.');

        return $segar;
    }

    public function test_email_kosong_menutup_halaman_dan_api_pendataan(): void
    {
        $user = $this->operatorSesudahMfaTanpaEmail();

        $this->actingAs($user, 'web')->withSession($this->sesiTerverifikasi($user))
            ->get('/admin/orang')->assertRedirect(route('admin.pengaturan'));

        $this->actingAs($user, 'web')->withSession($this->sesiTerverifikasi($user))
            ->get('/admin')->assertRedirect(route('admin.pengaturan'));

        $this->actingAs($user, 'web')->withSession($this->sesiTerverifikasi($user))
            ->getJson('/api/v1/orang')
            ->assertStatus(403)
            ->assertJson(['code' => 'EMAIL_REQUIRED']);

        $this->actingAs($user, 'web')->withSession($this->sesiTerverifikasi($user))
            ->postJson('/api/v1/orang', ['nama' => 'Coba'])
            ->assertStatus(403)
            ->assertJson(['code' => 'EMAIL_REQUIRED']);
    }

    public function test_halaman_pengaturan_dan_logout_tetap_terbuka_saat_email_kosong(): void
    {
        $user = $this->operatorSesudahMfaTanpaEmail();

        $this->actingAs($user, 'web')->withSession($this->sesiTerverifikasi($user))
            ->get('/admin/pengaturan')->assertOk();

        $this->actingAs($user, 'web')->withSession($this->sesiTerverifikasi($user))
            ->post('/admin/logout')->assertRedirect(route('admin.login'));
    }

    public function test_langkah_penyelesaian_mfa_tetap_terbuka_saat_email_kosong(): void
    {
        $user = $this->operatorSesudahMfaTanpaEmail();
        $sesi = $this->sesiTerverifikasi($user);

        foreach (['admin.mfa.setup', 'admin.mfa.challenge', 'admin.mfa.recovery'] as $nama) {
            $respons = $this->actingAs($user, 'web')->withSession($sesi)->get(route($nama));

            $this->assertNotEquals(
                route('admin.pengaturan'),
                $respons->headers->get('Location'),
                "Route {$nama} tidak boleh dialihkan oleh kewajiban email."
            );
        }

        // Halaman penampil kode pemulihan hanya terbuka bila kodenya memang
        // baru dibuat, jadi sesinya disiapkan supaya yang diuji benar-benar
        // kewajiban email, bukan syarat internal halaman itu.
        $this->actingAs($user, 'web')->withSession($sesi + [
            'recovery_codes_generated' => true,
            'recovery_codes'           => ['AAAA-BBBB', 'CCCC-DDDD'],
            'recovery_codes_user_id'   => $user->id,
        ])->get(route('admin.mfa.recovery.display'))->assertOk();
    }

    public function test_penyimpanan_email_tetap_dapat_dipanggil_lalu_pendataan_terbuka(): void
    {
        $user = $this->operatorSesudahMfaTanpaEmail();
        $sesi = $this->sesiTerverifikasi($user);

        $this->actingAs($user, 'web')->withSession($sesi)
            ->putJson('/api/v1/profile/email', ['email' => 'operator.baru@contoh.test'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $segar = $user->fresh();
        $this->assertSame('operator.baru@contoh.test', $segar->email);

        $this->actingAs($segar, 'web')->withSession($this->sesiTerverifikasi($segar))
            ->get('/admin/orang')->assertOk();

        $this->actingAs($segar, 'web')->withSession($this->sesiTerverifikasi($segar))
            ->getJson('/api/v1/orang')->assertOk();
    }

    public function test_email_tidak_valid_ditolak_dan_pendataan_tetap_tertutup(): void
    {
        $user = $this->operatorSesudahMfaTanpaEmail();
        $sesi = $this->sesiTerverifikasi($user);

        $this->actingAs($user, 'web')->withSession($sesi)
            ->putJson('/api/v1/profile/email', ['email' => 'bukan-email'])
            ->assertStatus(422);

        $this->assertNull($user->fresh()->email);

        $this->actingAs($user->fresh(), 'web')->withSession($sesi)
            ->getJson('/api/v1/orang')->assertStatus(403);
    }

    public function test_superadmin_dengan_email_kosong_tidak_dibatasi(): void
    {
        $super = User::factory()->create([
            'username'          => 'super_tanpa_email',
            'email'             => null,
            'email_verified_at' => null,
        ]);
        $super->assignRole('SuperAdmin');
        $super->forceFill(['google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey()])->save();
        $super = $super->fresh();

        $this->actingAs($super, 'web')->withSession($this->sesiTerverifikasi($super))
            ->get('/admin/orang')->assertOk();
    }

    public function test_superadmin_dengan_role_tambahan_dispora_tetap_dikecualikan(): void
    {
        $super = User::factory()->create([
            'username'          => 'super_plus_dispora',
            'email'             => null,
            'email_verified_at' => null,
            'kab_kota_id'       => $this->wilayah('Kota Uji'),
        ]);
        $super->assignRole('SuperAdmin');
        $super->assignRole(ResetAkunDisporaKabKota::ROLE_SASARAN);
        $super->forceFill(['google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey()])->save();
        $super = $super->fresh();

        $this->actingAs($super, 'web')->withSession($this->sesiTerverifikasi($super))
            ->get('/admin/orang')->assertOk();

        $this->actingAs($super, 'web')->withSession($this->sesiTerverifikasi($super))
            ->getJson('/api/v1/orang')->assertOk();
    }
}
