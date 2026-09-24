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

    /**
     * Menjadikan akun sebagai pembuat (pengelola sah) event.
     *
     * Sejak keputusan UAT 24 September 2026, menulis keikutsertaan memerlukan
     * hak kelola EVENT (pembuat yang masih memegang cakupannya, atau
     * SuperAdmin) selain kewenangan atas orangnya. Tes yang tujuannya aturan
     * lain (kontingen, perpindahan, kewenangan orang) memakai aktor yang
     * memang mengelola event-nya.
     */
    protected function kelolaOleh(Event $event, User $user): Event
    {
        $event->forceFill(['created_by' => $user->id])->save();

        return $event;
    }

    /**
     * Aktor tes kontingen/perpindahan dijadikan pengelola event fixture
     * (Surabaya dan Malang), supaya penolakan yang diuji benar-benar berasal
     * dari aturan kontingen/perpindahan, bukan dari ketiadaan hak kelola event.
     */
    protected function kelolaEventFixture(User $user): void
    {
        Event::withoutGlobalScope('tenancy')
            ->whereIn('nama', ['Kejuaraan di Surabaya', 'Kejuaraan di Malang'])
            ->update(['created_by' => $user->id]);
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
        $skalaDaerah = Skala::where('nama', 'Daerah')->firstOrFail();
        $skalaNasional = Skala::where('nama', 'Nasional')->firstOrFail();
        $cabor = Cabor::first();

        $eventDiA = Event::create([
            'nama' => 'Kejuaraan di Surabaya',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabA->id,
            'skala_id' => $skalaDaerah->id,
            'penyelenggara' => 'Dispora Surabaya',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        // Event skala Daerah di wilayah lain. Karena atlet wilayah A ikut di
        // sini (riwayatAdiEventB), event ini TERLIHAT oleh akun kab/kota A,
        // tetapi tidak dikelolanya.
        $eventDiB = Event::create([
            'nama' => 'Kejuaraan di Malang',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabB->id,
            'skala_id' => $skalaDaerah->id,
            'penyelenggara' => 'Dispora Malang',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        // Event skala Nasional di wilayah lain tanpa peserta wilayah A: sejak
        // UAT 24 September 2026 skala tidak lagi membukanya otomatis untuk
        // akun kab/kota A.
        $eventLuarTerbuka = Event::create([
            'nama' => 'Kejurnas di Malang',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabB->id,
            'skala_id' => $skalaNasional->id,
            'penyelenggara' => 'Panitia Nasional',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $orangA = Orang::create([
            'nama' => 'Atlet Surabaya',
            'domisili_id' => $kabA->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($orangA);

        $orangB = Orang::create([
            'nama' => 'Atlet Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($orangB);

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
            'kabA', 'kabB', 'cabor', 'eventDiA', 'eventDiB', 'eventLuarTerbuka',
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
        ['kabA' => $kabA, 'riwayatA' => $riwayatA, 'eventDiA' => $eventDiA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaOleh($eventDiA, $adminA);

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

    /**
     * Aturan lama ("kewenangan riwayat mengikuti orangnya saja") diganti
     * keputusan UAT 24 September 2026: hak atas atlet tidak otomatis memberi
     * hak mengubah hasil event yang tidak dikelola akun.
     */
    public function test_admin_kab_kota_tidak_dapat_mengubah_hasil_atlet_sendiri_pada_event_yang_tidak_dikelola()
    {
        ['kabA' => $kabA, 'riwayatAdiEventB' => $riwayat] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayat->id}", [
            'medali' => 'perak',
            'prestasi' => 'Juara 2 di Malang',
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayat->id,
            'medali' => 'perunggu',
            'prestasi' => 'Juara 3 di Malang',
        ]);
    }

    /**
     * Cakupan lintas wilayah Admin Dispora Provinsi tidak berarti hak kelola
     * event: hasil pada event yang tidak dikelolanya ditolak (keputusan UAT
     * 24 September 2026). Yang tetap boleh hanyalah koreksi kontingen.
     */
    public function test_admin_provinsi_bukan_pengelola_tidak_dapat_mengubah_hasil()
    {
        ['riwayatB' => $riwayatB] = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $response = $this->actAs($adminProv)->putJson("/api/v1/riwayat-event/{$riwayatB->id}", [
            'medali' => 'perak',
            'prestasi' => 'Koreksi provinsi',
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatB->id,
            'medali' => 'emas',
            'prestasi' => 'Juara 1 Malang',
        ]);
    }

    public function test_admin_provinsi_pengelola_event_dapat_mengubah_dan_menghapus_hasil()
    {
        ['riwayatB' => $riwayatB, 'eventDiB' => $eventDiB] = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $this->kelolaOleh($eventDiB, $adminProv);

        $this->actAs($adminProv)->putJson("/api/v1/riwayat-event/{$riwayatB->id}", [
            'medali' => 'perak',
        ])->assertStatus(200);
        $this->assertDatabaseHas('riwayat_event', ['id' => $riwayatB->id, 'medali' => 'perak']);

        $this->actAs($adminProv)->deleteJson("/api/v1/riwayat-event/{$riwayatB->id}")->assertStatus(200);
        $this->assertDatabaseMissing('riwayat_event', ['id' => $riwayatB->id]);
    }

    public function test_admin_provinsi_bukan_pengelola_tidak_dapat_menghapus_riwayat()
    {
        ['riwayatB' => $riwayatB] = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $this->actAs($adminProv)->deleteJson("/api/v1/riwayat-event/{$riwayatB->id}")->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', ['id' => $riwayatB->id]);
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

        // Respons pencarian kini berbentuk {data, total, page, limit, lagi}.
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($orangA->id, $ids, 'Admin wilayah sendiri harus tetap menemukan atletnya.');
        $this->assertNotContains($orangB->id, $ids, 'Pencarian tidak boleh membocorkan orang wilayah lain.');
    }

    /**
     * Pencarian berdasarkan NIK sudah dihapus seluruhnya: kolom itu tersimpan
     * terenkripsi sehingga LIKE tidak pernah cocok, dan menyertakannya berarti
     * mengirim NIK ke klien. Tes ini menjaga keduanya — tidak bocor lintas
     * wilayah, dan NIK tidak pernah ikut pada payload.
     */
    public function test_cari_orang_tidak_pernah_memakai_atau_mengirim_nik()
    {
        ['kabA' => $kabA, 'kabB' => $kabB] = $this->fixture();

        $orangBerNikB = Orang::create([
            'nama' => 'Pemilik NIK Malang',
            'nik' => '3573010101990001',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($orangBerNikB);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->getJson('/api/v1/cari-orang?q=3573010101990001');
        $response->assertStatus(200);

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertNotContains($orangBerNikB->id, $ids, 'Pencarian NIK tidak boleh membocorkan orang wilayah lain.');
        $response->assertDontSee('3573010101990001', false);

        // Hasil untuk wilayah sendiri pun tidak pernah memuat kunci NIK.
        $milikSendiri = $this->actAs($adminA)->getJson('/api/v1/cari-orang?q=Atlet');
        foreach ($milikSendiri->json('data') as $baris) {
            $this->assertArrayNotHasKey('nik', $baris);
            $this->assertArrayHasKey('sportif_id', $baris);
            $this->assertArrayHasKey('wilayah', $baris);
        }
    }

    // ─────────────────────────────────────────────────────────────
    //  B-09 — kewenangan atas Event tujuan
    // ─────────────────────────────────────────────────────────────

    public function test_create_riwayat_with_inaccessible_event_is_rejected()
    {
        ['kabA' => $kabA, 'orangA' => $orangA, 'eventDiB' => $eventDiB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiB->id, 'medali' => 'emas', 'prestasi' => 'Titipan terlarang'],
            ],
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Titipan terlarang']);
    }

    /**
     * Skala Nasional tidak lagi membuka event wilayah lain secara otomatis,
     * dan hak atas atlet tidak memberi hak menulis ke event yang tidak
     * dikelola (keputusan UAT 24 September 2026).
     */
    public function test_event_nasional_wilayah_lain_tidak_dapat_dipakai_menambah_riwayat()
    {
        ['kabA' => $kabA, 'orangA' => $orangA, 'eventLuarTerbuka' => $event] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $event->id, 'medali' => 'emas', 'prestasi' => 'Juara 1 Kejurnas'],
            ],
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Juara 1 Kejurnas']);
    }

    public function test_create_riwayat_pada_event_yang_dikelola_berhasil()
    {
        ['kabA' => $kabA, 'orangA' => $orangA, 'eventDiA' => $eventDiA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaOleh($eventDiA, $adminA);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiA->id, 'medali' => 'emas', 'prestasi' => 'Juara 1 event sendiri'],
            ],
        ])->assertStatus(201);

        $this->assertDatabaseHas('riwayat_event', [
            'orang_id' => $orangA->id,
            'event_id' => $eventDiA->id,
            'prestasi' => 'Juara 1 event sendiri',
        ]);
    }

    public function test_create_multi_item_with_one_forbidden_event_saves_nothing()
    {
        [
            'kabA' => $kabA,
            'orangA' => $orangA,
            'eventDiA' => $eventSah,
            'eventDiB' => $eventTerlarang,
        ] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaOleh($eventSah, $adminA);

        $response = $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventSah->id, 'medali' => 'emas', 'prestasi' => 'Item sah campuran'],
                ['event_id' => $eventTerlarang->id, 'medali' => 'perak', 'prestasi' => 'Item terlarang campuran'],
            ],
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Item sah campuran']);
        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Item terlarang campuran']);
    }

    public function test_update_moving_riwayat_to_inaccessible_event_is_rejected()
    {
        [
            'kabA' => $kabA,
            'riwayatA' => $riwayatA,
            'eventDiA' => $eventDiA,
            'eventDiB' => $eventDiB,
        ] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        // Event asal dikelola, event tujuan tidak: perpindahan tetap ditolak.
        $this->kelolaOleh($eventDiA, $adminA);

        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'event_id' => $eventDiB->id,
            'medali' => 'emas',
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'event_id' => $eventDiA->id,
            'medali' => 'perak',
        ]);
    }

    /** Perpindahan riwayat sah bila akun mengelola event asal DAN tujuan. */
    public function test_update_moving_riwayat_to_accessible_event_succeeds()
    {
        [
            'kabA' => $kabA,
            'riwayatA' => $riwayatA,
            'eventDiA' => $eventDiA,
        ] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaOleh($eventDiA, $adminA);
        $event = $this->kelolaOleh(Event::create([
            'nama' => 'Kejuaraan kedua Surabaya',
            'jenis_id' => $eventDiA->jenis_id,
            'kab_kota_id' => $kabA->id,
            'skala_id' => $eventDiA->skala_id,
            'penyelenggara' => 'Dispora Surabaya',
        ]), $adminA);

        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'event_id' => $event->id,
            'medali' => 'emas',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'event_id' => $event->id,
            'medali' => 'emas',
        ]);
    }

    public function test_update_without_event_id_keeps_existing_event()
    {
        [
            'kabA' => $kabA,
            'riwayatAdiEventB' => $riwayat,
            'eventDiB' => $eventDiB,
        ] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaOleh($eventDiB, $adminA);

        // Tanpa perpindahan event, edit medali oleh pengelola event atas
        // peserta dalam cakupannya tetap sah.
        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayat->id}", [
            'medali' => 'emas',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayat->id,
            'event_id' => $eventDiB->id,
            'medali' => 'emas',
        ]);
    }

    /** Pengelola event di provinsi tetap dapat menambah peserta wilayah mana pun. */
    public function test_admin_provinsi_can_create_riwayat_for_event_in_any_region()
    {
        ['orangB' => $orangB, 'eventDiB' => $eventDiB] = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $this->kelolaOleh($eventDiB, $adminProv);

        $response = $this->actAs($adminProv)->postJson("/api/v1/orang/{$orangB->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiB->id, 'medali' => 'emas', 'prestasi' => 'Input provinsi'],
            ],
        ]);

        $response->assertStatus(201);

        $this->assertDatabaseHas('riwayat_event', [
            'orang_id' => $orangB->id,
            'event_id' => $eventDiB->id,
            'prestasi' => 'Input provinsi',
        ]);
    }

    public function test_kepala_dinas_kab_kota_cannot_create_riwayat()
    {
        [
            'kabA' => $kabA,
            'orangA' => $orangA,
            'eventDiA' => $eventDiA,
        ] = $this->fixture();

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($kepalaKab)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiA->id, 'medali' => 'emas', 'prestasi' => 'Input kepala dinas'],
            ],
        ]);

        $response->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Input kepala dinas']);
    }

    // ─────────────────────────────────────────────────────────────
    //  B-15 — kewenangan atas kontingen yang diwakili
    // ─────────────────────────────────────────────────────────────

    public function test_create_with_own_kontingen_is_accepted()
    {
        ['kabA' => $kabA, 'orangA' => $orangA, 'eventDiA' => $eventDiA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiA->id, 'kab_kota_id' => $kabA->id, 'medali' => 'emas', 'prestasi' => 'Kontingen sendiri'],
            ],
        ])->assertStatus(201);

        $this->assertDatabaseHas('riwayat_event', [
            'prestasi' => 'Kontingen sendiri',
            'kab_kota_id' => $kabA->id,
        ]);
    }

    public function test_create_without_kontingen_defaults_to_account_region()
    {
        ['kabA' => $kabA, 'orangA' => $orangA, 'eventDiA' => $eventDiA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiA->id, 'medali' => 'perak', 'prestasi' => 'Tanpa kontingen dikirim'],
            ],
        ])->assertStatus(201);

        $this->assertDatabaseHas('riwayat_event', [
            'prestasi' => 'Tanpa kontingen dikirim',
            'kab_kota_id' => $kabA->id,
        ]);
    }

    public function test_create_with_other_region_kontingen_is_rejected()
    {
        [
            'kabA' => $kabA,
            'kabB' => $kabB,
            'orangA' => $orangA,
            'eventDiA' => $eventDiA,
        ] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiA->id, 'kab_kota_id' => $kabB->id, 'medali' => 'emas', 'prestasi' => 'Kontingen wilayah lain'],
            ],
        ])->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Kontingen wilayah lain']);
    }

    public function test_create_multi_item_with_one_forbidden_kontingen_saves_nothing()
    {
        [
            'kabA' => $kabA,
            'kabB' => $kabB,
            'orangA' => $orangA,
            'eventDiA' => $eventDiA,
        ] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [
                ['event_id' => $eventDiA->id, 'kab_kota_id' => $kabA->id, 'medali' => 'emas', 'prestasi' => 'Campuran kontingen sah'],
                ['event_id' => $eventDiA->id, 'kab_kota_id' => $kabB->id, 'medali' => 'perak', 'prestasi' => 'Campuran kontingen terlarang'],
            ],
        ])->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Campuran kontingen sah']);
        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Campuran kontingen terlarang']);
    }

    public function test_update_kontingen_to_other_region_is_rejected()
    {
        ['kabA' => $kabA, 'kabB' => $kabB, 'riwayatA' => $riwayatA] = $this->fixture();

        $riwayatA->forceFill(['kab_kota_id' => $kabA->id])->save();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'kab_kota_id' => $kabB->id,
            'medali' => 'emas',
        ])->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'kab_kota_id' => $kabA->id,
            'medali' => 'perak',
        ]);
    }

    public function test_update_clearing_kontingen_to_null_is_rejected()
    {
        ['kabA' => $kabA, 'riwayatA' => $riwayatA] = $this->fixture();

        $riwayatA->forceFill(['kab_kota_id' => $kabA->id])->save();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'kab_kota_id' => null,
            'medali' => 'emas',
        ])->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'kab_kota_id' => $kabA->id,
            'medali' => 'perak',
        ]);
    }

    public function test_kab_kota_admin_cannot_take_over_other_contingent_record()
    {
        ['kabA' => $kabA, 'kabB' => $kabB, 'riwayatA' => $riwayatA] = $this->fixture();

        // Riwayat milik peserta wilayah A, tetapi tercatat mewakili kontingen B.
        $riwayatA->forceFill(['kab_kota_id' => $kabB->id])->save();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'kab_kota_id' => $kabA->id,
        ])->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'kab_kota_id' => $kabB->id,
        ]);
    }

    public function test_update_without_kontingen_field_keeps_stored_value()
    {
        ['kabA' => $kabA, 'kabB' => $kabB, 'riwayatA' => $riwayatA] = $this->fixture();

        // Kontingen wilayah lain pada riwayat peserta wilayah A: edit medali
        // tetap sah dan tidak boleh menimpa kontingen lama.
        $riwayatA->forceFill(['kab_kota_id' => $kabB->id])->save();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'medali' => 'emas',
        ])->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'kab_kota_id' => $kabB->id,
            'medali' => 'emas',
        ]);
    }

    public function test_resending_same_kontingen_is_not_a_change()
    {
        ['kabA' => $kabA, 'riwayatA' => $riwayatA] = $this->fixture();

        $riwayatA->forceFill(['kab_kota_id' => $kabA->id])->save();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'kab_kota_id' => $kabA->id,
            'medali' => 'emas',
        ])->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'kab_kota_id' => $kabA->id,
            'medali' => 'emas',
        ]);
    }

    public function test_admin_provinsi_can_correct_kontingen_across_regions()
    {
        ['kabB' => $kabB, 'riwayatA' => $riwayatA, 'kabA' => $kabA] = $this->fixture();

        $riwayatA->forceFill(['kab_kota_id' => $kabA->id])->save();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $this->actAs($adminProv)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'kab_kota_id' => $kabB->id,
        ])->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'kab_kota_id' => $kabB->id,
        ]);
    }

    public function test_kepala_dinas_cannot_change_kontingen()
    {
        ['kabA' => $kabA, 'riwayatA' => $riwayatA] = $this->fixture();

        $riwayatA->forceFill(['kab_kota_id' => $kabA->id])->save();

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($kepalaKab)->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
            'kab_kota_id' => $kabA->id,
            'medali' => 'emas',
        ])->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'medali' => 'perak',
        ]);
    }

    public function test_soft_deleted_event_is_rejected_as_new_target()
    {
        [
            'kabA' => $kabA,
            'orangA' => $orangA,
            'riwayatA' => $riwayatA,
            'eventDiA' => $eventDiA,
            'eventLuarTerbuka' => $eventTerhapus,
        ] = $this->fixture();

        // Event yang sebenarnya terjangkau akun, lalu dihapus (soft delete).
        $eventTerhapus->delete();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        $this->actAs($adminA)
            ->putJson("/api/v1/riwayat-event/{$riwayatA->id}", [
                'event_id' => $eventTerhapus->id,
                'medali' => 'emas',
            ])
            ->assertStatus(403);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'event_id' => $eventDiA->id,
            'medali' => 'perak',
        ]);

        $this->actAs($adminA)
            ->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
                'items' => [
                    ['event_id' => $eventTerhapus->id, 'medali' => 'emas', 'prestasi' => 'Tujuan terhapus'],
                ],
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Tujuan terhapus']);
    }

    public function test_resending_same_event_id_is_not_treated_as_move()
    {
        [
            'kabA' => $kabA,
            'riwayatAdiEventB' => $riwayat,
            'eventDiB' => $eventDiB,
        ] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $this->kelolaEventFixture($adminA);

        // UI mengirim ulang event_id yang sama; riwayat tidak berpindah ke
        // mana pun, jadi pemeriksaan event tujuan tidak berlaku.
        $response = $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$riwayat->id}", [
            'event_id' => $eventDiB->id,
            'medali' => 'emas',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayat->id,
            'event_id' => $eventDiB->id,
            'medali' => 'emas',
        ]);
    }
}
