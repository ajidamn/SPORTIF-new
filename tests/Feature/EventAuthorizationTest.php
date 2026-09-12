<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Cabor;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\User;
use App\Models\Skala;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed');
    }

    protected function createAdmin($roleName, $attributes = [])
    {
        $user = User::factory()->create(array_merge([
            'name' => "Test $roleName",
            'email' => "test." . uniqid() . "@sportif.cloud",
            'is_active' => true,
            'google2fa_secret' => encrypt('dummy_secret_for_testing_123'),
        ], $attributes));
        
        $user->assignRole($roleName);
        return $user;
    }

    protected function actAs($user)
    {
        return $this->actingAs($user, 'sanctum')->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);
    }

    public function test_event_access_regression_by_cabor()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $caborRenang = Cabor::where('nama', 'Akuatik (Renang, Loncat Indah)')->firstOrFail();
        $caborPanahan = Cabor::where('nama', 'Panahan')->firstOrFail();
        $skalaNasional = Skala::where('nama', 'Nasional')->firstOrFail();

        // Admin Renang
        $adminRenang = $this->createAdmin('Admin Pengprov', [
            'jenis_id' => $jenisPrestasi->id,
            'cabor_id' => $caborRenang->id,
        ]);

        $eventRenang = Event::create([
            'nama' => 'Kejuaraan Renang',
            'jenis_id' => $jenisPrestasi->id,
            'kab_kota_id' => KabKota::first()->id,
            'skala_id' => $skalaNasional->id,
            'penyelenggara' => 'Pengprov Renang',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);
        $eventRenang->cabors()->attach($caborRenang->id);

        $eventPanahan = Event::create([
            'nama' => 'Kejuaraan Panahan',
            'jenis_id' => $jenisPrestasi->id,
            'kab_kota_id' => KabKota::first()->id,
            'skala_id' => $skalaNasional->id,
            'penyelenggara' => 'Pengprov Panahan',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);
        $eventPanahan->cabors()->attach($caborPanahan->id);

        // Admin Renang seharusnya BISA melihat event Renang
        $response1 = $this->actAs($adminRenang)->getJson("/api/v1/events/{$eventRenang->id}");
        $this->assertEquals(200, $response1->status(), $response1->content());

        // Admin Renang seharusnya TIDAK BISA melihat event Panahan (404 Not Found karena TenancyScope memfilter)
        $response2 = $this->actAs($adminRenang)->getJson("/api/v1/events/{$eventPanahan->id}");
        $response2->assertStatus(404);
    }

    public function test_kepala_dinas_cannot_mutate_medals()
    {
        $jenisPrestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skalaNasional = Skala::where('nama', 'Nasional')->firstOrFail();

        $kepalaDinas = $this->createAdmin('Kepala Dinas Provinsi', [
            'jenis_id' => $jenisPrestasi->id,
        ]);

        $event = Event::create([
            'nama' => 'Kejuaraan Test Medali',
            'jenis_id' => $jenisPrestasi->id,
            'skala_id' => $skalaNasional->id,
            'penyelenggara' => 'Pengprov Test',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $orang = \App\Models\Orang::create([
            'nama' => 'Test Orang Medali',
            'nik' => '1234567890123456',
            'is_active' => true,
        ]);

        // 1. Coba Tambah (POST /api/v1/orang/{orang}/riwayat)
        $payloadCreate = [
            'items' => [
                [
                    'event_id' => $event->id,
                    'medali' => 'emas',
                ]
            ]
        ];
        $resCreate = $this->actAs($kepalaDinas)->postJson("/api/v1/orang/{$orang->id}/riwayat", $payloadCreate);
        $this->assertTrue(in_array($resCreate->status(), [403, 404]), "Expected 403 or 404, got " . $resCreate->status());

        // Buat data riwayat event secara manual untuk diuji update & delete
        $riwayat = \App\Models\RiwayatEvent::create([
            'orang_id' => $orang->id,
            'event_id' => $event->id,
            'medali' => 'perak'
        ]);

        // 2. Coba Update (PUT /api/v1/riwayat-event/{riwayatEvent})
        $resUpdate = $this->actAs($kepalaDinas)->putJson("/api/v1/riwayat-event/{$riwayat->id}", [
            'medali' => 'emas'
        ]);
        $resUpdate->assertStatus(403);

        // 3. Coba Delete (DELETE /api/v1/riwayat-event/{riwayatEvent})
        $resDelete = $this->actAs($kepalaDinas)->deleteJson("/api/v1/riwayat-event/{$riwayat->id}");
        $resDelete->assertStatus(403);

        // Pastikan database utuh
        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayat->id,
            'medali' => 'perak'
        ]);
    }
}
