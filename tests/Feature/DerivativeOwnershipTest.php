<?php

namespace Tests\Feature;

use App\Models\EkstrakurikulerSekolah;
use App\Models\FasilitasPrasarana;
use App\Models\FotoPrasarana;
use App\Models\JenisEkstrakurikuler;
use App\Models\KabKota;
use App\Models\Prasarana;
use App\Models\Sekolah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-03/B-04 — endpoint turunan yang modelnya tanpa TenancyScope harus mewarisi
 * batas wilayah dari induk yang ter-scope, bukan dari ID mentah.
 */
class DerivativeOwnershipTest extends TestCase
{
    use \Tests\Feature\Concerns\MelengkapiCakupanUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
    }

    protected function createAdmin(string $role, array $attributes = []): User
    {
        $attributes = $this->lengkapiCakupanAkun($role, $attributes);

        $user = User::factory()->create(array_merge([
            'is_active' => true,
            'google2fa_secret' => 'SECRET1234567890',
            'auth_session_version' => 1,
        ], $attributes));
        $user->assignRole($role);
        return $user;
    }

    protected function actAs(User $user)
    {
        return $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);
    }

    protected function wilayah(): array
    {
        return [
            KabKota::where('name', 'Kota Surabaya')->firstOrFail(),
            KabKota::where('name', 'Kota Malang')->firstOrFail(),
        ];
    }

    protected function prasarana(KabKota $kab, string $nama): Prasarana
    {
        return Prasarana::create([
            'nama' => $nama,
            'lokasi_id' => $kab->id,
            // Prasarana pada data sebenarnya selalu berdomain; tanpa domain ia
            // berada di luar cakupan akun berdomain.
            'jenis_id' => $this->jenisUji()->id,
            'alamat' => 'Jalan Uji 1',
        ]);
    }

    // ── Fasilitas prasarana ─────────────────────────────────────

    public function test_fasilitas_milik_prasarana_lain_tidak_dapat_diubah()
    {
        [$kabA, $kabB] = $this->wilayah();

        $prasaranaA = $this->prasarana($kabA, 'GOR Surabaya');
        $prasaranaB = $this->prasarana($kabB, 'GOR Malang');

        $fasilitasB = FasilitasPrasarana::create([
            'prasarana_id' => $prasaranaB->id,
            'nama' => 'Lapangan Malang',
            'kondisi' => 'Baik',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        // Induk pada URL milik wilayah sendiri, anaknya milik wilayah lain.
        $this->actAs($adminA)
            ->putJson("/api/v1/prasarana/{$prasaranaA->id}/fasilitas/{$fasilitasB->id}", [
                'nama' => 'Diubah paksa',
            ])
            ->assertStatus(404);

        $this->actAs($adminA)
            ->deleteJson("/api/v1/prasarana/{$prasaranaA->id}/fasilitas/{$fasilitasB->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('fasilitas_prasarana', [
            'id' => $fasilitasB->id,
            'nama' => 'Lapangan Malang',
        ]);
    }

    public function test_fasilitas_milik_prasarana_sendiri_tetap_dapat_diubah()
    {
        [$kabA] = $this->wilayah();

        $prasaranaA = $this->prasarana($kabA, 'GOR Surabaya');
        $fasilitasA = FasilitasPrasarana::create([
            'prasarana_id' => $prasaranaA->id,
            'nama' => 'Lapangan Lama',
            'kondisi' => 'Baik',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)
            ->putJson("/api/v1/prasarana/{$prasaranaA->id}/fasilitas/{$fasilitasA->id}", [
                'nama' => 'Lapangan Baru',
                'kondisi' => 'Baik',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('fasilitas_prasarana', [
            'id' => $fasilitasA->id,
            'nama' => 'Lapangan Baru',
        ]);
    }

    // ── Foto prasarana ──────────────────────────────────────────

    public function test_foto_prasarana_wilayah_lain_tidak_dapat_dihapus()
    {
        [$kabA, $kabB] = $this->wilayah();

        $prasaranaB = $this->prasarana($kabB, 'GOR Malang');
        $fotoB = FotoPrasarana::create([
            'prasarana_id' => $prasaranaB->id,
            'foto' => 'prasarana/9/fotos/contoh.webp',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)
            ->deleteJson("/api/v1/prasarana/foto/{$fotoB->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('foto_prasarana', ['id' => $fotoB->id]);
    }

    // ── Ekstrakurikuler sekolah ─────────────────────────────────

    protected function ekskul(Sekolah $sekolah, string $pembina): EkstrakurikulerSekolah
    {
        return EkstrakurikulerSekolah::create([
            'sekolah_id' => $sekolah->id,
            'jenis_ekskul_id' => JenisEkstrakurikuler::firstOrCreate(['nama' => 'Futsal'])->id,
            'nama_pembina' => $pembina,
        ]);
    }

    protected function sekolah(KabKota $kab, string $nama): Sekolah
    {
        return Sekolah::create([
            'nama_sekolah' => $nama,
            'kab_kota_id' => $kab->id,
            'jenis_sekolah' => 'SMA',
            'status_sekolah' => 'Negeri',
        ]);
    }

    public function test_ekstrakurikuler_wilayah_lain_tidak_dapat_diubah_atau_dihapus()
    {
        [$kabA, $kabB] = $this->wilayah();

        $sekolahB = $this->sekolah($kabB, 'SMA Malang');
        $ekskulB = $this->ekskul($sekolahB, 'Pembina Malang');

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)
            ->putJson("/api/v1/ekstrakurikuler/{$ekskulB->id}", [
                'sekolah_id' => $sekolahB->id,
                'jenis_ekskul_id' => $ekskulB->jenis_ekskul_id,
                'nama_pembina' => 'Diubah paksa',
            ])
            ->assertStatus(404);

        $this->actAs($adminA)
            ->deleteJson("/api/v1/ekstrakurikuler/{$ekskulB->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('ekstrakurikuler_sekolah', [
            'id' => $ekskulB->id,
            'nama_pembina' => 'Pembina Malang',
        ]);
    }

    public function test_ekstrakurikuler_sendiri_tidak_dapat_dipindah_ke_sekolah_wilayah_lain()
    {
        [$kabA, $kabB] = $this->wilayah();

        $sekolahA = $this->sekolah($kabA, 'SMA Surabaya');
        $sekolahB = $this->sekolah($kabB, 'SMA Malang');
        $ekskulA = $this->ekskul($sekolahA, 'Pembina Surabaya');

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)
            ->putJson("/api/v1/ekstrakurikuler/{$ekskulA->id}", [
                'sekolah_id' => $sekolahB->id,
                'jenis_ekskul_id' => $ekskulA->jenis_ekskul_id,
                'nama_pembina' => 'Pembina Surabaya',
            ])
            ->assertStatus(404);

        $this->assertDatabaseHas('ekstrakurikuler_sekolah', [
            'id' => $ekskulA->id,
            'sekolah_id' => $sekolahA->id,
        ]);
    }

    public function test_ekstrakurikuler_sendiri_tetap_dapat_diubah()
    {
        [$kabA] = $this->wilayah();

        $sekolahA = $this->sekolah($kabA, 'SMA Surabaya');
        $ekskulA = $this->ekskul($sekolahA, 'Pembina Lama');

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)
            ->putJson("/api/v1/ekstrakurikuler/{$ekskulA->id}", [
                'sekolah_id' => $sekolahA->id,
                'jenis_ekskul_id' => $ekskulA->jenis_ekskul_id,
                'nama_pembina' => 'Pembina Baru',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('ekstrakurikuler_sekolah', [
            'id' => $ekskulA->id,
            'nama_pembina' => 'Pembina Baru',
        ]);
    }

    // ── Kepala Dinas tetap read-only ────────────────────────────

    public function test_kepala_dinas_tidak_dapat_memutasi_turunan()
    {
        [$kabA] = $this->wilayah();

        $prasaranaA = $this->prasarana($kabA, 'GOR Surabaya');
        $fasilitasA = FasilitasPrasarana::create([
            'prasarana_id' => $prasaranaA->id,
            'nama' => 'Lapangan Lama',
            'kondisi' => 'Baik',
        ]);

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($kepalaKab)
            ->putJson("/api/v1/prasarana/{$prasaranaA->id}/fasilitas/{$fasilitasA->id}", [
                'nama' => 'Diubah kepala dinas',
            ])
            ->assertStatus(403);

        $this->assertDatabaseHas('fasilitas_prasarana', [
            'id' => $fasilitasA->id,
            'nama' => 'Lapangan Lama',
        ]);
    }
}
