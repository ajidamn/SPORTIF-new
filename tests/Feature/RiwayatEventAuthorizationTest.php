<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\RiwayatEvent;
use App\Models\Skala;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiwayatEventAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
    }

    protected function createAdmin(string $role, array $attributes = []): User
    {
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

    /**
     * Fixture dasar: dua wilayah, satu event, satu atlet per wilayah,
     * dan satu riwayat medali per atlet.
     */
    protected function fixture(): array
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skala = Skala::first();
        $cabor = Cabor::first();

        $eventDiA = Event::create([
            'nama' => 'Kejuaraan di Surabaya',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabA->id,
            'skala_id' => $skala->id,
            'penyelenggara' => 'Dispora Surabaya',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $eventDiB = Event::create([
            'nama' => 'Kejuaraan di Malang',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabB->id,
            'skala_id' => $skala->id,
            'penyelenggara' => 'Dispora Malang',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $orangA = Orang::create([
            'nama' => 'Atlet Surabaya',
            'domisili_id' => $kabA->id,
            'is_active' => true,
        ]);

        $orangB = Orang::create([
            'nama' => 'Atlet Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);

        $riwayatA = RiwayatEvent::create([
            'event_id' => $eventDiA->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangA->id,
            'medali' => 'perak',
            'prestasi' => 'Juara 2 Surabaya',
        ]);

        $riwayatB = RiwayatEvent::create([
            'event_id' => $eventDiB->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangB->id,
            'medali' => 'emas',
            'prestasi' => 'Juara 1 Malang',
        ]);

        // Atlet wilayah A yang mengikuti event di wilayah B.
        $riwayatAdiEventB = RiwayatEvent::create([
            'event_id' => $eventDiB->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangA->id,
            'medali' => 'perunggu',
            'prestasi' => 'Juara 3 di Malang',
        ]);

        return compact(
            'kabA', 'kabB', 'cabor', 'eventDiA', 'eventDiB',
            'orangA', 'orangB', 'riwayatA', 'riwayatB', 'riwayatAdiEventB'
        );
    }

    // ─────────────────────────────────────────────────────────────
    //  B-01 — kewenangan mutasi riwayat/medali
    // ─────────────────────────────────────────────────────────────

    public function test_admin_kab_kota_cannot_update_riwayat_of_other_region()
    {
        ['kabA' => $kabA, 'riwayatB' => $riwayatB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatB->id}", [
            'medali' => 'perunggu',
            'prestasi' => 'Diubah paksa',
        ]);

        $response->assertStatus(404);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatB->id,
            'medali' => 'emas',
            'prestasi' => 'Juara 1 Malang',
        ]);
    }

    public function test_admin_kab_kota_cannot_delete_riwayat_of_other_region()
    {
        ['kabA' => $kabA, 'riwayatB' => $riwayatB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->deleteJson("/api/v1/riwayat-event/{$riwayatB->id}");

        $response->assertStatus(404);

        $this->assertDatabaseHas('riwayat_event', ['id' => $riwayatB->id]);
    }

    public function test_admin_kab_kota_can_update_riwayat_of_own_region()
    {
        ['kabA' => $kabA, 'riwayatA' => $riwayatA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'medali' => 'emas',
            'prestasi' => 'Juara 1 Surabaya',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'medali' => 'emas',
        ]);
    }

    public function test_admin_kab_kota_can_update_own_athlete_riwayat_at_event_in_other_region()
    {
        ['kabA' => $kabA, 'riwayatAdiEventB' => $riwayat] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayat->id}", [
            'medali' => 'perak',
            'prestasi' => 'Juara 2 di Malang',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayat->id,
            'medali' => 'perak',
        ]);
    }

    public function test_admin_provinsi_can_update_riwayat_in_any_region()
    {
        ['riwayatB' => $riwayatB] = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $response = $this->actAs($adminProv)->putJson("/api/v1/riwayat-event/{$riwayatB->id}", [
            'medali' => 'perak',
            'prestasi' => 'Koreksi provinsi',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatB->id,
            'medali' => 'perak',
        ]);
    }

    public function test_admin_provinsi_can_delete_riwayat_in_any_region()
    {
        ['riwayatB' => $riwayatB] = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $response = $this->actAs($adminProv)->deleteJson("/api/v1/riwayat-event/{$riwayatB->id}");

        $response->assertStatus(200);

        $this->assertDatabaseMissing('riwayat_event', ['id' => $riwayatB->id]);
    }

    public function test_kepala_dinas_provinsi_cannot_mutate_riwayat()
    {
        ['riwayatB' => $riwayatB] = $this->fixture();

        $kepalaProv = $this->createAdmin('Kepala Dinas Provinsi', ['kab_kota_id' => null]);

        $this->actAs($kepalaProv)
            ->putJson("/api/v1/riwayat-event/{$riwayatB->id}", ['medali' => 'perunggu'])
            ->assertStatus(403);

        $this->actAs($kepalaProv)
            ->deleteJson("/api/v1/riwayat-event/{$riwayatB->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatB->id,
            'medali' => 'emas',
        ]);
    }

    public function test_kepala_dinas_kab_kota_cannot_mutate_riwayat_in_own_region()
    {
        ['kabA' => $kabA, 'riwayatA' => $riwayatA] = $this->fixture();

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($kepalaKab)
            ->putJson("/api/v1/riwayat-event/{$riwayatA->id}", ['medali' => 'emas'])
            ->assertStatus(403);

        $this->actAs($kepalaKab)
            ->deleteJson("/api/v1/riwayat-event/{$riwayatA->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'medali' => 'perak',
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    //  B-02 — pencarian orang untuk input riwayat
    // ─────────────────────────────────────────────────────────────

    public function test_cari_orang_does_not_return_orang_from_other_region()
    {
        ['kabA' => $kabA, 'orangA' => $orangA, 'orangB' => $orangB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        // Kata kunci "Atlet" cocok untuk kedua orang di dua wilayah berbeda.
        $response = $this->actAs($adminA)->getJson('/api/v1/cari-orang?q=Atlet');
        $response->assertStatus(200);

        $ids = collect($response->json())->pluck('id')->all();

        $this->assertContains($orangA->id, $ids, 'Admin wilayah sendiri harus tetap menemukan atletnya.');
        $this->assertNotContains($orangB->id, $ids, 'Pencarian tidak boleh membocorkan orang wilayah lain.');
    }

    public function test_cari_orang_by_nik_does_not_leak_other_region()
    {
        ['kabA' => $kabA, 'kabB' => $kabB] = $this->fixture();

        $orangBerNikB = Orang::create([
            'nama' => 'Pemilik NIK Malang',
            'nik' => '3573010101990001',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->getJson('/api/v1/cari-orang?q=3573010101990001');
        $response->assertStatus(200);

        $ids = collect($response->json())->pluck('id')->all();

        $this->assertNotContains($orangBerNikB->id, $ids, 'Pencarian NIK tidak boleh membocorkan orang wilayah lain.');
    }
}
