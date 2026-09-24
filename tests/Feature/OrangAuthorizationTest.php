<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\Peran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrangAuthorizationTest extends TestCase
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
            'auth_session_version' => $user->auth_session_version
        ]);
    }

    public function test_admin_dispora_kab_kota_cannot_update_orang_from_other_kab_kota()
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();

        $adminSurabaya = $this->createAdmin('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $kabA->id,
            'jenis_id' => null,
            'cabor_id' => null,
        ]);

        $orangMalang = Orang::create([
            'nama' => 'Orang Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);

        $response = $this->actAs($adminSurabaya)
            ->putJson("/api/v1/orang/{$orangMalang->id}", [
                'nama' => 'Hacked Name',
                'nik' => '1234567890123456',
            ]);

        $response->assertStatus(404);
        
        $this->assertDatabaseHas('orang', [
            'id' => $orangMalang->id,
            'nama' => 'Orang Malang', 
        ]);
    }

    public function test_admin_dispora_kab_kota_cannot_delete_orang_from_other_kab_kota()
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();

        $adminSurabaya = $this->createAdmin('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $kabA->id,
        ]);

        $orangMalang = Orang::create([
            'nama' => 'Orang Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);

        $response = $this->actAs($adminSurabaya)
            ->deleteJson("/api/v1/orang/{$orangMalang->id}");

        $response->assertStatus(404);
        
        $this->assertDatabaseHas('orang', [
            'id' => $orangMalang->id,
        ]);
    }

    public function test_admin_pengprov_cannot_assign_other_cabor_via_status_payload()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create([
            'nama' => 'Atlet Renang',
            'domisili_id' => KabKota::first()->id,
            'is_active' => true,
        ]);
        
        $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        $response = $this->actAs($adminRenang)
            ->postJson("/api/v1/orang/{$orang->id}/status", [
                'jenis_id' => $jenisPrestasi->id,
                'peran_id' => $peranAtlet->id,
                'cabor_id' => $caborPanahan->id, 
            ]);

        $response->assertStatus(403);
    }
    
    public function test_admin_pengprov_cannot_batch_update_to_other_cabor()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create([
            'nama' => 'Atlet Renang',
            'domisili_id' => KabKota::first()->id,
            'is_active' => true,
        ]);
        $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        $response = $this->actAs($adminRenang)
            ->postJson("/api/v1/orang/{$orang->id}/status/batch", [
                'items' => [
                    [
                        'jenis_id' => $jenisPrestasi->id,
                        'peran_id' => $peranAtlet->id,
                        'cabor_id' => $caborPanahan->id, 
                    ]
                ]
            ]);

        $response->assertStatus(403);
    }
    
    public function test_kepala_dinas_cannot_update_or_delete_but_can_read()
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();

        $kepala = $this->createAdmin('Kepala Dinas Kab/Kota', [
            'kab_kota_id' => $kabA->id,
        ]);

        $orang = Orang::create([
            'nama' => 'Orang Surabaya',
            'domisili_id' => $kabA->id,
            'is_active' => true,
        ]);

        $this->actAs($kepala)->getJson("/api/v1/orang/{$orang->id}")->assertOk();

        $this->actAs($kepala)->putJson("/api/v1/orang/{$orang->id}", [
            'nama' => 'Update by Kepala'
        ])->assertStatus(403);

        $this->actAs($kepala)->deleteJson("/api/v1/orang/{$orang->id}")->assertStatus(403);
    }
    public function test_admin_dispora_kab_kota_cannot_see_orang_from_other_kab_kota_in_list()
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();

        $adminSurabaya = $this->createAdmin('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $kabA->id,
        ]);

        Orang::create(['nama' => 'Orang Surabaya 1', 'domisili_id' => $kabA->id, 'is_active' => true]);
        Orang::create(['nama' => 'Orang Malang 1', 'domisili_id' => $kabB->id, 'is_active' => true]);

        $response = $this->actAs($adminSurabaya)->getJson('/api/v1/orang');

        $response->assertOk();
        $response->assertJsonFragment(['nama' => 'Orang Surabaya 1']);
        $response->assertJsonMissing(['nama' => 'Orang Malang 1']);
    }

    public function test_admin_dispora_kab_kota_can_crud_orang_in_own_kab_kota()
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();

        $adminSurabaya = $this->createAdmin('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $kabA->id,
        ]);

        // CREATE
        $response = $this->actAs($adminSurabaya)->postJson('/api/v1/orang', [
            'nama' => 'Orang Baru Surabaya',
            'domisili_id' => $kabA->id,
        ]);
        $response->assertStatus(201);
        $orangId = $response->json('id');

        // READ
        $this->actAs($adminSurabaya)->getJson("/api/v1/orang/{$orangId}")->assertOk();

        // UPDATE
        $this->actAs($adminSurabaya)->putJson("/api/v1/orang/{$orangId}", [
            'nama' => 'Orang Baru Surabaya Update',
            'domisili_id' => $kabA->id,
        ])->assertOk();

        // DELETE
        $this->actAs($adminSurabaya)->deleteJson("/api/v1/orang/{$orangId}")->assertOk();
    }

    public function test_admin_dispora_kab_kota_cannot_create_orang_for_other_kab_kota_via_payload()
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();

        $adminSurabaya = $this->createAdmin('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $kabA->id,
        ]);

        $response = $this->actAs($adminSurabaya)->postJson('/api/v1/orang', [
            'nama' => 'Hacked Create Malang',
            'domisili_id' => $kabB->id, // payload curang
        ]);

        // Wilayah di luar cakupan akun ditolak, bukan ditimpa diam-diam:
        // permintaan yang mencoba menembus cakupan harus benar-benar gagal.
        $response->assertStatus(403);
        $this->assertDatabaseMissing('orang', ['nama' => 'Hacked Create Malang']);

        // Wilayah sendiri tetap dapat disimpan.
        $sah = $this->actAs($adminSurabaya)->postJson('/api/v1/orang', [
            'nama' => 'Warga Surabaya Sah',
            'domisili_id' => $kabA->id,
        ]);
        $sah->assertStatus(201);
        $this->assertEquals($kabA->id, Orang::find($sah->json('id'))->domisili_id);
    }

    public function test_admin_dispora_kab_kota_cannot_update_orang_to_other_kab_kota_via_payload()
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();

        $adminSurabaya = $this->createAdmin('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $kabA->id,
        ]);

        $orang = Orang::create(['nama' => 'Asli Surabaya', 'domisili_id' => $kabA->id, 'is_active' => true]);

        $response = $this->actAs($adminSurabaya)->putJson("/api/v1/orang/{$orang->id}", [
            'nama' => 'Coba Pindah ke Malang',
            'domisili_id' => $kabB->id, // payload curang
        ]);

        $response->assertStatus(403);
        $orang->refresh();
        $this->assertEquals($kabA->id, $orang->domisili_id);
        $this->assertEquals('Asli Surabaya', $orang->nama);

        // Perubahan yang tetap berada di wilayah akun harus tetap berhasil.
        $this->actAs($adminSurabaya)->putJson("/api/v1/orang/{$orang->id}", [
            'nama' => 'Asli Surabaya Diperbarui',
            'domisili_id' => $kabA->id,
        ])->assertOk();
        $this->assertEquals('Asli Surabaya Diperbarui', $orang->refresh()->nama);
    }
    
    public function test_admin_pengprov_cannot_update_other_cabor_status()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create(['nama' => 'Atlet Panahan', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);
        
        $statusPanahan = $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborPanahan->id,
            'peran_id' => $peranAtlet->id,
        ]);

        $statusRenang = $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        // Coba edit status milik panahan
        $response = $this->actAs($adminRenang)
            ->putJson("/api/v1/orang/{$orang->id}/status/{$statusPanahan->id}", [
                'jenis_id' => $jenisPrestasi->id,
                'peran_id' => $peranAtlet->id,
                'cabor_id' => $caborPanahan->id,
            ]);

        $response->assertStatus(403);
    }

    public function test_admin_pengprov_cannot_delete_other_cabor_status()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create(['nama' => 'Atlet Ganda', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);
        
        $statusPanahan = $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborPanahan->id,
            'peran_id' => $peranAtlet->id,
        ]);

        $statusRenang = $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        // Coba hapus status panahan
        $response = $this->actAs($adminRenang)
            ->deleteJson("/api/v1/orang/{$orang->id}/status/{$statusPanahan->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('orang_status', ['id' => $statusPanahan->id]);
    }

    public function test_admin_pengprov_batch_retains_other_cabor_status()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create(['nama' => 'Atlet Ganda', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);
        
        $statusPanahan = $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborPanahan->id,
            'peran_id' => $peranAtlet->id,
        ]);

        $statusRenangLama = $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        // Admin Renang mengirim batch yang HANYA berisi status renang baru
        $response = $this->actAs($adminRenang)
            ->postJson("/api/v1/orang/{$orang->id}/status/batch", [
                'items' => [
                    [
                        'jenis_id' => $jenisPrestasi->id,
                        'peran_id' => $peranAtlet->id,
                        'cabor_id' => $caborRenang->id,
                        'is_active' => false, // status renang diubah
                    ]
                ]
            ]);

        $response->assertOk();

        // Verifikasi struktur dan isi respons batch (Hanya status yang sah yang dikembalikan)
        $responseData = $response->json('data');
        $this->assertCount(1, $responseData); // Hanya 1 status (Renang) yang dikembalikan
        $this->assertEquals($caborRenang->id, $responseData[0]['cabor_id']);
        
        // Memastikan ID status cabor lain (Panahan) TIDAK bocor di respons
        $returnedIds = array_column($responseData, 'id');
        $this->assertNotContains($statusPanahan->id, $returnedIds);

        // Status Panahan harus tetap ada dan tidak terhapus
        $this->assertDatabaseHas('orang_status', ['id' => $statusPanahan->id]);

        // Status Renang Lama harus terhapus, diganti yang baru
        $this->assertDatabaseMissing('orang_status', ['id' => $statusRenangLama->id]);
        $this->assertDatabaseHas('orang_status', [
            'orang_id' => $orang->id,
            'cabor_id' => $caborRenang->id,
            'is_active' => 0, // terbukti terupdate
        ]);
    }
    public function test_admin_pengprov_cannot_update_own_status_to_other_cabor_via_payload()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create(['nama' => 'Atlet Renang', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);
        
        $statusRenang = $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        // Coba edit status miliknya sendiri, TETAPI mengubahnya menjadi cabor lain
        $response = $this->actAs($adminRenang)
            ->putJson("/api/v1/orang/{$orang->id}/status/{$statusRenang->id}", [
                'jenis_id' => $jenisPrestasi->id,
                'peran_id' => $peranAtlet->id,
                'cabor_id' => $caborPanahan->id, // terlarang
            ]);

        $response->assertStatus(403);
    }

    public function test_filter_cabor_must_match_jenis_on_the_same_row()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $jenisPendidikan = Jenis::where('id', '!=', $jenisPrestasi->id)->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        // Admin Pendidikan & Renang
        $admin = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPendidikan->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create(['nama' => 'Atlet Mix', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);

        // Status A: Cocok Jenis, Beda Cabor
        $orang->statusList()->create([
            'jenis_id' => $jenisPendidikan->id,
            'cabor_id' => $caborPanahan->id,
            'peran_id' => $peranAtlet->id,
        ]);

        // Status B: Beda Jenis, Cocok Cabor
        $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        // Kombinasi Admin adalah (Pendidikan + Renang).
        // Karena tidak ada satupun BARIS yang memiliki KEDUANYA secara bersamaan, Admin harus 404 (tidak bisa melihat atlet ini).
        $this->actAs($admin)->getJson("/api/v1/orang/{$orang->id}")->assertStatus(404);
    }
    
    public function test_status_route_binding_is_scoped_to_orang()
    {
        $admin = $this->createAdmin('SuperAdmin');
        
        $orang1 = Orang::create(['nama' => 'Orang 1', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);
        $status1 = $orang1->statusList()->create([
            'jenis_id' => Jenis::first()->id,
            'peran_id' => Peran::first()->id,
        ]);

        $orang2 = Orang::create(['nama' => 'Orang 2', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);
        $status2 = $orang2->statusList()->create([
            'jenis_id' => Jenis::first()->id,
            'peran_id' => Peran::first()->id,
        ]);

        // Coba edit status2 melalui orang1
        $response = $this->actAs($admin)
            ->putJson("/api/v1/orang/{$orang1->id}/status/{$status2->id}", [
                'jenis_id' => Jenis::first()->id,
                'peran_id' => Peran::first()->id,
            ]);

        // Harus gagal (404 Not Found) karena status2 bukan milik orang1
        $response->assertStatus(404);
    }

    public function test_admin_pengprov_cannot_batch_mix_valid_and_invalid_cabor()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $peranAtlet = Peran::where('nama', 'Atlet')->firstOrFail();

        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $orang = Orang::create(['nama' => 'Atlet Renang', 'domisili_id' => KabKota::first()->id, 'is_active' => true]);
        
        $orang->statusList()->create([
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
            'peran_id' => $peranAtlet->id,
        ]);

        $response = $this->actAs($adminRenang)
            ->postJson("/api/v1/orang/{$orang->id}/status/batch", [
                'items' => [
                    [ // Valid
                        'jenis_id' => $jenisPrestasi->id,
                        'peran_id' => $peranAtlet->id,
                        'cabor_id' => $caborRenang->id,
                    ],
                    [ // Invalid (Panahan)
                        'jenis_id' => $jenisPrestasi->id,
                        'peran_id' => $peranAtlet->id,
                        'cabor_id' => $caborPanahan->id,
                    ]
                ]
            ]);

        // Karena satu terlarang, seluruh request harus ditolak
        $response->assertStatus(403);
        
        // Memastikan tidak ada yang tersimpan secara parsial
        $this->assertDatabaseMissing('orang_status', [
            'orang_id' => $orang->id,
            'cabor_id' => $caborPanahan->id,
        ]);
    }

    public function test_superadmin_can_access_all()
    {
        $admin = $this->createAdmin('SuperAdmin');
        
        $kabB = KabKota::skip(1)->firstOrFail();
        
        $orang = Orang::create(['nama' => 'Orang SuperAdmin', 'domisili_id' => $kabB->id, 'is_active' => true]);

        $this->actAs($admin)->getJson("/api/v1/orang/{$orang->id}")->assertOk();
        $this->actAs($admin)->putJson("/api/v1/orang/{$orang->id}", [
            'nama' => 'Orang SuperAdmin Updated',
        ])->assertOk();
        $this->actAs($admin)->deleteJson("/api/v1/orang/{$orang->id}")->assertOk();
    }
}
