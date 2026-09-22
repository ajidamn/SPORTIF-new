<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\Peran;
use App\Models\RiwayatEvent;
use App\Models\Skala;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Penyimpanan status orang tanpa riwayat baru, keutuhan riwayat lama, serta
 * tiga masalah pendukung pada halaman admin: pemuatan klien realtime, label
 * tab, dan berkas cadangan avatar.
 *
 * Database tes terisolasi (phpunit.xml memaksa sqlite :memory:), bukan
 * sportif_db.
 */
class OrangStatusDanRealtimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed');
    }

    private function buatUser(string $role, array $atribut = []): User
    {
        $user = User::factory()->create(array_merge([
            'email'            => 'uji.' . uniqid() . '@sportif.test',
            'is_active'        => true,
            'google2fa_secret' => encrypt('rahasia-uji-123456'),
        ], $atribut));
        $user->assignRole($role);

        return $user->refresh();
    }

    private function actAs(User $user)
    {
        return $this->actingAs($user, 'sanctum')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);
    }

    private function actWeb(User $user)
    {
        return $this->actingAs($user, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);
    }

    private function buatOrang(string $nama): Orang
    {
        return Orang::create([
            'sportif_id'  => 'SP-' . strtoupper(substr(uniqid(), -7)),
            'nama'        => $nama,
            'tgl_lahir'   => '1998-05-04',
            'gender'      => 'L',
            'telp'        => '081200000123',
            'alamat'      => 'Jalan Uji 9',
            'domisili_id' => KabKota::firstOrFail()->id,
            'is_active'   => true,
        ]);
    }

    /** @return array{jenis: Jenis, peran: Peran} */
    private function jenisPeran(string $namaJenis = 'Kepemudaan'): array
    {
        $jenis = Jenis::where('nama', $namaJenis)->firstOrFail();
        $peran = Peran::where('jenis_id', $jenis->id)->firstOrFail();

        return ['jenis' => $jenis, 'peran' => $peran];
    }

    // ── Penyimpanan status orang ─────────────────────────────

    public function test_status_tersimpan_tanpa_riwayat_baru(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $orang = $this->buatOrang('Peserta Status Uji');
        ['jenis' => $jenis, 'peran' => $peran] = $this->jenisPeran();

        // Data pribadi dan status memakai dua endpoint terpisah, persis seperti
        // yang kini dilakukan modal. Tidak ada riwayat event yang dikirim.
        $this->actAs($admin)->put("/api/v1/orang/{$orang->id}", [
            'nama'        => $orang->nama,
            'domisili_id' => $orang->domisili_id,
        ])->assertSuccessful();

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/status/batch", [
            'items' => [
                ['jenis_id' => $jenis->id, 'peran_id' => $peran->id, 'is_active' => true],
            ],
        ])->assertSuccessful();

        $this->assertSame(1, DB::table('orang_status')->where('orang_id', $orang->id)->count());
        $this->assertDatabaseHas('orang_status', [
            'orang_id' => $orang->id,
            'jenis_id' => $jenis->id,
            'peran_id' => $peran->id,
        ]);
        $this->assertSame(0, RiwayatEvent::where('orang_id', $orang->id)->count());
    }

    /**
     * Menjaga agar asumsi lama tidak kembali: endpoint orang memang tidak
     * pernah menyimpan status_list, dan itulah sebabnya modal harus memanggil
     * endpoint status tersendiri.
     */
    public function test_endpoint_orang_tidak_menyimpan_status_list(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $orang = $this->buatOrang('Peserta Status Diabaikan');
        ['jenis' => $jenis, 'peran' => $peran] = $this->jenisPeran();

        $this->actAs($admin)->put("/api/v1/orang/{$orang->id}", [
            'nama'        => $orang->nama,
            'domisili_id' => $orang->domisili_id,
            'status_list' => [
                ['jenis_id' => $jenis->id, 'peran_id' => $peran->id, 'is_active' => true],
            ],
        ])->assertSuccessful();

        $this->assertSame(
            0,
            DB::table('orang_status')->where('orang_id', $orang->id)->count(),
            'Endpoint orang mengabaikan status_list; modal wajib memakai endpoint status.'
        );
    }

    public function test_data_pribadi_tetap_utuh_setelah_menyimpan_status(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $orang = $this->buatOrang('Peserta Data Utuh');
        ['jenis' => $jenis, 'peran' => $peran] = $this->jenisPeran();

        $this->actAs($admin)->put("/api/v1/orang/{$orang->id}", [
            'nama'        => $orang->nama,
            'domisili_id' => $orang->domisili_id,
        ])->assertSuccessful();

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/status/batch", [
            'items' => [['jenis_id' => $jenis->id, 'peran_id' => $peran->id, 'is_active' => true]],
        ])->assertSuccessful();

        $segar = $orang->fresh();
        $this->assertSame('081200000123', $segar->telp);
        $this->assertSame('Jalan Uji 9', $segar->alamat);
        $this->assertSame('1998-05-04', $segar->tgl_lahir->format('Y-m-d'));
    }

    public function test_riwayat_lama_tidak_terhapus_saat_menyimpan_status(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $orang = $this->buatOrang('Peserta Riwayat Lama');
        ['jenis' => $jenis, 'peran' => $peran] = $this->jenisPeran();

        $event = Event::create([
            'nama'          => 'Kejuaraan Lama ' . uniqid(),
            'jenis_id'      => Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail()->id,
            'kab_kota_id'   => KabKota::firstOrFail()->id,
            'skala_id'      => Skala::where('nama', 'Provinsi')->firstOrFail()->id,
            'jenis_event'   => 'perlombaan',
            'penyelenggara' => 'Dispora',
            'tanggal_mulai' => now(),
        ]);
        $event->cabors()->sync([Cabor::firstOrFail()->id]);

        $riwayat = RiwayatEvent::create([
            'event_id' => $event->id,
            'orang_id' => $orang->id,
            'cabor_id' => Cabor::firstOrFail()->id,
            'medali'   => 'emas',
            'kategori' => '100m',
        ]);

        $this->actAs($admin)->put("/api/v1/orang/{$orang->id}", [
            'nama'        => $orang->nama,
            'domisili_id' => $orang->domisili_id,
        ])->assertSuccessful();

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/status/batch", [
            'items' => [['jenis_id' => $jenis->id, 'peran_id' => $peran->id, 'is_active' => true]],
        ])->assertSuccessful();

        $this->assertDatabaseHas('riwayat_event', [
            'id'       => $riwayat->id,
            'medali'   => 'emas',
            'kategori' => '100m',
        ]);
        $this->assertSame(1, RiwayatEvent::where('orang_id', $orang->id)->count());
    }

    public function test_status_tambahan_tidak_menghapus_status_lama(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $orang = $this->buatOrang('Peserta Dua Status');

        $a = $this->jenisPeran('Kepemudaan');
        $b = $this->jenisPeran('Olahraga Prestasi');

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/status/batch", [
            'items' => [
                ['jenis_id' => $a['jenis']->id, 'peran_id' => $a['peran']->id, 'is_active' => true],
                ['jenis_id' => $b['jenis']->id, 'peran_id' => $b['peran']->id, 'is_active' => true],
            ],
        ])->assertSuccessful();

        $this->assertSame(2, DB::table('orang_status')->where('orang_id', $orang->id)->count());
    }

    // ── Halaman admin ────────────────────────────────────────

    public function test_label_tab_memakai_status_orang(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');

        $respons = $this->actWeb($admin)->get('/admin/orang')->assertOk();

        $respons->assertSee("'Data Pribadi','Status Orang','Riwayat Event'", false);
        $respons->assertDontSee('Status Olahraga', false);
    }

    public function test_berkas_cadangan_avatar_benar_benar_tersedia(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');

        $respons = $this->actWeb($admin)->get('/admin/orang')->assertOk();

        $respons->assertSee('/img/avatar-placeholder.svg', false);
        $respons->assertDontSee('/assets/img/default-avatar.png', false);

        $this->assertFileExists(public_path('img/avatar-placeholder.svg'));
        $this->assertFileExists(public_path('img/logo-placeholder.svg'));
    }

    public function test_csp_mengizinkan_klien_realtime(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');

        $csp = $this->actWeb($admin)->get('/admin/orang')
            ->assertOk()
            ->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('https://js.pusher.com', $csp, 'Klien Pusher harus lolos CSP.');
        $this->assertStringContainsString('ws://127.0.0.1:8080', $csp, 'Soket Reverb harus lolos connect-src.');

        // Tidak boleh berubah menjadi izin menyeluruh.
        $this->assertStringNotContainsString("script-src *", $csp);
        $this->assertStringNotContainsString("'unsafe-none'", $csp);
    }

    public function test_inisialisasi_realtime_dijaga_dan_memakai_config(): void
    {
        $admin = $this->buatUser('Admin Dispora Provinsi');

        $respons = $this->actWeb($admin)->get('/admin/orang')->assertOk();

        // Dijaga: kegagalan realtime tidak boleh menghentikan skrip halaman.
        $respons->assertSee("typeof Pusher === 'undefined'", false);
        $respons->assertSee("typeof window.Echo.private === 'function'", false);

        // Tidak ada objek Echo tiruan yang dibuat.
        $respons->assertDontSee('window.Echo = {', false);
    }
}
