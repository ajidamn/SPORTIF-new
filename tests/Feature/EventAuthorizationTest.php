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
}
