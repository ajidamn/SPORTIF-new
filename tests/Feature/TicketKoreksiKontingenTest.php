<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\RiwayatEvent;
use App\Models\Skala;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Alur aduan koreksi kontingen di atas sistem tiket yang sudah ada.
 * Perluasan akses Admin Dispora Provinsi hanya untuk kategori ini.
 */
class TicketKoreksiKontingenTest extends TestCase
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

    protected function fixture(): array
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skala = Skala::where('nama', 'Daerah')->firstOrFail();
        $cabor = Cabor::first();

        $eventDiA = Event::create([
            'nama' => 'Kejuaraan Surabaya',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabA->id,
            'skala_id' => $skala->id,
            'penyelenggara' => 'Dispora Surabaya',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $atletA = Orang::create(['nama' => 'Atlet Surabaya', 'domisili_id' => $kabA->id, 'is_active' => true]);
        $this->statusDomainUji($atletA);
        $atletB = Orang::create(['nama' => 'Atlet Malang', 'domisili_id' => $kabB->id, 'is_active' => true]);
        $this->statusDomainUji($atletB);

        // Riwayat peserta wilayah A yang kontingennya keliru tercatat ke B.
        $riwayatA = RiwayatEvent::create([
            'event_id' => $eventDiA->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atletA->id,
            'kab_kota_id' => $kabB->id,
            'medali' => 'emas',
            'prestasi' => 'Juara 1',
        ]);

        $riwayatB = RiwayatEvent::create([
            'event_id' => $eventDiA->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atletB->id,
            'kab_kota_id' => $kabB->id,
            'medali' => 'perak',
            'prestasi' => 'Juara 2',
        ]);

        return compact('kabA', 'kabB', 'cabor', 'eventDiA', 'atletA', 'atletB', 'riwayatA', 'riwayatB');
    }

    protected function ajukan(User $pemohon, array $payload)
    {
        return $this->actAs($pemohon)->post('/admin/aduan', array_merge([
            'judul' => 'Kontingen keliru',
            'kategori' => Ticket::KATEGORI_KOREKSI_KONTINGEN,
            'deskripsi' => 'Atlet ini mewakili kontingen Surabaya, bukan Malang.',
        ], $payload));
    }

    // ── Pengajuan ───────────────────────────────────────────────

    public function test_pengajuan_sah_menyimpan_referensi_dengan_benar()
    {
        ['kabA' => $kabA, 'riwayatA' => $riwayatA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->ajukan($adminA, [
            'riwayat_event_id' => $riwayatA->id,
            'kontingen_diminta_id' => $kabA->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('tickets', [
            'user_id' => $adminA->id,
            'kategori' => Ticket::KATEGORI_KOREKSI_KONTINGEN,
            'riwayat_event_id' => $riwayatA->id,
            'kontingen_diminta_id' => $kabA->id,
            'status' => 'open',
        ]);

        // Pengajuan tidak mengubah data riwayat sama sekali.
        $this->assertDatabaseHas('riwayat_event', [
            'id' => $riwayatA->id,
            'kab_kota_id' => $this->fixtureKabBId(),
            'medali' => 'emas',
        ]);
    }

    protected function fixtureKabBId(): int
    {
        return KabKota::where('name', 'Kota Malang')->firstOrFail()->id;
    }

    public function test_pengajuan_atas_riwayat_luar_kewenangan_ditolak()
    {
        ['kabA' => $kabA, 'riwayatB' => $riwayatB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $this->ajukan($adminA, [
            'riwayat_event_id' => $riwayatB->id,
            'kontingen_diminta_id' => $kabA->id,
        ])->assertStatus(404);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_identitas_pemohon_diambil_dari_sesi_bukan_payload()
    {
        ['kabA' => $kabA, 'riwayatA' => $riwayatA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $korban = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $this->ajukan($adminA, [
            'riwayat_event_id' => $riwayatA->id,
            'kontingen_diminta_id' => $kabA->id,
            'user_id' => $korban->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('tickets', ['user_id' => $adminA->id]);
        $this->assertDatabaseMissing('tickets', ['user_id' => $korban->id]);
    }

    // ── Data lama tanpa kontingen ───────────────────────────────

    /**
     * Riwayat lama (kontingen belum pernah ditetapkan) pada event terjangkau,
     * pesertanya berdomisili di wilayah ketiga.
     */
    protected function riwayatLama(array $f): RiwayatEvent
    {
        $kabC = KabKota::where('name', 'Kota Kediri')->firstOrFail();
        $atletC = Orang::create(['nama' => 'Atlet Kediri', 'domisili_id' => $kabC->id, 'is_active' => true]);
        $this->statusDomainUji($atletC);

        // Event berskala Nasional: terjangkau seluruh akun kab/kota, seperti
        // POPDA pada data nyata.
        $eventNasional = Event::create([
            'nama' => 'POPDA Jatim Uji',
            'jenis_id' => Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail()->id,
            'kab_kota_id' => null,
            'skala_id' => Skala::where('nama', 'Provinsi')->firstOrFail()->id,
            'penyelenggara' => 'Dispora Jatim',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        return RiwayatEvent::create([
            'event_id' => $eventNasional->id,
            'cabor_id' => $f['cabor']->id,
            'orang_id' => $atletC->id,
            'kab_kota_id' => null,
            'medali' => 'perunggu',
            'prestasi' => 'Data lama tanpa kontingen',
        ]);
    }

    public function test_dua_admin_kab_kota_berbeda_dapat_mengajukan_untuk_data_lama()
    {
        $f = $this->fixture();
        $riwayatLama = $this->riwayatLama($f);

        $adminSatu = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $adminDua = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabB']->id]);

        foreach ([[$adminSatu, $f['kabA']], [$adminDua, $f['kabB']]] as [$admin, $kab]) {
            // Form terbuka dengan referensi dan keterangan kontingen kosong.
            $form = $this->actAs($admin)->get("/admin/aduan?riwayat_event_id={$riwayatLama->id}");
            $form->assertStatus(200);
            $form->assertSee('Atlet Kediri');
            $form->assertSee('POPDA Jatim Uji');
            $form->assertSee('Kontingen belum ditetapkan');

            // Dan pengajuannya berhasil.
            $this->ajukan($admin, [
                'riwayat_event_id' => $riwayatLama->id,
                'kontingen_diminta_id' => $kab->id,
            ])->assertRedirect();

            $this->assertDatabaseHas('tickets', [
                'user_id' => $admin->id,
                'riwayat_event_id' => $riwayatLama->id,
                'kontingen_diminta_id' => $kab->id,
                'kategori' => Ticket::KATEGORI_KOREKSI_KONTINGEN,
            ]);
        }

        // Pengajuan tidak mengubah riwayat sama sekali.
        $segar = $riwayatLama->fresh();
        $this->assertNull($segar->kab_kota_id);
        $this->assertEquals('perunggu', $segar->medali);
    }

    public function test_pengajuan_data_lama_pada_event_di_luar_scope_ditolak()
    {
        $f = $this->fixture();

        $kabC = KabKota::where('name', 'Kota Kediri')->firstOrFail();
        $skalaDaerah = Skala::where('nama', 'Daerah')->firstOrFail();
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();

        // Event skala Daerah milik wilayah lain: di luar jangkauan akun A.
        $eventLuar = Event::create([
            'nama' => 'Kejuaraan Daerah Malang',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $f['kabB']->id,
            'skala_id' => $skalaDaerah->id,
            'penyelenggara' => 'Dispora Malang',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $atletC = Orang::create(['nama' => 'Atlet Kediri Luar', 'domisili_id' => $kabC->id, 'is_active' => true]);
        $this->statusDomainUji($atletC);

        $riwayatLuar = RiwayatEvent::create([
            'event_id' => $eventLuar->id,
            'cabor_id' => $f['cabor']->id,
            'orang_id' => $atletC->id,
            'kab_kota_id' => null,
            'medali' => 'emas',
            'prestasi' => 'Data lama event luar scope',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        // Manipulasi URL ditolak…
        $this->actAs($adminA)
            ->get("/admin/aduan?riwayat_event_id={$riwayatLuar->id}")
            ->assertStatus(404);

        // …begitu pula payload langsung ke endpoint penyimpanan.
        $this->ajukan($adminA, [
            'riwayat_event_id' => $riwayatLuar->id,
            'kontingen_diminta_id' => $f['kabA']->id,
        ])->assertStatus(404);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_kepala_dinas_tidak_dapat_mengajukan_untuk_data_lama()
    {
        $f = $this->fixture();
        $riwayatLama = $this->riwayatLama($f);

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $this->actAs($kepalaKab)
            ->get("/admin/aduan?riwayat_event_id={$riwayatLama->id}")
            ->assertStatus(403);

        $this->ajukan($kepalaKab, [
            'riwayat_event_id' => $riwayatLama->id,
            'kontingen_diminta_id' => $f['kabA']->id,
        ])->assertStatus(403);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_ringkasan_tiket_menampilkan_nama_peserta_terbatas()
    {
        $f = $this->fixture();
        $riwayatLama = $this->riwayatLama($f);

        $adminB = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabB']->id]);

        $this->ajukan($adminB, [
            'riwayat_event_id' => $riwayatLama->id,
            'kontingen_diminta_id' => $f['kabB']->id,
        ])->assertRedirect();

        $tiket = Ticket::where('user_id', $adminB->id)->firstOrFail();

        // Pemohon melihat nama peserta meski beda domisili…
        $this->actAs($adminB)->get("/admin/aduan/{$tiket->id}")
            ->assertStatus(200)
            ->assertSee('Atlet Kediri')
            ->assertSee('Belum ditetapkan');

        // …dan penangan provinsi juga.
        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $this->actAs($adminProv)->get("/admin/aduan/{$tiket->id}")
            ->assertStatus(200)
            ->assertSee('Atlet Kediri');
    }

    // ── Akses penangan ──────────────────────────────────────────

    protected function tiketKoreksi(User $pemohon, array $f): Ticket
    {
        $this->ajukan($pemohon, [
            'riwayat_event_id' => $f['riwayatA']->id,
            'kontingen_diminta_id' => $f['kabA']->id,
        ]);

        return Ticket::where('user_id', $pemohon->id)->firstOrFail();
    }

    public function test_admin_provinsi_dapat_membaca_membalas_dan_menutup()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $tiket = $this->tiketKoreksi($adminA, $f);

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $this->actAs($adminProv)->get('/admin/aduan')->assertStatus(200)->assertSee($tiket->kode_tiket);
        $this->actAs($adminProv)->get("/admin/aduan/{$tiket->id}")->assertStatus(200);

        $this->actAs($adminProv)->post("/admin/aduan/{$tiket->id}/reply", [
            'pesan' => 'Sudah kami koreksi lewat halaman riwayat.',
        ])->assertRedirect();

        $this->actAs($adminProv)->post("/admin/aduan/{$tiket->id}/close")->assertRedirect();

        $this->assertDatabaseHas('tickets', ['id' => $tiket->id, 'status' => 'closed']);
        $this->assertDatabaseHas('ticket_replies', ['ticket_id' => $tiket->id, 'user_id' => $adminProv->id]);
    }

    public function test_admin_provinsi_tidak_mendapat_akses_tiket_reset_password_atau_mfa()
    {
        $this->fixture();

        $pemilik = $this->createAdmin('Admin Dispora Kab/Kota', [
            'kab_kota_id' => KabKota::where('name', 'Kota Surabaya')->firstOrFail()->id,
        ]);

        foreach (['Reset Password', 'Reset MFA'] as $index => $kategori) {
            $tiket = Ticket::create([
                'kode_tiket' => 'TKT-SENS-' . $index,
                'user_id' => $pemilik->id,
                'judul' => "Permintaan {$kategori}",
                'kategori' => $kategori,
                'deskripsi' => 'Rahasia proses keamanan akun.',
                'status' => 'open',
            ]);

            $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

            $this->actAs($adminProv)->get("/admin/aduan/{$tiket->id}")->assertStatus(403);
            $this->actAs($adminProv)->post("/admin/aduan/{$tiket->id}/reply", ['pesan' => 'x'])->assertStatus(403);
            $this->actAs($adminProv)->post("/admin/aduan/{$tiket->id}/close")->assertStatus(403);
            $this->actAs($adminProv)->get("/admin/aduan/{$tiket->id}/messages")->assertStatus(403);

            $this->actAs($adminProv)->get('/admin/aduan')
                ->assertStatus(200)
                ->assertDontSee($tiket->kode_tiket);

            $this->assertDatabaseHas('tickets', ['id' => $tiket->id, 'status' => 'open']);
        }
    }

    public function test_admin_kab_kota_lain_tidak_dapat_mengakses_tiket_koreksi()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $tiket = $this->tiketKoreksi($adminA, $f);

        $adminB = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabB']->id]);

        $this->actAs($adminB)->get("/admin/aduan/{$tiket->id}")->assertStatus(403);
        $this->actAs($adminB)->post("/admin/aduan/{$tiket->id}/reply", ['pesan' => 'x'])->assertStatus(403);
        $this->actAs($adminB)->post("/admin/aduan/{$tiket->id}/close")->assertStatus(403);
        $this->actAs($adminB)->get('/admin/aduan')->assertStatus(200)->assertDontSee($tiket->kode_tiket);
    }

    // ── Tiket tidak mengubah apa pun secara otomatis ────────────

    public function test_alur_tiket_tidak_mengubah_data_sensitif_maupun_kontingen()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $sebelum = $adminA->only(['password', 'google2fa_secret', 'kab_kota_id']);

        $tiket = $this->tiketKoreksi($adminA, $f);

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $this->actAs($adminProv)->post("/admin/aduan/{$tiket->id}/reply", ['pesan' => 'Diproses.']);
        $this->actAs($adminProv)->post("/admin/aduan/{$tiket->id}/close");

        $riwayat = $f['riwayatA']->fresh();
        $this->assertEquals($f['kabB']->id, $riwayat->kab_kota_id, 'Kontingen tidak boleh berubah karena tiket.');
        $this->assertEquals('emas', $riwayat->medali);

        $pemohon = $adminA->fresh();
        $this->assertEquals($sebelum['password'], $pemohon->password);
        $this->assertEquals($sebelum['google2fa_secret'], $pemohon->google2fa_secret);
        $this->assertEquals($sebelum['kab_kota_id'], $pemohon->kab_kota_id);
        $this->assertTrue($pemohon->hasRole('Admin Dispora Kab/Kota'));
    }

    public function test_koreksi_nyata_tetap_tunduk_pada_otorisasi_riwayat()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $this->tiketKoreksi($adminA, $f);

        // Pemohon tetap tidak boleh mengambil alih kontingen wilayah lain,
        // meski tiketnya sudah diajukan.
        $this->actAs($adminA)->putJson("/api/v1/riwayat-event/{$f['riwayatA']->id}", [
            'kab_kota_id' => $f['kabA']->id,
        ])->assertStatus(403);

        $this->assertEquals($f['kabB']->id, $f['riwayatA']->fresh()->kab_kota_id);

        // Admin Dispora Provinsi yang melakukan koreksi sebenarnya.
        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $this->actAs($adminProv)->putJson("/api/v1/riwayat-event/{$f['riwayatA']->id}", [
            'kab_kota_id' => $f['kabA']->id,
        ])->assertStatus(200);

        $this->assertEquals($f['kabA']->id, $f['riwayatA']->fresh()->kab_kota_id);
    }

    public function test_kepala_dinas_tidak_dapat_memproses_koreksi()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $tiket = $this->tiketKoreksi($adminA, $f);

        $kepalaProv = $this->createAdmin('Kepala Dinas Provinsi', ['kab_kota_id' => null]);

        $this->actAs($kepalaProv)->get("/admin/aduan/{$tiket->id}")->assertStatus(403);
        $this->actAs($kepalaProv)->post("/admin/aduan/{$tiket->id}/reply", ['pesan' => 'x'])->assertStatus(403);

        // Dan tetap tidak dapat memutasi riwayatnya.
        $this->actAs($kepalaProv)->putJson("/api/v1/riwayat-event/{$f['riwayatA']->id}", [
            'kab_kota_id' => $f['kabA']->id,
        ])->assertStatus(403);

        $this->assertEquals($f['kabB']->id, $f['riwayatA']->fresh()->kab_kota_id);
    }

    // ── Channel broadcast ───────────────────────────────────────

    /**
     * Otorisasi channel diuji lewat endpoint broadcasting/auth yang sebenarnya.
     * Driver null tidak memverifikasi apa pun, jadi tes memakai driver pusher
     * dengan kredensial dummy — tanda tangan Pusher dihitung lokal, tanpa
     * jaringan.
     */
    protected function langganan(User $user, int $ticketId)
    {
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'dummy-key',
            'broadcasting.connections.pusher.secret' => 'dummy-secret',
            'broadcasting.connections.pusher.app_id' => 'dummy-app',
            'broadcasting.connections.pusher.options.cluster' => 'mt1',
        ]);

        // Channel didaftarkan saat boot pada driver null; setelah driver
        // diganti, daftarkan ulang agar callback yang diuji benar-benar aktif.
        require base_path('routes/channels.php');

        return $this->actAs($user)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-ticket.{$ticketId}",
        ], ['Accept' => 'application/json']);
    }

    public function test_admin_provinsi_boleh_berlangganan_channel_tiket_koreksi()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $tiket = $this->tiketKoreksi($adminA, $f);

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $this->langganan($adminProv, $tiket->id)->assertStatus(200);
        // Pemilik tiket tentu tetap boleh.
        $this->langganan($adminA, $tiket->id)->assertStatus(200);
    }

    public function test_channel_tiket_sensitif_dan_milik_akun_lain_tetap_ditolak()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $tiketKoreksi = $this->tiketKoreksi($adminA, $f);

        $tiketReset = Ticket::create([
            'kode_tiket' => 'TKT-RESET-CH',
            'user_id' => $adminA->id,
            'judul' => 'Permintaan Reset MFA',
            'kategori' => 'Reset MFA',
            'deskripsi' => 'Perangkat hilang.',
            'status' => 'open',
        ]);

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $adminB = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabB']->id]);

        // Perluasan kategori koreksi tidak merembet ke tiket sensitif.
        $this->langganan($adminProv, $tiketReset->id)->assertStatus(403);
        // Admin kab/kota lain tidak boleh mendengarkan tiket koreksi orang lain.
        $this->langganan($adminB, $tiketKoreksi->id)->assertStatus(403);
        $this->langganan($adminB, $tiketReset->id)->assertStatus(403);
    }

    // ── Notifikasi ──────────────────────────────────────────────

    public function test_notifikasi_tiket_sensitif_tidak_dikirim_ke_admin_provinsi()
    {
        $f = $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        \Illuminate\Support\Facades\Notification::fake();

        // Tiket kategori sensitif.
        $this->actAs($adminA)->post('/admin/aduan', [
            'judul' => 'Permintaan Reset Password',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Lupa password.',
        ])->assertRedirect();

        \Illuminate\Support\Facades\Notification::assertNotSentTo(
            $adminProv,
            \App\Notifications\TicketCreatedNotification::class
        );

        // Tiket koreksi kontingen memang ditujukan kepada penangannya.
        $this->ajukan($adminA, [
            'riwayat_event_id' => $f['riwayatA']->id,
            'kontingen_diminta_id' => $f['kabA']->id,
        ])->assertRedirect();

        \Illuminate\Support\Facades\Notification::assertSentTo(
            $adminProv,
            \App\Notifications\TicketCreatedNotification::class
        );
    }

    // ── Kategori tidak dapat diubah ─────────────────────────────

    public function test_tidak_ada_jalur_mengubah_kategori_tiket()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $tiketReset = Ticket::create([
            'kode_tiket' => 'TKT-RESET-CAT',
            'user_id' => $adminA->id,
            'judul' => 'Permintaan Reset MFA',
            'kategori' => 'Reset MFA',
            'deskripsi' => 'Perangkat hilang.',
            'status' => 'open',
        ]);

        // Tidak ada route update/patch untuk tiket sama sekali.
        $rute = collect(\Illuminate\Support\Facades\Route::getRoutes())
            ->filter(fn ($r) => str_contains($r->uri(), 'aduan'))
            ->map(fn ($r) => $r->methods()[0] . ' ' . $r->uri())
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing([
            'GET admin/aduan',
            'POST admin/aduan',
            'GET admin/aduan/{ticket}',
            'POST admin/aduan/{ticket}/reply',
            'POST admin/aduan/{ticket}/close',
            'GET admin/aduan/{ticket}/messages',
        ], $rute);

        // Payload kategori pada endpoint yang ada pun tidak mengubah tiket lama.
        $this->actAs($adminA)->post("/admin/aduan/{$tiketReset->id}/reply", [
            'pesan' => 'coba ubah',
            'kategori' => Ticket::KATEGORI_KOREKSI_KONTINGEN,
        ])->assertRedirect();

        $this->actAs($adminA)->post("/admin/aduan/{$tiketReset->id}/close", [
            'kategori' => Ticket::KATEGORI_KOREKSI_KONTINGEN,
        ])->assertRedirect();

        $this->assertDatabaseHas('tickets', [
            'id' => $tiketReset->id,
            'kategori' => 'Reset MFA',
        ]);

        // Dan tiket tersebut tetap tertutup bagi Admin Dispora Provinsi.
        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $this->actAs($adminProv)->get("/admin/aduan/{$tiketReset->id}")->assertStatus(403);
    }

    // ── Pengajuan dari baris riwayat ────────────────────────────

    public function test_tautan_koreksi_mengisi_form_dengan_referensi_riwayat()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $response = $this->actAs($adminA)->get("/admin/aduan?riwayat_event_id={$f['riwayatA']->id}");

        $response->assertStatus(200);
        $response->assertSee('Koreksi Kontingen');
        $response->assertSee('Atlet Surabaya');
        $response->assertSee('Kejuaraan Surabaya');
        // Kontingen saat ini ditampilkan apa adanya.
        $response->assertSee('Kota Malang');
        $response->assertSee('name="riwayat_event_id" id="inputRiwayatEventId" value="' . $f['riwayatA']->id . '"', false);
    }

    public function test_tautan_koreksi_untuk_riwayat_luar_kewenangan_ditolak()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $this->actAs($adminA)
            ->get("/admin/aduan?riwayat_event_id={$f['riwayatB']->id}")
            ->assertStatus(404);
    }

    public function test_kepala_dinas_tidak_mendapat_kontrol_pengajuan_koreksi()
    {
        $f = $this->fixture();

        $kepalaKab = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $this->actAs($kepalaKab)
            ->get("/admin/aduan?riwayat_event_id={$f['riwayatA']->id}")
            ->assertStatus(403);

        $this->ajukan($kepalaKab, [
            'riwayat_event_id' => $f['riwayatA']->id,
            'kontingen_diminta_id' => $f['kabA']->id,
        ])->assertStatus(403);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_superadmin_tetap_dapat_mengakses_semua_kategori()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);
        $tiketKoreksi = $this->tiketKoreksi($adminA, $f);

        $tiketReset = Ticket::create([
            'kode_tiket' => 'TKT-RESET-1',
            'user_id' => $adminA->id,
            'judul' => 'Permintaan Reset Password',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Lupa password.',
            'status' => 'open',
        ]);

        $superAdmin = $this->createAdmin('SuperAdmin', ['kab_kota_id' => null]);

        $this->actAs($superAdmin)->get("/admin/aduan/{$tiketKoreksi->id}")->assertStatus(200);
        $this->actAs($superAdmin)->get("/admin/aduan/{$tiketReset->id}")->assertStatus(200);
    }
}
