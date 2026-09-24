<?php

namespace Tests\Feature;

use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\Organisasi;
use App\Models\PengurusOrganisasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengurus organisasi tidak wajib sudah ada di Data Orang.
 *
 * Yang dijaga: nama boleh diketik langsung tanpa membuat record Orang baru,
 * penautan ke Data Orang tetap bekerja, relasi lama tetap utuh, dan input
 * manual tidak menjadi jalan menyentuh organisasi maupun orang di luar
 * kewenangan akun.
 */
class PengurusOrganisasiManualTest extends TestCase
{
    use \Tests\Feature\Concerns\MelengkapiCakupanUji;
    use RefreshDatabase;

    private KabKota $surabaya;
    private KabKota $malang;
    private Jenis $prestasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->surabaya = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->malang   = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $this->prestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
    }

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

    private function organisasi(KabKota $wilayah, string $nama = 'KONI Uji'): Organisasi
    {
        return Organisasi::withoutGlobalScope('tenancy')->create([
            'nama'        => $nama,
            'jenis_id'    => $this->prestasi->id,
            'kab_kota_id' => $wilayah->id,
            'status'      => 'Aktif',
        ]);
    }

    public function test_pengurus_dapat_ditambahkan_dengan_nama_manual_tanpa_membuat_data_orang()
    {
        $admin = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'pengurus@contoh.test',
        ]);

        $org = $this->organisasi($this->surabaya);
        $jumlahOrangSebelum = Orang::withoutGlobalScope('tenancy')->count();

        $this->masuk($admin)->postJson("/admin/organisasi/{$org->id}/pengurus", [
            'sk_kepengurusan' => 'SK 001/2026',
            'tgl_awal'        => '2026-01-01',
            'tgl_akhir'       => '2029-12-31',
            'ketua_nama'      => 'Budi Manual',
            'sekretaris_nama' => 'Siti Manual',
            'jumlah_anggota'  => 25,
        ])->assertOk();

        $this->assertDatabaseHas('pengurus_organisasi', [
            'organisasi_id'   => $org->id,
            'ketua_id'        => null,
            'ketua_nama'      => 'Budi Manual',
            'sekretaris_nama' => 'Siti Manual',
            'bendahara_nama'  => null,
        ]);

        // Nama yang diketik tidak pernah menjadi record Data Orang.
        $this->assertSame($jumlahOrangSebelum, Orang::withoutGlobalScope('tenancy')->count());

        // Daftar menampilkannya sebagai nama manual, bukan baris kosong.
        $daftar = $this->masuk($admin)->getJson("/admin/organisasi/{$org->id}/pengurus/data");
        $daftar->assertOk();
        $this->assertSame('Budi Manual', $daftar->json('0.ketua.nama'));
        $this->assertFalse($daftar->json('0.ketua.tertaut'));
        $this->assertNull($daftar->json('0.bendahara'));
    }

    public function test_pengurus_yang_ditautkan_ke_data_orang_tetap_bekerja_dan_namanya_ikut_sumbernya()
    {
        $admin = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'tertaut@contoh.test',
        ]);

        $org = $this->organisasi($this->surabaya);

        $orang = Orang::withoutGlobalScope('tenancy')->create([
            'nama'        => 'Ketua Terdaftar',
            'domisili_id' => $this->surabaya->id,
            'is_active'   => true,
        ]);
        $this->statusDomainUji($orang);

        $this->masuk($admin)->postJson("/admin/organisasi/{$org->id}/pengurus", [
            'sk_kepengurusan' => 'SK 002/2026',
            'tgl_awal'        => '2026-01-01',
            'ketua_id'        => $orang->id,
            // Nama yang terkirim diabaikan karena barisnya tertaut.
            'ketua_nama'      => 'Nama Yang Diketik Sembarangan',
        ])->assertOk();

        $this->assertDatabaseHas('pengurus_organisasi', [
            'organisasi_id' => $org->id,
            'ketua_id'      => $orang->id,
            'ketua_nama'    => null,
        ]);

        $daftar = $this->masuk($admin)->getJson("/admin/organisasi/{$org->id}/pengurus/data");
        $daftar->assertOk();
        $this->assertSame('Ketua Terdaftar', $daftar->json('0.ketua.nama'));
        $this->assertTrue($daftar->json('0.ketua.tertaut'));

        // NIK tidak pernah ikut pada payload halaman ini.
        $this->assertArrayNotHasKey('nik', $daftar->json('0.ketua'));
    }

    public function test_relasi_pengurus_lama_tetap_terbaca_sesudah_kolom_nama_ditambahkan()
    {
        $admin = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'lama@contoh.test',
        ]);

        $org = $this->organisasi($this->surabaya);

        $orang = Orang::withoutGlobalScope('tenancy')->create([
            'nama'        => 'Pengurus Lama',
            'domisili_id' => $this->surabaya->id,
            'is_active'   => true,
        ]);
        $this->statusDomainUji($orang);

        // Baris warisan: hanya menyimpan tautan, kolom nama masih NULL.
        PengurusOrganisasi::create([
            'organisasi_id'   => $org->id,
            'ketua_id'        => $orang->id,
            'sk_kepengurusan' => 'SK Lama 1999',
            'tgl_awal'        => '1999-01-01',
        ]);

        $daftar = $this->masuk($admin)->getJson("/admin/organisasi/{$org->id}/pengurus/data");
        $daftar->assertOk();
        $this->assertSame('Pengurus Lama', $daftar->json('0.ketua.nama'));
        $this->assertTrue($daftar->json('0.ketua.tertaut'));
    }

    public function test_input_manual_tidak_membuka_organisasi_di_luar_kewenangan()
    {
        $adminSurabaya = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'batas@contoh.test',
        ]);

        $orgMalang = $this->organisasi($this->malang, 'KONI Malang');

        // Membaca, menambah, dan menghapus kepengurusan organisasi wilayah lain
        // sama-sama tertutup — id pada URL tidak menembus cakupan.
        $this->masuk($adminSurabaya)
            ->getJson("/admin/organisasi/{$orgMalang->id}/pengurus/data")
            ->assertNotFound();

        $this->masuk($adminSurabaya)
            ->postJson("/admin/organisasi/{$orgMalang->id}/pengurus", [
                'sk_kepengurusan' => 'SK Selundupan',
                'tgl_awal'        => '2026-01-01',
                'ketua_nama'      => 'Nama Selundupan',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('pengurus_organisasi', ['sk_kepengurusan' => 'SK Selundupan']);

        $pengurusMalang = PengurusOrganisasi::create([
            'organisasi_id'   => $orgMalang->id,
            'sk_kepengurusan' => 'SK Malang',
            'ketua_nama'      => 'Ketua Malang',
            'tgl_awal'        => '2026-01-01',
        ]);

        $this->masuk($adminSurabaya)
            ->deleteJson("/admin/organisasi/{$orgMalang->id}/pengurus/{$pengurusMalang->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('pengurus_organisasi', ['id' => $pengurusMalang->id]);
    }

    public function test_penautan_ke_orang_di_luar_cakupan_ditolak()
    {
        $adminSurabaya = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'tautan@contoh.test',
        ]);

        $org = $this->organisasi($this->surabaya);

        $orangMalang = Orang::withoutGlobalScope('tenancy')->create([
            'nama'        => 'Warga Malang',
            'domisili_id' => $this->malang->id,
            'is_active'   => true,
        ]);
        $this->statusDomainUji($orangMalang);

        $this->masuk($adminSurabaya)
            ->postJson("/admin/organisasi/{$org->id}/pengurus", [
                'sk_kepengurusan' => 'SK 003/2026',
                'tgl_awal'        => '2026-01-01',
                'ketua_id'        => $orangMalang->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ketua_id']);

        $this->assertDatabaseMissing('pengurus_organisasi', ['sk_kepengurusan' => 'SK 003/2026']);

        // Orang dalam cakupan tetap dapat ditautkan.
        $orangSurabaya = Orang::withoutGlobalScope('tenancy')->create([
            'nama'        => 'Warga Surabaya',
            'domisili_id' => $this->surabaya->id,
            'is_active'   => true,
        ]);
        $this->statusDomainUji($orangSurabaya);

        $this->masuk($adminSurabaya)
            ->postJson("/admin/organisasi/{$org->id}/pengurus", [
                'sk_kepengurusan' => 'SK 004/2026',
                'tgl_awal'        => '2026-01-01',
                'ketua_id'        => $orangSurabaya->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('pengurus_organisasi', [
            'sk_kepengurusan' => 'SK 004/2026',
            'ketua_id'        => $orangSurabaya->id,
        ]);
    }
}
