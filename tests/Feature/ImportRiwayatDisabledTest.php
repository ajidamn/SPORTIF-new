<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\Skala;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * B-12 — impor riwayat dinonaktifkan sementara sampai pencocokan NIK tersedia
 * (B-11). Tes ini hanya membuktikan bahwa endpoint menolak tanpa menyentuh
 * database; otorisasi pemrosesan baris BELUM teruji karena pemrosesannya tidak
 * dijalankan.
 */
class ImportRiwayatDisabledTest extends TestCase
{
    use \Tests\Feature\Concerns\MelengkapiCakupanUji;
    use RefreshDatabase;

    protected const PESAN = 'Impor riwayat sementara belum tersedia. Silakan gunakan Tambah Peserta.';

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

    protected function berkas(array $baris): UploadedFile
    {
        $header = 'NIK,NAMA,CABOR,KATEGORI_PERTANDINGAN,KONTINGEN_KAB_KOTA,PRESTASI,MEDALI,TANGGAL_MEDALI,KETERANGAN';
        $isi = $header . "\n" . implode("\n", array_map(fn ($b) => implode(',', $b), $baris)) . "\n";

        return UploadedFile::fake()->createWithContent('peserta.csv', $isi);
    }

    protected function fixture(): array
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skala = Skala::where('nama', 'Daerah')->firstOrFail();
        $cabor = Cabor::first();

        $event = Event::create([
            'nama' => 'Kejuaraan Impor Surabaya',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabA->id,
            'skala_id' => $skala->id,
            'penyelenggara' => 'Dispora Surabaya',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);
        $event->cabors()->attach($cabor->id);

        $atletA = Orang::create([
            'nama' => 'Atlet Impor Surabaya',
            'domisili_id' => $kabA->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($atletA);

        return compact('kabA', 'cabor', 'event', 'atletA');
    }

    protected function berkasSah(array $f): UploadedFile
    {
        return $this->berkas([
            ['', 'Atlet Impor Surabaya', $f['cabor']->nama, '-60kg', $f['kabA']->name, 'Juara 1', 'emas', '', ''],
        ]);
    }

    public function test_admin_kab_kota_ditolak_dan_tidak_ada_baris_tersimpan()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $response = $this->actAs($adminA)->post(
            "/api/v1/events/{$f['event']->id}/riwayat/import",
            ['file' => $this->berkasSah($f)],
            ['Accept' => 'application/json']
        );

        $response->assertStatus(503);
        $this->assertEquals(self::PESAN, $response->json('message'));

        $this->assertDatabaseCount('riwayat_event', 0);
    }

    public function test_admin_provinsi_juga_ditolak_dan_tidak_ada_baris_tersimpan()
    {
        $f = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $this->actAs($adminProv)->post(
            "/api/v1/events/{$f['event']->id}/riwayat/import",
            ['file' => $this->berkasSah($f)],
            ['Accept' => 'application/json']
        )->assertStatus(503);

        $this->assertDatabaseCount('riwayat_event', 0);
    }

    public function test_kepala_dinas_tetap_ditolak_readonly()
    {
        $f = $this->fixture();

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $this->actAs($kepalaKab)->post(
            "/api/v1/events/{$f['event']->id}/riwayat/import",
            ['file' => $this->berkasSah($f)],
            ['Accept' => 'application/json']
        )->assertStatus(403);

        $this->assertDatabaseCount('riwayat_event', 0);
    }

    public function test_tamu_tanpa_autentikasi_tetap_ditolak()
    {
        $f = $this->fixture();

        $response = $this->post(
            "/api/v1/events/{$f['event']->id}/riwayat/import",
            ['file' => $this->berkasSah($f)],
            ['Accept' => 'application/json']
        );

        $this->assertContains($response->status(), [401, 403]);
        $this->assertDatabaseCount('riwayat_event', 0);
    }

    /**
     * Tombol impor sebelumnya masih dirender dalam keadaan disabled beserta
     * pesan penjelasnya. Sekarang tombol itu diganti "Tambah Peserta Massal",
     * sehingga tidak ada lagi jalan masuk impor dari halaman ini — dan
     * endpoint-nya tetap ditolak backend (diuji terpisah di berkas ini).
     */
    public function test_tidak_ada_jalan_masuk_impor_pada_halaman_peserta()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $f['event']->forceFill(['created_by' => $adminA->id])->save();

        $response = $this->actAs($adminA)->get("/admin/events/{$f['event']->id}/peserta");
        $response->assertStatus(200);

        $response->assertDontSee('onclick="openImportModal()"', false);
        $response->assertDontSee('id="importModal"', false);
        $response->assertDontSee('riwayat/import', false);

        // Penggantinya memilih peserta dari Data Orang, bukan mengunggah berkas.
        $response->assertSee('Tambah Peserta Massal', false);
    }
}
