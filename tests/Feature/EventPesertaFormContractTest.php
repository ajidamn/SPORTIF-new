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
        $this->statusDomainUji($orangA);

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
        // Menulis peserta memerlukan hak kelola event (keputusan UAT 24 Sep 2026).
        $event->forceFill(['created_by' => $adminA->id])->save();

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
        $event->forceFill(['created_by' => $adminA->id])->save();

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
        $this->statusDomainUji($orangB);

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
        $event->forceFill(['created_by' => $adminA->id])->save();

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
        $event->forceFill(['created_by' => $adminA->id])->save();

        $response = $this->actAs($adminA)->get("/admin/events/{$event->id}/peserta");
        $response->assertStatus(200);

        $response->assertSee('Tambah Peserta');
        // Wilayah akun tersedia bagi script pembatas dropdown.
        $response->assertSee("const wilayahAkun = {$kabA->id};", false);
        // Arahan koreksi lewat aduan tersedia pada form.
        $response->assertSee('ajukan aduan kepada Admin Dispora Provinsi', false);
    }

    // ── Hak kelola peserta mengikuti hak kelola event ───────────
    //
    // Keputusan UAT 24 September 2026 menggantikan aturan B-18 lama
    // ("kontrol peserta terpisah dari hak master Event"): akun yang boleh
    // melihat event tetapi bukan pengelolanya mendapat tampilan baca saja, dan
    // backend menolak penambahan peserta darinya.

    public function test_admin_bukan_pembuat_event_mendapat_tampilan_baca_saja()
    {
        ['kabA' => $kabA, 'event' => $event] = $this->fixture();

        $pembuatLain = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $event->forceFill(['created_by' => $pembuatLain->id])->save();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->get("/admin/events/{$event->id}/peserta");
        $response->assertStatus(200);

        $response->assertDontSee('Tambah Peserta');
        $response->assertSee('bannerBacaSaja', false);
        $response->assertSee('const BOLEH_KELOLA_EVENT = false;', false);
    }

    public function test_admin_bukan_pembuat_event_tidak_dapat_menambah_peserta_wilayahnya()
    {
        ['kabA' => $kabA, 'event' => $event, 'cabor' => $cabor, 'orangA' => $orangA] = $this->fixture();

        $pembuatLain = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $event->forceFill(['created_by' => $pembuatLain->id])->save();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [[
                'event_id' => $event->id,
                'cabor_id' => $cabor->id,
                'medali' => 'emas',
                'prestasi' => 'Ditambah admin bukan pembuat event',
            ]],
        ])->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', [
            'prestasi' => 'Ditambah admin bukan pembuat event',
        ]);
    }

    public function test_admin_tidak_dapat_membuka_halaman_peserta_event_di_luar_jangkauan()
    {
        ['kabA' => $kabA, 'kabB' => $kabB] = $this->fixture();

        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skala = Skala::where('nama', 'Daerah')->firstOrFail();

        $eventDiB = Event::create([
            'nama' => 'Kejuaraan Daerah Malang',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabB->id,
            'skala_id' => $skala->id,
            'penyelenggara' => 'Dispora Malang',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        // Event di luar jangkauan tetap tersaring TenancyScope.
        $this->actAs($adminA)
            ->get("/admin/events/{$eventDiB->id}/peserta")
            ->assertStatus(404);
    }

    public function test_riwayat_peserta_lintas_domisili_menampilkan_nama_tanpa_identitas_sensitif()
    {
        ['kabA' => $kabA, 'kabB' => $kabB, 'event' => $event, 'cabor' => $cabor] = $this->fixture();

        $orangB = Orang::create([
            'nama' => 'Atlet Malang',
            'nik' => '3573010101990009',
            'telp' => '081234567890',
            'alamat' => 'Jalan Rahasia 1',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($orangB);

        $riwayatB = RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangB->id,
            'kab_kota_id' => $kabB->id,
            'medali' => 'emas',
            'prestasi' => 'Peserta wilayah lain',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $response = $this->actAs($adminA)->getJson("/api/v1/events/{$event->id}/riwayat");
        $baris = collect($response->json())->firstWhere('id', $riwayatB->id);

        $this->assertNotNull($baris, 'Baris riwayat event tetap terlihat pada daftar event.');
        // Nama peserta lintas domisili ditampilkan…
        $this->assertEquals('Atlet Malang', $baris['peserta']['nama']);
        // …tetapi identitas sensitif tidak pernah ikut terkirim.
        $isi = $response->content();
        $this->assertStringNotContainsString('3573010101990009', $isi);
        $this->assertStringNotContainsString('081234567890', $isi);
        $this->assertStringNotContainsString('Jalan Rahasia 1', $isi);
        $this->assertArrayNotHasKey('orang', $baris);
        // Hak edit/hapus tetap tertutup untuk peserta lintas domisili.
        $this->assertFalse($baris['dapat_dikelola']);
        // Kontingen sudah terisi wilayah lain → tidak boleh diajukan koreksi.
        $this->assertFalse($baris['dapat_diajukan_koreksi']);

        // Backend tetap menjadi penentu: mutasi langsung tetap ditolak.
        $this->actAs($adminA)
            ->putJson("/api/v1/riwayat-event/{$riwayatB->id}", ['medali' => 'perak'])
            ->assertStatus(404);

        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatB->id,
            'medali' => 'emas',
        ]);
    }

    /**
     * Sumber jaminan mutasi riwayat adalah middleware `readonly`
     * (routes/api.php: POST orang/{orang}/riwayat serta grup PUT/DELETE
     * riwayat-event) yang memblokir setiap role berawalan Kepala/Ketua.
     * Proyek ini tidak memakai permission Spatie, hanya role, sehingga kondisi
     * UI memakai aturan yang sama persis — dan berlaku untuk role eksekutif
     * mana pun, bukan hanya Kepala Dinas.
     */
    public function test_role_eksekutif_lain_tanpa_hak_mutasi_juga_tidak_mendapat_kontrol()
    {
        ['kabA' => $kabA, 'event' => $event, 'cabor' => $cabor, 'orangA' => $orangA] = $this->fixture();

        $ketuaKoni = $this->createAdmin('Ketua Koni Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($ketuaKoni)
            ->get("/admin/events/{$event->id}/peserta")
            ->assertStatus(200)
            ->assertDontSee('Tambah Peserta');

        // Backend tetap penentu: mutasi ditolak walau UI dilewati.
        $this->actAs($ketuaKoni)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [[
                'event_id' => $event->id,
                'cabor_id' => $cabor->id,
                'medali' => 'emas',
                'prestasi' => 'Percobaan role eksekutif',
            ]],
        ])->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', ['prestasi' => 'Percobaan role eksekutif']);
    }

    /**
     * Keputusan UAT 24 September 2026: skala Nasional/Provinsi tidak lagi
     * membuka event wilayah lain secara otomatis, dan melihat tidak sama
     * dengan mengelola. Kegiatan semacam ini tetap dapat ditelusuri lewat
     * kalender umum.
     */
    public function test_event_nasional_wilayah_lain_tidak_otomatis_terlihat_maupun_dikelola()
    {
        ['kabA' => $kabA, 'kabB' => $kabB, 'cabor' => $cabor, 'orangA' => $orangA] = $this->fixture();

        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skalaNasional = Skala::where('nama', 'Nasional')->firstOrFail();

        // Digelar di wilayah lain tanpa peserta wilayah A.
        $eventNasionalDiB = Event::create([
            'nama' => 'Kejurnas di Malang',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabB->id,
            'skala_id' => $skalaNasional->id,
            'penyelenggara' => 'Panitia Nasional',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);
        $eventNasionalDiB->cabors()->attach($cabor->id);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->actAs($adminA)
            ->get("/admin/events/{$eventNasionalDiB->id}/peserta")
            ->assertStatus(404);

        $this->actAs($adminA)->postJson("/api/v1/orang/{$orangA->id}/riwayat", [
            'items' => [[
                'event_id' => $eventNasionalDiB->id,
                'cabor_id' => $cabor->id,
                'medali' => 'emas',
                'prestasi' => 'Peserta wilayah A di kejurnas',
            ]],
        ])->assertStatus(403);

        $this->assertDatabaseMissing('riwayat_event', [
            'prestasi' => 'Peserta wilayah A di kejurnas',
        ]);

        // Tetap tampil di kalender umum (kegiatan terpublikasi).
        $this->actAs($adminA)->getJson("/api/v1/public/events/{$eventNasionalDiB->id}")
            ->assertOk()
            ->assertJsonPath('nama', 'Kejurnas di Malang');
    }

    public function test_halaman_peserta_memakai_flag_terpisah_dan_tanpa_nik()
    {
        $source = $this->viewSource();

        // Tiga keputusan dipisahkan dan datang dari server.
        $this->assertStringContainsString('dapat_dikelola', $source);
        $this->assertStringContainsString('dapat_diajukan_koreksi', $source);
        // Nama peserta memakai proyeksi terbatas, bukan objek Orang + NIK.
        $this->assertStringContainsString("data:'peserta.nama'", $source);
        $this->assertStringNotContainsString('r.orang?.nik', $source);
        $this->assertStringNotContainsString("v||'?'", $source);
    }

    public function test_data_lama_tanpa_kontingen_dapat_diajukan_lintas_domisili()
    {
        ['kabA' => $kabA, 'kabB' => $kabB, 'event' => $event, 'cabor' => $cabor] = $this->fixture();

        $orangB = Orang::create([
            'nama' => 'Atlet Lama Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($orangB);

        // Riwayat lama: kontingen belum pernah ditetapkan.
        $riwayatLama = RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangB->id,
            'kab_kota_id' => null,
            'medali' => 'emas',
            'prestasi' => 'Data lama',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $baris = collect($this->actAs($adminA)->getJson("/api/v1/events/{$event->id}/riwayat")->json())
            ->firstWhere('id', $riwayatLama->id);

        $this->assertEquals('Atlet Lama Malang', $baris['peserta']['nama']);
        // Boleh diajukan koreksi, tetapi tetap tidak boleh diedit/dihapus.
        $this->assertTrue($baris['dapat_diajukan_koreksi']);
        $this->assertFalse($baris['dapat_dikelola']);

        // Dan backend benar-benar menolak mutasi langsungnya.
        $this->actAs($adminA)
            ->putJson("/api/v1/riwayat-event/{$riwayatLama->id}", ['medali' => 'perak'])
            ->assertStatus(404);

        $this->assertDatabaseHas('riwayat_event', ['id' => $riwayatLama->id, 'medali' => 'emas']);
    }

    public function test_role_non_dispora_tidak_mendapat_hak_ajukan_untuk_data_lama()
    {
        ['kabA' => $kabA, 'kabB' => $kabB, 'event' => $event, 'cabor' => $cabor] = $this->fixture();

        $orangB = Orang::create([
            'nama' => 'Atlet Lama Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($orangB);

        $riwayatLama = RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangB->id,
            'kab_kota_id' => null,
            'medali' => 'emas',
            'prestasi' => 'Data lama',
        ]);

        // Akun non-read-only lain (bukan Admin Dispora Kab/Kota) tidak ikut
        // mendapat perluasan hak pengajuan.
        $adminOkp = $this->createAdmin('Admin OKP', ['kab_kota_id' => $kabA->id]);

        // Halaman web diperiksa lebih dulu: request API menyetel guard sanctum
        // sebagai default sehingga request web berikutnya di proses yang sama
        // ikut memakainya.
        $this->actAs($adminOkp)
            ->get("/admin/aduan?riwayat_event_id={$riwayatLama->id}")
            ->assertStatus(404);

        $baris = collect($this->actAs($adminOkp)->getJson("/api/v1/events/{$event->id}/riwayat")->json())
            ->firstWhere('id', $riwayatLama->id);

        $this->assertFalse($baris['dapat_diajukan_koreksi']);
    }

    public function test_respons_publik_tidak_memuat_flag_kewenangan()
    {
        ['event' => $event, 'cabor' => $cabor, 'orangA' => $orangA] = $this->fixture();

        RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $orangA->id,
            'kab_kota_id' => null,
            'medali' => 'emas',
            'prestasi' => 'Baris publik',
        ]);

        $response = $this->getJson("/api/v1/public/events/{$event->id}/riwayat");
        $response->assertStatus(200);

        $baris = collect($response->json())->firstWhere('prestasi', 'Baris publik');

        $this->assertArrayNotHasKey('dapat_dikelola', $baris);
        $this->assertArrayNotHasKey('dapat_diajukan_koreksi', $baris);
        $this->assertArrayNotHasKey('orang', $baris);
        $this->assertStringNotContainsString('nik', strtolower($response->content()));
    }

    public function test_kepala_dinas_tetap_read_only_walau_pembuat_event()
    {
        ['kabA' => $kabA, 'event' => $event] = $this->fixture();

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $event->forceFill(['created_by' => $kepalaKab->id])->save();

        $this->actAs($kepalaKab)
            ->get("/admin/events/{$event->id}/peserta")
            ->assertStatus(200)
            ->assertDontSee('Tambah Peserta');
    }
}
