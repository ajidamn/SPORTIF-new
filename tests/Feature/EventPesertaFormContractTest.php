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
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * B-16 — form peserta harus memakai endpoint create yang benar-benar ada,
 * yaitu endpoint riwayat milik Orang yang sudah memiliki pemeriksaan
 * kepemilikan peserta, akses event, kontingen, readonly, dan audit.
 */
class EventPesertaFormContractTest extends TestCase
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

    protected function viewSource(): string
    {
        return file_get_contents(resource_path('views/admin/event-peserta.blade.php'));
    }

    protected function fixture(): array
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skala = Skala::where('nama', 'Daerah')->firstOrFail();
        $cabor = Cabor::first();

        $event = Event::create([
            'nama' => 'Kejuaraan Kontrak Form',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabA->id,
            'skala_id' => $skala->id,
            'penyelenggara' => 'Dispora Surabaya',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);
        $event->cabors()->attach($cabor->id);

        $orangA = Orang::create([
            'nama' => 'Atlet Surabaya',
            'domisili_id' => $kabA->id,
            'is_active' => true,
        ]);

        return compact('kabA', 'kabB', 'jenis', 'skala', 'cabor', 'event', 'orangA');
    }

    // ── Kontrak URL form ────────────────────────────────────────

    public function test_form_tidak_lagi_memakai_endpoint_batch_yang_tidak_ada()
    {
        $this->assertStringNotContainsString('riwayat/batch', $this->viewSource());
    }

    public function test_endpoint_yang_dipakai_form_terdaftar_di_router()
    {
        $source = $this->viewSource();

        // URL create dan update yang benar-benar dipanggil form.
        $this->assertStringContainsString('/api/v1/orang/${orangId}/riwayat', $source);
        $this->assertStringContainsString('/api/v1/riwayat-event/${id}', $source);

        $terdaftar = collect(Route::getRoutes())->map(fn ($r) => $r->methods()[0] . ' ' . $r->uri());

        $this->assertTrue($terdaftar->contains('POST api/v1/orang/{orang}/riwayat'));
        $this->assertTrue($terdaftar->contains('PUT api/v1/riwayat-event/{riwayatEvent}'));
        $this->assertFalse(
            $terdaftar->contains(fn ($uri) => str_contains($uri, 'riwayat/batch')),
            'Tidak ada endpoint riwayat/batch; form tidak boleh menargetkannya.'
        );
    }

    // ── Kontrak payload form ────────────────────────────────────

    public function test_payload_form_create_berhasil_untuk_data_sah()
    {
        ['kabA' => $kabA, 'event' => $event, 'cabor' => $cabor, 'orangA' => $orangA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        // Bentuk body persis seperti yang dikirim savePeserta().
        $response = $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [[
                'event_id' => $event->id,
                'cabor_id' => $cabor->id,
                'kategori' => '-60kg',
                'prestasi' => 'Juara 1',
                'medali' => 'emas',
                'tanggal' => now()->toDateString(),
                'kab_kota_id' => $kabA->id,
            ]],
        ]);

        $response->assertStatus(201);

        $this->assertDatabaseHas('riwayat_event', [
            'orang_id' => $orangA->id,
            'event_id' => $event->id,
            'kab_kota_id' => $kabA->id,
            'medali' => 'emas',
        ]);
    }

    public function test_payload_form_create_tanpa_kontingen_memakai_wilayah_akun()
    {
        ['kabA' => $kabA, 'event' => $event, 'cabor' => $cabor, 'orangA' => $orangA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        // Form menghilangkan kab_kota_id saat pilihan kosong.
        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [[
                'event_id' => $event->id,
                'cabor_id' => $cabor->id,
                'medali' => 'perak',
                'prestasi' => 'Juara 2 tanpa kontingen dikirim',
            ]],
        ])->assertStatus(201);

        $this->assertDatabaseHas('riwayat_event', [
            'prestasi' => 'Juara 2 tanpa kontingen dikirim',
            'kab_kota_id' => $kabA->id,
        ]);
    }

    public function test_payload_form_create_dengan_peserta_luar_wilayah_ditolak()
    {
        ['kabB' => $kabB, 'event' => $event, 'cabor' => $cabor, 'kabA' => $kabA] = $this->fixture();

        $orangB = Orang::create([
            'nama' => 'Atlet Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangB->id}/riwayat", [
            'items' => [[
                'event_id' => $event->id,
                'cabor_id' => $cabor->id,
                'medali' => 'emas',
                'prestasi' => 'Peserta luar wilayah',
            ]],
        ])->assertStatus(404);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Peserta luar wilayah']);
    }

    public function test_edit_medali_riwayat_historis_mempertahankan_kontingen_lama()
    {
        [
            'kabA' => $kabA,
            'kabB' => $kabB,
            'event' => $event,
            'cabor' => $cabor,
            'orangA' => $orangA,
        ] = $this->fixture();

        // Riwayat peserta wilayah A yang tercatat mewakili kontingen B.
        $riwayat = RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangA->id,
            'kab_kota_id' => $kabB->id,
            'medali' => 'perak',
            'prestasi' => 'Historis kontingen B',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        // Form mengunci kontingen historis: payload tidak memuat kab_kota_id.
        $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayat->id}", [
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'medali' => 'emas',
            'prestasi' => 'Historis kontingen B',
        ])->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayat->id,
            'kab_kota_id' => $kabB->id,
            'medali' => 'emas',
        ]);
    }

    // ── Tampilan halaman peserta ────────────────────────────────

    public function test_kepala_dinas_tidak_melihat_kontrol_mutasi_pada_halaman_peserta()
    {
        ['kabA' => $kabA, 'event' => $event] = $this->fixture();

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($kepalaKab)->get("/admin/events/{$event->id}/peserta");
        $response->assertStatus(200);

        // Tombol mutasi tidak dirender untuk role read-only.
        $response->assertDontSee('Tambah Peserta');
        // Ekspor tetap tersedia untuk role read-only.
        $response->assertSee('Export');
    }

    public function test_admin_kab_kota_melihat_kontrol_dan_arahan_kontingen()
    {
        ['kabA' => $kabA, 'event' => $event] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        // Halaman peserta hanya dapat dimutasi oleh pembuat event atau
        // SuperAdmin (Event::isEditableBy) — perilaku yang sudah ada.
        $event->forceFill(['created_by' => $adminA->id])->save();

        $response = $this->actAs($adminA)->get("/admin/events/{$event->id}/peserta");
        $response->assertStatus(200);

        $response->assertSee('Tambah Peserta');
        // Wilayah akun tersedia bagi script pembatas dropdown.
        $response->assertSee("const wilayahAkun = {$kabA->id};", false);
        // Arahan koreksi lewat aduan tersedia pada form.
        $response->assertSee('ajukan aduan kepada Admin Dispora Provinsi', false);
    }
}
