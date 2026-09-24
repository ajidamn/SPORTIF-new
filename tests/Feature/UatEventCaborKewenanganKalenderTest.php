<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Peran;
use App\Models\RiwayatEvent;
use App\Models\Skala;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Temuan UAT 24 September 2026 pada Event:
 *
 *  - #3 menambah cabor pada modal Edit Event ditolak dengan pesan "masih
 *    dipakai keikutsertaan" untuk cabor yang tidak pernah dilepas;
 *  - #4 hak melihat event berbeda dari hak mengelola;
 *  - #5 Riwayat Event pada Data Orang memakai kebijakan yang sama;
 *  - #6 kalender umum lintas cakupan dengan detail umum.
 *
 * Basis data uji terisolasi (sqlite :memory:) dengan data sintetis.
 */
class UatEventCaborKewenanganKalenderTest extends TestCase
{
    use RefreshDatabase;

    private KabKota $sby;
    private KabKota $mlg;
    private Jenis $prestasi;
    private Jenis $kepemudaan;
    /** @var \Illuminate\Support\Collection<int, Cabor> */
    private $cabor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->sby = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->mlg = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $this->prestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $this->kepemudaan = Jenis::where('nama', 'Kepemudaan')->firstOrFail();
        $this->cabor = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->take(6)->get()->values();
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function akun(string $role, array $atribut = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active' => true, 'email' => 'uji' . uniqid() . '@contoh.test',
            'google2fa_secret' => 'SECRET1234567890', 'auth_session_version' => 1,
            'kab_kota_id' => null, 'jenis_id' => null, 'cabor_id' => null,
        ], $atribut));
        $user->assignRole($role);

        return $user->refresh();
    }

    private function masuk(User $user)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web')->withSession([
            'mfa_verified' => true, 'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
            'password_hash_web' => $user->getAuthPassword(),
        ]);
    }

    private function event(array $atribut = [], array $cabor = []): Event
    {
        $e = Event::withoutGlobalScope('tenancy')->create(array_merge([
            'nama' => 'Event ' . uniqid(), 'kab_kota_id' => $this->sby->id, 'jenis_id' => $this->prestasi->id,
            'skala_id' => Skala::where('nama', 'Provinsi')->firstOrFail()->id,
            'jenis_event' => 'multi event', 'penyelenggara' => 'Panitia Uji', 'status' => 'aktif',
            'approval_status' => 'approved', 'tahun' => 2026,
            'tanggal_mulai' => '2026-10-05', 'tanggal_selesai' => '2026-10-07',
        ], $atribut));
        $e->cabors()->sync(collect($cabor)->map(fn ($c) => is_object($c) ? $c->id : $c)->all());

        return $e;
    }

    private function orang(string $nama, KabKota $kab, ?Cabor $cabor = null): Orang
    {
        $o = Orang::withoutGlobalScope('tenancy')->create(['nama' => $nama, 'domisili_id' => $kab->id, 'is_active' => true]);
        OrangStatus::create([
            'orang_id' => $o->id, 'jenis_id' => $this->prestasi->id,
            'peran_id' => Peran::where('jenis_id', $this->prestasi->id)->where('nama', 'Atlet')->firstOrFail()->id,
            'cabor_id' => ($cabor ?? $this->cabor[0])->id, 'is_active' => true,
        ]);

        return $o;
    }

    /** Payload Info Event persis seperti formulir (tanpa cabor_ids). */
    private function infoEvent(Event $e, array $ubah = []): array
    {
        return array_merge([
            'nama' => $e->nama, 'jenis_id' => $e->jenis_id, 'jenis_event' => $e->jenis_event,
            'penyelenggara' => $e->penyelenggara, 'skala_id' => $e->skala_id, 'status' => $e->status,
            'tahun' => $e->tahun, 'kab_kota_id' => $e->kab_kota_id,
        ], $ubah);
    }

    private function caborEvent(Event $e): array
    {
        return $e->cabors()->pluck('cabors.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    // ── #3 Cabor event ──────────────────────────────────────────────────

    /**
     * Reproduksi kasus UAT: event lama memiliki keikutsertaan pada cabor yang
     * tidak pernah tercatat di daftar cabor event (Petanque/Senam/Sepak
     * Takraw pada POPDA). Menambah cabor baru dulu ditolak "masih dipakai".
     */
    public function test_superadmin_menambah_cabor_pada_event_dengan_cabor_historis_tidak_ditolak()
    {
        [$lama1, $lama2, $historis1, $historis2, $historis3, $baru] = $this->cabor->all();
        $event = $this->event([], [$lama1, $lama2]);
        $o = $this->orang('Atlet Historis', $this->sby);
        foreach ([$historis1, $historis2, $historis3, $lama1] as $c) {
            RiwayatEvent::create(['event_id' => $event->id, 'orang_id' => $o->id, 'cabor_id' => $c->id, 'kategori' => 'Nomor ' . $c->id]);
        }

        $this->masuk($this->akun('SuperAdmin'));

        // Detail event melaporkan data historis kepada pengelolanya.
        $detail = $this->getJson("/api/v1/events/{$event->id}")->assertOk();
        $this->assertTrue($detail->json('dapat_dikelola'));
        $this->assertEqualsCanonicalizing(
            [$historis1->id, $historis2->id, $historis3->id],
            collect($detail->json('cabor_riwayat_di_luar_daftar'))->pluck('id')->all()
        );

        // Pengguna bermaksud MENAMBAH satu cabor; pilihan lama tetap dicentang.
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, [
            'cabor_ids' => [$lama1->id, $lama2->id, $baru->id],
        ]))->assertOk();

        $this->assertSame(collect([$lama1->id, $lama2->id, $baru->id])->sort()->values()->all(), $this->caborEvent($event));
        // Tidak ada perbaikan massal diam-diam: cabor historis tidak ikut masuk.
        $this->assertSame(4, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_simpan_tanpa_perubahan_dan_simpan_info_event_tidak_menghapus_cabor()
    {
        [$c1, $c2] = $this->cabor->all();
        $event = $this->event([], [$c1, $c2]);
        $this->masuk($this->akun('SuperAdmin'));

        // Modal dibuka lalu disimpan tanpa perubahan.
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['cabor_ids' => [$c1->id, $c2->id]]))->assertOk();
        $this->assertSame(collect([$c1->id, $c2->id])->sort()->values()->all(), $this->caborEvent($event));

        // Tab Info Event disimpan tanpa field cabor_ids.
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['nama' => 'Nama Info Baru']))->assertOk();
        $this->assertSame('Nama Info Baru', $event->fresh()->nama);
        $this->assertSame(collect([$c1->id, $c2->id])->sort()->values()->all(), $this->caborEvent($event));

        // Array kosong yang dikirim eksplisit memang mengosongkan (tidak ada peserta).
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event->fresh(), ['cabor_ids' => []]))->assertOk();
        $this->assertSame([], $this->caborEvent($event));
    }

    public function test_menghapus_cabor_yang_dipakai_peserta_ditolak_tanpa_perubahan_sebagian()
    {
        [$c1, $c2, , , , $historis] = $this->cabor->all();
        $event = $this->event(['nama' => 'Nama Semula'], [$c1, $c2]);
        $o = $this->orang('Atlet Aktif', $this->sby);
        RiwayatEvent::create(['event_id' => $event->id, 'orang_id' => $o->id, 'cabor_id' => $c2->id]);
        RiwayatEvent::create(['event_id' => $event->id, 'orang_id' => $o->id, 'cabor_id' => $historis->id]);

        $this->masuk($this->akun('SuperAdmin'));

        $r = $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, [
            'nama' => 'Nama Tidak Boleh Tersimpan',
            'cabor_ids' => [$c1->id],
        ]))->assertStatus(422);

        $this->assertStringContainsString($c2->nama, $r->json('message'));
        // Cabor historis bukan cabor yang "dikeluarkan" permintaan ini.
        $this->assertStringNotContainsString($historis->nama, $r->json('message'));
        $this->assertSame('Nama Semula', $event->fresh()->nama, 'Permintaan gagal tidak boleh menyimpan sebagian.');
        $this->assertSame(collect([$c1->id, $c2->id])->sort()->values()->all(), $this->caborEvent($event));
        $this->assertSame(2, RiwayatEvent::where('event_id', $event->id)->count());

        // Penghapusan yang sah (cabor tanpa peserta) tetap bisa.
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['cabor_ids' => [$c2->id]]))->assertOk();
        $this->assertSame([$c2->id], $this->caborEvent($event));
    }

    public function test_cabor_historis_dapat_ditambahkan_eksplisit_oleh_pengelola()
    {
        [$c1, , , , , $historis] = $this->cabor->all();
        $event = $this->event([], [$c1]);
        RiwayatEvent::create(['event_id' => $event->id, 'orang_id' => $this->orang('Atlet', $this->sby)->id, 'cabor_id' => $historis->id]);

        $this->masuk($this->akun('SuperAdmin'));
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['cabor_ids' => [$c1->id, $historis->id]]))->assertOk();

        $this->assertSame([], $this->getJson("/api/v1/events/{$event->id}")->json('cabor_riwayat_di_luar_daftar'));
    }

    public function test_perintah_laporan_cabor_historis_hanya_membaca()
    {
        [$c1, , , , , $historis] = $this->cabor->all();
        $event = $this->event(['nama' => 'POPDA Uji'], [$c1]);
        RiwayatEvent::create(['event_id' => $event->id, 'orang_id' => $this->orang('Atlet', $this->sby)->id, 'cabor_id' => $historis->id]);

        $this->artisan('sportif:periksa-cabor-event-historis')
            ->expectsOutputToContain('POPDA Uji')
            ->assertSuccessful();

        $this->assertSame([$c1->id], $this->caborEvent($event), 'Perintah laporan tidak boleh mengubah data.');
    }

    // ── #4 Lihat sesuai cakupan, kelola sesuai kewenangan ───────────────

    public function test_akun_bercabor_hanya_melihat_event_yang_memuat_cabornya()
    {
        [$a, $b] = $this->cabor->all();
        $this->event(['nama' => 'Multi berisi A', 'jenis_event' => 'multi event'], [$a, $b]);
        $this->event(['nama' => 'Multi tanpa A', 'jenis_event' => 'multi event', 'skala_id' => Skala::where('nama', 'Nasional')->firstOrFail()->id], [$b]);
        $this->event(['nama' => 'Single A di Malang', 'jenis_event' => 'single event', 'kab_kota_id' => $this->mlg->id], [$a]);
        $this->event(['nama' => 'Kepemudaan', 'jenis_id' => $this->kepemudaan->id], []);

        $this->masuk($this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $a->id]));
        $nama = collect($this->getJson('/api/v1/events?per_page=100')->assertOk()->json('data'))->pluck('nama')->all();

        $this->assertEqualsCanonicalizing(['Multi berisi A', 'Single A di Malang'], $nama);
    }

    public function test_bukan_pengelola_yang_boleh_melihat_ditolak_menulis_seluruh_bagian_event()
    {
        [$a, $b] = $this->cabor->all();
        $pembuat = $this->akun('Admin Dispora Provinsi');
        $event = $this->event(['created_by' => $pembuat->id, 'nama' => 'Event Milik Provinsi'], [$a]);
        $atlet = $this->orang('Atlet Surabaya', $this->sby, $a);
        $riwayat = RiwayatEvent::create(['event_id' => $event->id, 'orang_id' => $atlet->id, 'cabor_id' => $a->id, 'kategori' => '100m', 'medali' => 'perak']);

        $penonton = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]);
        $this->masuk($penonton);

        // Boleh melihat…
        $this->getJson("/api/v1/events/{$event->id}")->assertOk()->assertJsonPath('dapat_dikelola', false);
        $baris = collect($this->getJson('/api/v1/events?per_page=100')->json('data'))->firstWhere('id', $event->id);
        $this->assertFalse($baris['dapat_dikelola']);
        $this->assertFalse(collect($this->getJson("/api/v1/events/{$event->id}/riwayat")->json())->first()['dapat_dikelola']);

        // …tetapi seluruh penulisan ditolak.
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['nama' => 'Dibajak', 'cabor_ids' => [$a->id, $b->id]]))->assertForbidden();
        $this->deleteJson("/api/v1/events/{$event->id}")->assertForbidden();
        $this->postJson("/api/v1/events/{$event->id}/peserta", ['orang_ids' => [$atlet->id], 'cabor_id' => $a->id, 'kategori' => '200m'])->assertForbidden();
        $this->putJson("/api/v1/riwayat-event/{$riwayat->id}", ['kategori' => '400m', 'medali' => 'emas'])->assertForbidden();
        $this->deleteJson("/api/v1/riwayat-event/{$riwayat->id}")->assertForbidden();
        $this->getJson("/api/v1/events/{$event->id}/logs")->assertForbidden();

        $this->assertSame('Event Milik Provinsi', $event->fresh()->nama);
        $this->assertSame([$a->id], $this->caborEvent($event));
        $this->assertNull(Event::withoutGlobalScope('tenancy')->find($event->id)?->deleted_at);
        $this->assertDatabaseHas('riwayat_event', ['id' => $riwayat->id, 'kategori' => '100m', 'medali' => 'perak']);
        $this->assertSame(1, RiwayatEvent::where('event_id', $event->id)->count());

        // Halaman peserta tampil baca saja.
        $this->masuk($penonton)->get("/admin/events/{$event->id}/peserta")->assertOk()
            ->assertDontSee('Tambah Peserta')->assertSee('bannerBacaSaja', false);

        // Pengelola sah tetap dapat menulis.
        $this->masuk($pembuat);
        $this->putJson("/api/v1/riwayat-event/{$riwayat->id}", ['medali' => 'emas'])->assertOk();
        $this->postJson("/api/v1/events/{$event->id}/peserta", ['orang_ids' => [$atlet->id], 'cabor_id' => $a->id, 'kategori' => '200m'])->assertCreated();
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['cabor_ids' => [$a->id, $b->id]]))->assertOk();
    }

    public function test_pembuat_yang_kehilangan_cakupan_tidak_lagi_mengelola()
    {
        $pembuat = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]);
        $event = $this->event(['created_by' => $pembuat->id, 'skala_id' => Skala::where('nama', 'Daerah')->firstOrFail()->id], [$this->cabor[0]]);

        $this->masuk($pembuat)->getJson("/api/v1/events/{$event->id}")->assertJsonPath('dapat_dikelola', true);

        // Akun dipindah ke wilayah lain oleh SuperAdmin.
        $pembuat->forceFill(['kab_kota_id' => $this->mlg->id])->save();
        $this->masuk($pembuat->refresh());
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['nama' => 'Tidak boleh']))->assertNotFound();
        $this->assertNotSame('Tidak boleh', $event->fresh()->nama);
    }

    public function test_role_baca_saja_tidak_mengelola_walau_pembuat()
    {
        $kepala = $this->akun('Kepala Dinas Kab/Kota', ['kab_kota_id' => $this->sby->id]);
        $event = $this->event(['created_by' => $kepala->id], [$this->cabor[0]]);

        $this->masuk($kepala);
        $this->getJson("/api/v1/events/{$event->id}")->assertJsonPath('dapat_dikelola', false);
        $this->putJson("/api/v1/events/{$event->id}", $this->infoEvent($event, ['nama' => 'X']))->assertForbidden();
    }

    public function test_koreksi_kontingen_aduan_tetap_sah_tetapi_bukan_hak_edit_umum()
    {
        $event = $this->event([], [$this->cabor[0]]);
        $riwayat = RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $this->orang('Atlet Kontingen', $this->sby)->id,
            'cabor_id' => $this->cabor[0]->id, 'kab_kota_id' => $this->mlg->id, 'medali' => 'emas',
        ]);

        $this->masuk($this->akun('Admin Dispora Provinsi'));

        // Mengubah kontingen saja: sah (alur koreksi hasil aduan).
        $this->putJson("/api/v1/riwayat-event/{$riwayat->id}", ['kab_kota_id' => $this->sby->id])->assertOk();
        // Menyertakan perubahan hasil: ditolak.
        $this->putJson("/api/v1/riwayat-event/{$riwayat->id}", ['kab_kota_id' => $this->mlg->id, 'medali' => 'perak'])->assertForbidden();
        $this->deleteJson("/api/v1/riwayat-event/{$riwayat->id}")->assertForbidden();

        $this->assertDatabaseHas('riwayat_event', ['id' => $riwayat->id, 'kab_kota_id' => $this->sby->id, 'medali' => 'emas']);
    }

    // ── #5 Riwayat Event pada Data Orang ───────────────────────────────

    public function test_riwayat_pada_data_orang_memakai_aturan_event_yang_sama()
    {
        [$a] = $this->cabor->all();
        $admin = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]);
        $lain = $this->akun('Admin Dispora Provinsi');

        $milikSendiri = $this->event(['created_by' => $admin->id, 'nama' => 'Event Kelolaan', 'skala_id' => Skala::where('nama', 'Daerah')->firstOrFail()->id], [$a]);
        $milikLain = $this->event(['created_by' => $lain->id, 'nama' => 'Event Provinsi Lain'], [$a]);
        $atlet = $this->orang('Atlet Surabaya', $this->sby, $a);
        $riwayatLain = RiwayatEvent::create(['event_id' => $milikLain->id, 'orang_id' => $atlet->id, 'cabor_id' => $a->id, 'medali' => 'perak']);

        $this->masuk($admin);

        // Dropdown hanya menawarkan event yang dikelola.
        $this->assertSame(['Event Kelolaan'], collect($this->getJson('/api/v1/events/dapat-dikelola')->assertOk()->json())->pluck('nama')->all());

        // Riwayat tetap terbaca dengan penanda baca saja.
        $daftar = collect($this->getJson("/api/v1/orang/{$atlet->id}/riwayat")->assertOk()->json());
        $baris = $daftar->firstWhere('id', $riwayatLain->id);
        $this->assertSame('Event Provinsi Lain', $baris['event']['nama']);
        $this->assertFalse($baris['dapat_dikelola']);

        // Tambah tunggal/massal pada event yang tidak dikelola ditolak.
        $this->postJson("/api/v1/orang/{$atlet->id}/riwayat", ['items' => [['event_id' => $milikLain->id, 'cabor_id' => $a->id, 'kategori' => 'Baru']]])->assertForbidden();
        // Satu item terlarang membatalkan seluruh permintaan.
        $this->postJson("/api/v1/orang/{$atlet->id}/riwayat", ['items' => [
            ['event_id' => $milikSendiri->id, 'cabor_id' => $a->id, 'kategori' => 'Sah'],
            ['event_id' => $milikLain->id, 'cabor_id' => $a->id, 'kategori' => 'Terlarang'],
        ]])->assertForbidden();
        $this->assertDatabaseMissing('riwayat_event', ['kategori' => 'Sah']);

        // Edit/hapus riwayat event lain ditolak; hak atas profil orang tidak cukup.
        $this->putJson("/api/v1/riwayat-event/{$riwayatLain->id}", ['medali' => 'emas'])->assertForbidden();
        $this->deleteJson("/api/v1/riwayat-event/{$riwayatLain->id}")->assertForbidden();
        $this->putJson("/api/v1/orang/{$atlet->id}", ['nama' => 'Atlet Surabaya', 'riwayat_event' => [['id' => $riwayatLain->id, 'medali' => 'emas']]]);
        $this->assertDatabaseHas('riwayat_event', ['id' => $riwayatLain->id, 'medali' => 'perak', 'event_id' => $milikLain->id]);

        // Sisi sah: event yang dikelola.
        $this->postJson("/api/v1/orang/{$atlet->id}/riwayat", ['items' => [['event_id' => $milikSendiri->id, 'cabor_id' => $a->id, 'kategori' => 'Sah']]])->assertCreated();
    }

    public function test_pemindahan_riwayat_memerlukan_kewenangan_pada_kedua_event()
    {
        [$a] = $this->cabor->all();
        $admin = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]);
        $lain = $this->akun('Admin Dispora Provinsi');
        $daerah = Skala::where('nama', 'Daerah')->firstOrFail()->id;

        $asalKelola = $this->event(['created_by' => $admin->id, 'skala_id' => $daerah], [$a]);
        $tujuanKelola = $this->event(['created_by' => $admin->id, 'skala_id' => $daerah], [$a]);
        $asingTerlihat = $this->event(['created_by' => $lain->id], [$a]);
        $atlet = $this->orang('Atlet Pindah', $this->sby, $a);
        $r1 = RiwayatEvent::create(['event_id' => $asalKelola->id, 'orang_id' => $atlet->id, 'cabor_id' => $a->id, 'kategori' => 'K1']);
        $r2 = RiwayatEvent::create(['event_id' => $asingTerlihat->id, 'orang_id' => $atlet->id, 'cabor_id' => $a->id, 'kategori' => 'K2']);

        $this->masuk($admin);

        // Asal dikelola → tujuan tidak dikelola: ditolak.
        $this->putJson("/api/v1/riwayat-event/{$r1->id}", ['event_id' => $asingTerlihat->id])->assertForbidden();
        // Asal tidak dikelola → tujuan dikelola: ditolak.
        $this->putJson("/api/v1/riwayat-event/{$r2->id}", ['event_id' => $tujuanKelola->id])->assertForbidden();
        // orang_id pada payload tidak mengubah pemilik riwayat.
        $this->putJson("/api/v1/riwayat-event/{$r1->id}", ['orang_id' => $this->orang('Orang Lain', $this->sby)->id, 'kategori' => 'K1 Baru'])->assertOk();
        $this->assertDatabaseHas('riwayat_event', ['id' => $r1->id, 'orang_id' => $atlet->id, 'kategori' => 'K1 Baru']);

        $this->assertDatabaseHas('riwayat_event', ['id' => $r1->id, 'event_id' => $asalKelola->id]);
        $this->assertDatabaseHas('riwayat_event', ['id' => $r2->id, 'event_id' => $asingTerlihat->id]);

        // Keduanya dikelola: sah.
        $this->putJson("/api/v1/riwayat-event/{$r1->id}", ['event_id' => $tujuanKelola->id])->assertOk();
        $this->assertDatabaseHas('riwayat_event', ['id' => $r1->id, 'event_id' => $tujuanKelola->id]);
    }

    // ── #6 Kalender umum ────────────────────────────────────────────────

    public function test_kalender_lintas_cakupan_hanya_kegiatan_terpublikasi_dengan_payload_umum()
    {
        $kp = $this->event(['nama' => 'Jambore Kepemudaan', 'jenis_id' => $this->kepemudaan->id, 'kab_kota_id' => $this->mlg->id, 'jenis_event' => 'pelatihan'], []);
        $this->event(['nama' => 'Kejurda Malang', 'kab_kota_id' => $this->mlg->id], [$this->cabor[1]]);
        $this->event(['nama' => 'Kegiatan Pending', 'approval_status' => 'pending'], []);
        $this->event(['nama' => 'Kegiatan Ditolak', 'approval_status' => 'rejected'], []);
        $batal = $this->event(['nama' => 'Kegiatan Batal', 'status' => 'dibatalkan'], []);
        $this->event(['nama' => 'Kegiatan Selesai', 'status' => 'selesai'], []);

        // Akun sempit (Pengprov cabor 0, Surabaya tidak relevan) tetap melihat
        // kegiatan lintas domain/cabor/wilayah di kalender.
        $this->masuk($this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->cabor[0]->id]));

        $r = $this->getJson('/api/v1/public/events?start=2026-10-01&end=2026-11-01&per_page=500')->assertOk();
        $nama = collect($r->json('data'))->pluck('nama')->all();
        $this->assertEqualsCanonicalizing(['Jambore Kepemudaan', 'Kejurda Malang', 'Kegiatan Batal', 'Kegiatan Selesai'], $nama);

        $isi = $r->getContent();
        foreach (['approval_status', 'created_by', 'dokumen_pendukung', 'dapat_dikelola', 'kapasitas_peserta'] as $kolom) {
            $this->assertStringNotContainsString($kolom, $isi);
        }
        $this->assertSame('Dibatalkan', collect($r->json('data'))->firstWhere('nama', 'Kegiatan Batal')['status_label']);

        // Penyaring kalender boleh lintas cakupan; Reset kembali ke semua.
        $this->assertSame(['Jambore Kepemudaan'], collect($this->getJson('/api/v1/public/events?start=2026-10-01&end=2026-11-01&jenis_id=' . $this->kepemudaan->id)->json('data'))->pluck('nama')->all());
        $this->assertSame(['Kejurda Malang'], collect($this->getJson('/api/v1/public/events?start=2026-10-01&end=2026-11-01&cabor_id=' . $this->cabor[1]->id)->json('data'))->pluck('nama')->all());
        $this->assertCount(4, $this->getJson('/api/v1/public/events?start=2026-10-01&end=2026-11-01')->json('data'));

        // Klik → detail UMUM. Pelatihan tanpa narasi medali.
        $d = $this->getJson("/api/v1/public/events/{$kp->id}")->assertOk();
        $d->assertJsonPath('nama', 'Jambore Kepemudaan')->assertJsonPath('wilayah', 'Kota Malang')
            ->assertJsonPath('medali_berlaku', false)->assertJsonPath('rekap_medali', null);
        $this->assertStringNotContainsString('created_by', $d->getContent());
        $this->getJson("/api/v1/public/events/{$batal->id}")->assertOk()->assertJsonPath('status_label', 'Dibatalkan');
    }

    public function test_kalender_tidak_membuka_kegiatan_privat_maupun_respons_admin()
    {
        $pending = $this->event(['nama' => 'Rahasia Pending', 'approval_status' => 'pending'], [$this->cabor[0]]);
        $o = $this->orang('Peserta Pending', $this->sby);
        RiwayatEvent::create(['event_id' => $pending->id, 'orang_id' => $o->id, 'cabor_id' => $this->cabor[0]->id, 'keterangan' => 'Catatan internal']);
        $publik = $this->event(['nama' => 'Kegiatan Publik'], [$this->cabor[0]]);
        RiwayatEvent::create(['event_id' => $publik->id, 'orang_id' => $o->id, 'cabor_id' => $this->cabor[0]->id, 'keterangan' => 'Catatan internal', 'medali' => 'emas']);

        // Login tidak membuka kegiatan privat.
        $this->masuk($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->mlg->id]));
        $this->getJson("/api/v1/public/events/{$pending->id}")->assertNotFound();
        $this->getJson("/api/v1/public/events/{$pending->id}/riwayat")->assertNotFound();

        // Hasil publik tanpa flag admin, NIK, keterangan internal, atau objek orang.
        $hasil = $this->getJson("/api/v1/public/events/{$publik->id}/riwayat")->assertOk();
        $this->assertSame('Peserta Pending', $hasil->json('0.peserta'));
        foreach (['dapat_dikelola', 'dapat_diajukan_koreksi', 'nik', 'keterangan', 'orang_id', 'Catatan internal'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $hasil->getContent());
        }

        // Parameter/konteks kalender tidak membuka endpoint admin.
        $this->getJson("/api/v1/events/{$publik->id}?publik=1&konteks=publik")->assertNotFound();
        $this->getJson("/api/v1/events?publik=1&per_page=100")->assertOk()->assertJsonMissing(['nama' => 'Kegiatan Publik']);

        // Halaman kalender admin memakai sumber publik dan tidak mengarah ke manajemen.
        $html = $this->masuk($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->mlg->id]))
            ->get('/admin/events/calendar')->assertOk()->getContent();
        $this->assertStringContainsString("/api/v1/public/events?", $html);
        $this->assertStringContainsString("/api/v1/public/events/' + encodeURIComponent(id)", $html);
        $this->assertStringNotContainsString('/peserta', $html);
    }
}
