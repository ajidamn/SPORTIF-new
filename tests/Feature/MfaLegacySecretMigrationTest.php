<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Menguji badan migrasi 2026_09_09_014051 secara langsung.
 *
 * Inti yang dijaga: migrasi hanya boleh membatalkan secret yang terbukti teks
 * terbuka, harus membiarkan secret terenkripsi utuh, dan harus BERHENTI tanpa
 * menghapus apa pun begitu ada nilai yang tidak dapat dipastikan.
 */
class MfaLegacySecretMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const BERKAS = __DIR__
        . '/../../database/migrations/2026_09_09_014051_invalidate_legacy_plaintext_google2fa_secrets.php';

    private function migrasi(): object
    {
        return require self::BERKAS;
    }

    private function jalankanMigrasi(): void
    {
        $this->migrasi()->up();
    }

    private function buatUser(string $username, ?string $nilaiMentah): User
    {
        $user = User::factory()->create(['username' => $username]);
        DB::table('users')->where('id', $user->id)->update(['google2fa_secret' => $nilaiMentah]);

        return $user;
    }

    /** Payload berbentuk Crypt yang sah tetapi dienkripsi dengan key lain. */
    private function payloadKeyAsing(): string
    {
        $kunciAsing = base64_encode(random_bytes(32));
        $encrypter = new \Illuminate\Encryption\Encrypter(base64_decode($kunciAsing), 'AES-256-CBC');

        return $encrypter->encryptString(app('pragmarx.google2fa')->generateSecretKey());
    }

    public function test_secret_terenkripsi_tidak_dibatalkan(): void
    {
        $rahasia = app('pragmarx.google2fa')->generateSecretKey();
        $user = $this->buatUser('terenkripsi', Crypt::encryptString($rahasia));

        $this->jalankanMigrasi();

        $tersimpan = DB::table('users')->where('id', $user->id)->value('google2fa_secret');
        $this->assertNotNull($tersimpan, 'Secret terenkripsi tidak boleh ikut dibatalkan.');
        $this->assertSame($rahasia, Crypt::decryptString($tersimpan));
    }

    public function test_secret_teks_terbuka_dibatalkan(): void
    {
        $user = $this->buatUser('teks_terbuka', 'JBSWY3DPEHPK3PXP');

        $this->jalankanMigrasi();

        $this->assertNull(DB::table('users')->where('id', $user->id)->value('google2fa_secret'));
    }

    public function test_hanya_baris_teks_terbuka_yang_tersentuh_dalam_satu_kali_jalan(): void
    {
        $rahasia = app('pragmarx.google2fa')->generateSecretKey();
        $aman = $this->buatUser('aman', Crypt::encryptString($rahasia));
        $warisan = $this->buatUser('warisan', 'JBSWY3DPEHPK3PXP');
        $kosong = $this->buatUser('kosong', null);

        $this->jalankanMigrasi();

        $this->assertNotNull(DB::table('users')->where('id', $aman->id)->value('google2fa_secret'));
        $this->assertNull(DB::table('users')->where('id', $warisan->id)->value('google2fa_secret'));
        $this->assertNull(DB::table('users')->where('id', $kosong->id)->value('google2fa_secret'));
    }

    public function test_dapat_dijalankan_ulang_tanpa_efek_tambahan(): void
    {
        $rahasia = app('pragmarx.google2fa')->generateSecretKey();
        $aman = $this->buatUser('aman_ulang', Crypt::encryptString($rahasia));

        $this->jalankanMigrasi();
        $sesudahSekali = DB::table('users')->where('id', $aman->id)->value('google2fa_secret');

        $this->jalankanMigrasi();
        $sesudahDuaKali = DB::table('users')->where('id', $aman->id)->value('google2fa_secret');

        $this->assertSame($sesudahSekali, $sesudahDuaKali);
        $this->assertSame($rahasia, Crypt::decryptString($sesudahDuaKali));
    }

    public function test_database_tanpa_teks_terbuka_tidak_kehilangan_mfa_satu_pun(): void
    {
        $users = collect(['satu', 'dua', 'tiga'])->map(function ($nama) {
            return $this->buatUser($nama, Crypt::encryptString(app('pragmarx.google2fa')->generateSecretKey()));
        });

        $this->jalankanMigrasi();

        $this->assertSame(
            3,
            DB::table('users')->whereIn('id', $users->pluck('id'))->whereNotNull('google2fa_secret')->count(),
            'Di lingkungan yang seluruh secret-nya sudah terenkripsi, migrasi harus menyentuh nol baris.'
        );
    }

    public function test_payload_dari_key_lain_menghentikan_migrasi_tanpa_menghapus(): void
    {
        $asing = $this->buatUser('key_asing', $this->payloadKeyAsing());
        $warisan = $this->buatUser('warisan_ikut', 'JBSWY3DPEHPK3PXP');

        try {
            $this->jalankanMigrasi();
            $this->fail('Migrasi seharusnya berhenti karena ada nilai yang tidak dapat dipastikan.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak dapat dipastikan', $e->getMessage());
            $this->assertStringContainsString('Tidak ada satu baris pun yang dihapus', $e->getMessage());
        }

        $this->assertNotNull(
            DB::table('users')->where('id', $asing->id)->value('google2fa_secret'),
            'Nilai yang gagal didekripsi tidak boleh dihapus otomatis.'
        );
        $this->assertNotNull(
            DB::table('users')->where('id', $warisan->id)->value('google2fa_secret'),
            'Karena migrasi berhenti, baris teks terbuka pun tidak boleh ikut terhapus.'
        );
    }

    public function test_nilai_sampah_menghentikan_migrasi(): void
    {
        $sampah = $this->buatUser('sampah', 'bukan base32 dan bukan payload!!');

        try {
            $this->jalankanMigrasi();
            $this->fail('Migrasi seharusnya berhenti karena nilai tidak dapat dipastikan.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak dapat dipastikan', $e->getMessage());
        }

        $this->assertNotNull(DB::table('users')->where('id', $sampah->id)->value('google2fa_secret'));
    }

    public function test_pesan_penghentian_tidak_memuat_nilai_secret(): void
    {
        $nilai = $this->payloadKeyAsing();
        $this->buatUser('key_asing_pesan', $nilai);

        try {
            $this->jalankanMigrasi();
            $this->fail('Migrasi seharusnya berhenti.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString($nilai, $e->getMessage());
            $this->assertStringNotContainsString(substr($nilai, 0, 24), $e->getMessage());
        }
    }

    public function test_klasifikasi_membedakan_tiga_keadaan(): void
    {
        $terenkripsi = $this->buatUser('k_enkripsi', Crypt::encryptString(app('pragmarx.google2fa')->generateSecretKey()));
        $teksTerbuka = $this->buatUser('k_terbuka', 'JBSWY3DPEHPK3PXP');
        $takPasti = $this->buatUser('k_takpasti', $this->payloadKeyAsing());

        $hasil = $this->migrasi()->klasifikasiSemua();

        $this->assertSame([$terenkripsi->id], $hasil['terenkripsi']);
        $this->assertSame([$teksTerbuka->id], $hasil['teks_terbuka']);
        $this->assertSame([$takPasti->id], $hasil['tak_pasti']);
    }

    public function test_perintah_pemeriksaan_read_only_melaporkan_tanpa_mengubah(): void
    {
        $teksTerbuka = $this->buatUser('cek_terbuka', 'JBSWY3DPEHPK3PXP');

        $this->artisan('sportif:periksa-secret-mfa')->assertSuccessful();

        $this->assertNotNull(
            DB::table('users')->where('id', $teksTerbuka->id)->value('google2fa_secret'),
            'Perintah pemeriksaan tidak boleh mengubah data.'
        );
    }

    public function test_perintah_pemeriksaan_gagal_bila_ada_nilai_tak_pasti(): void
    {
        $this->buatUser('cek_takpasti', $this->payloadKeyAsing());

        $this->artisan('sportif:periksa-secret-mfa')->assertFailed();
    }
}
