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
use App\Support\ModeKegiatan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Penyesuaian manajemen event dan peserta: tampilan mengikuti jenis kegiatan
 * dan domain, peserta wajib berasal dari Data Orang, dan penambahan massal
 * bersifat satu transaksi.
 *
 * Berjalan pada database tes terisolasi (phpunit.xml memaksa sqlite :memory:),
 * bukan pada sportif_db.
 */
class EventPesertaMassalTest extends TestCase
{
    use \Tests\Feature\Concerns\MelengkapiCakupanUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed');
    }

    private function buatUser(string $role, array $atribut = []): User
    {
        $atribut = $this->lengkapiCakupanAkun($role, $atribut);

        $user = User::factory()->create(array_merge([
            'email'            => 'uji.' . uniqid() . '@sportif.test',
            'is_active'        => true,
            'google2fa_secret' => encrypt('rahasia-uji-123456'),
        ], $atribut));
        $user->assignRole($role);

        return $user->refresh();
    }

    private function actAs(User $user)
    {
        return $this->actingAs($user, 'sanctum')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);
    }

    private function actWeb(User $user)
    {
        return $this->actingAs($user, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);
    }

    private function buatEvent(string $jenisEvent, string $domain = 'Olahraga Prestasi', array $caborIds = []): Event
    {
        $event = Event::create([
            'nama'          => ucfirst($jenisEvent) . ' ' . $domain . ' ' . uniqid(),
            'jenis_id'      => Jenis::where('nama', $domain)->firstOrFail()->id,
            'kab_kota_id'   => KabKota::firstOrFail()->id,
            'skala_id'      => Skala::where('nama', 'Provinsi')->firstOrFail()->id,
            'jenis_event'   => $jenisEvent,
            'penyelenggara' => 'Dispora',
            'tanggal_mulai' => now(),
        ]);

        if ($caborIds !== []) {
            $event->cabors()->sync($caborIds);
        }

        return $event->fresh();
    }

    /**
     * Menjadikan akun pengelola sah event (pembuatnya). Sejak keputusan UAT
     * 24 September 2026 menambah peserta memerlukan hak kelola event.
     */
    private function kelola(Event $event, User $user): void
    {
        $event->forceFill(['created_by' => $user->id])->save();
    }

    private function buatOrang(string $nama, ?int $domisiliId = null): Orang
    {
        return Orang::create([
            'sportif_id'  => 'SP-' . strtoupper(substr(uniqid(), -7)),
            'nama'        => $nama,
            'domisili_id' => $domisiliId ?? KabKota::firstOrFail()->id,
            'is_active'   => true,
        ]);
    }

    // ── Mode kegiatan ────────────────────────────────────────

    public function test_mode_kegiatan_memetakan_jenis_event_dan_domain(): void
    {
        $pelatihan = ModeKegiatan::untuk($this->buatEvent('pelatihan'));
        $this->assertTrue($pelatihan->adalahPelatihan());
        $this->assertFalse($pelatihan->medaliBerlaku());
        $this->assertTrue($pelatihan->caborBerlaku(), 'Pelatihan olahraga boleh punya cabor opsional.');
        $this->assertSame('Subkegiatan', $pelatihan->labelPengelompokan());

        foreach (['single event', 'multi event', 'perlombaan'] as $jenisEvent) {
            $mode = ModeKegiatan::untuk($this->buatEvent($jenisEvent));
            $this->assertTrue($mode->adalahKompetisi(), "{$jenisEvent} harus dikelola sebagai kompetisi.");
            $this->assertTrue($mode->medaliBerlaku(), "{$jenisEvent} olahraga tetap memakai medali.");
        }

        foreach (['Kepemudaan', 'Kepramukaan'] as $domain) {
            $mode = ModeKegiatan::untuk($this->buatEvent('perlombaan', $domain));
            $this->assertFalse($mode->caborBerlaku(), "{$domain} tidak memakai cabor.");
            $this->assertFalse($mode->medaliBerlaku(), "{$domain} tidak memakai klasemen medali olahraga.");
            $this->assertTrue($mode->adalahKompetisi(), "{$domain} tetap boleh memakai kategori dan hasil.");
        }
    }

    public function test_jenis_event_tidak_dikenali_memakai_narasi_netral(): void
    {
        // Nilai tak dikenal disetel pada instance, bukan ditulis ke kolom.
        // `events.jenis_event` bertipe ENUM, sehingga MySQL/MariaDB dalam mode
        // strict menolak nilai di luar daftarnya — versi lama tes ini hanya
        // dapat berjalan di sqlite. Yang diuji tetap sama: pemetaan nilai tak
        // dikenal menjadi narasi netral.
        $event = $this->buatEvent('perlombaan');
        $event->jenis_event = 'jambore';

        $mode = ModeKegiatan::untuk($event);

        $this->assertSame(ModeKegiatan::UMUM, $mode->mode());
        $this->assertFalse($mode->medaliBerlaku(), 'Jenis tak dikenal tidak boleh otomatis dianggap kompetisi medali.');
        $this->assertSame('Peserta Kegiatan', $mode->judulPeserta());

        // Pemetaannya dipastikan pula pada fungsi murninya, termasuk untuk
        // domain yang memang memakai cabor.
        $murni = ModeKegiatan::dariNilai('jambore', 'Olahraga Prestasi');
        $this->assertSame(ModeKegiatan::UMUM, $murni->mode());
        $this->assertFalse($murni->medaliBerlaku());
        $this->assertSame('Peserta Kegiatan', $murni->judulPeserta());
    }

    // ── Tampilan halaman peserta ─────────────────────────────

    public function test_halaman_pelatihan_tanpa_klasemen_dan_kolom_medali(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');

        $respons = $this->actWeb($admin)->get(route('admin.events.peserta', $event->id))->assertOk();

        $respons->assertSee('Manajemen Peserta Pelatihan', false);
        $respons->assertSee('Subkegiatan', false);
        $respons->assertSee('Ringkasan Peserta', false);
        $respons->assertDontSee('Klasemen Medali', false);
        $respons->assertDontSee('Perolehan Medali', false);
        // Bug rendering lama: tanda $ ikut tercetak pada badge jenis event.
        $respons->assertDontSee('$pelatihan', false);
    }

    public function test_halaman_kompetisi_olahraga_tetap_memakai_medali(): void
    {
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', [Cabor::firstOrFail()->id]);
        $admin = $this->buatUser('Admin Dispora Provinsi');

        $respons = $this->actWeb($admin)->get(route('admin.events.peserta', $event->id))->assertOk();

        $respons->assertSee('Klasemen Medali', false);
        $respons->assertSee('Perolehan Medali', false);
        $respons->assertSee('Cabang Olahraga', false);
    }

    public function test_halaman_kepemudaan_tanpa_pilihan_cabor(): void
    {
        $event = $this->buatEvent('perlombaan', 'Kepemudaan');
        $admin = $this->buatUser('Admin Dispora Provinsi');

        $respons = $this->actWeb($admin)->get(route('admin.events.peserta', $event->id))->assertOk();

        $respons->assertDontSee('Cabang Olahraga', false);
        $respons->assertDontSee('Klasemen Medali', false);
    }

    // ── Pencarian orang ──────────────────────────────────────

    public function test_pencarian_orang_tidak_mengirim_nik_dan_memuat_sportif_id(): void
    {
        $wilayah = KabKota::firstOrFail();
        $orang = $this->buatOrang('Budi Pencarian Uji', $wilayah->id);
        $orang->forceFill(['nik' => '3578010101900001', 'telp' => '081200000123'])->save();

        $admin = $this->buatUser('Admin Dispora Provinsi');

        $respons = $this->actAs($admin)->getJson('/api/v1/cari-orang?q=Budi Pencarian')->assertOk();

        $respons->assertJsonPath('data.0.nama', 'Budi Pencarian Uji');
        $respons->assertJsonPath('data.0.sportif_id', $orang->sportif_id);
        $respons->assertJsonPath('data.0.wilayah', $wilayah->name);
        $respons->assertJsonMissingPath('data.0.nik');
        $respons->assertDontSee('3578010101900001', false);
        $respons->assertDontSee('081200000123', false);
    }

    public function test_pencarian_orang_tunduk_pada_wilayah_akun(): void
    {
        $wilayah = KabKota::orderBy('id')->take(2)->get();
        $this->buatOrang('Peserta Wilayah Satu', $wilayah[0]->id);
        $this->buatOrang('Peserta Wilayah Dua', $wilayah[1]->id);

        $adminB = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah[1]->id]);

        $respons = $this->actAs($adminB)->getJson('/api/v1/cari-orang?q=Peserta Wilayah')->assertOk();

        $respons->assertSee('Peserta Wilayah Dua', false);
        $respons->assertDontSee('Peserta Wilayah Satu', false);
    }

    // ── Tambah peserta massal ────────────────────────────────

    public function test_beberapa_peserta_tersimpan_dalam_satu_proses(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = collect(['Peserta A', 'Peserta B', 'Peserta C'])->map(fn ($n) => $this->buatOrang($n));

        $respons = $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => $orang->pluck('id')->all(),
            'kategori'  => 'Kewirausahaan',
        ]);

        $respons->assertStatus(201)
            ->assertJsonPath('keikutsertaan_ditambahkan', 3)
            ->assertJsonPath('orang_unik', 3);

        $this->assertSame(3, RiwayatEvent::where('event_id', $event->id)->count());
        $this->assertSame(
            3,
            RiwayatEvent::where('event_id', $event->id)->where('kategori', 'Kewirausahaan')->count()
        );
    }

    public function test_satu_peserta_tidak_valid_membatalkan_seluruh_batch(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $sah = collect(['Sah Satu', 'Sah Dua'])->map(fn ($n) => $this->buatOrang($n));

        $respons = $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => array_merge($sah->pluck('id')->all(), [999999]),
        ]);

        $respons->assertStatus(422);
        $this->assertSame(
            0,
            RiwayatEvent::where('event_id', $event->id)->count(),
            'Batch harus ditolak seluruhnya, tanpa penyimpanan sebagian.'
        );
    }

    public function test_orang_di_luar_kewenangan_ditolak_tanpa_membocorkan_identitas(): void
    {
        $wilayah = KabKota::orderBy('id')->take(2)->get();
        $event = $this->buatEvent('pelatihan');
        $luar = $this->buatOrang('Rahasia Wilayah Lain', $wilayah[0]->id);

        $adminB = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah[1]->id]);
        $event->forceFill(['kab_kota_id' => $wilayah[1]->id])->save();
        $this->kelola($event, $adminB);

        $respons = $this->actAs($adminB)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$luar->id],
        ]);

        $respons->assertStatus(422);
        $respons->assertDontSee('Rahasia Wilayah Lain', false);
        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_orang_yang_sama_dipilih_dua_kali_ditolak(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Ganda');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id, $orang->id],
        ])->assertStatus(422);

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_pengiriman_ulang_tidak_menambah_data_ganda(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Ulang');

        $payload = ['orang_ids' => [$orang->id], 'kategori' => 'Pemasaran Digital'];

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", $payload)->assertStatus(201);
        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", $payload)->assertStatus(422);

        $this->assertSame(1, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_peserta_sama_pada_subkegiatan_berbeda_diterima(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Dua Subkegiatan');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id], 'kategori' => 'Kewirausahaan',
        ])->assertStatus(201);

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id], 'kategori' => 'Pengelolaan Keuangan',
        ])->assertStatus(201);

        $this->assertSame(2, RiwayatEvent::where('event_id', $event->id)->count());
        $this->assertSame(
            1,
            RiwayatEvent::where('event_id', $event->id)->distinct()->count('orang_id'),
            'Dua keikutsertaan, tetapi tetap satu orang unik.'
        );
    }

    public function test_peserta_sama_pada_nomor_berbeda_diterima_pada_kompetisi(): void
    {
        $cabor = Cabor::take(2)->pluck('id');
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', $cabor->all());
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Atlet Dua Nomor');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id], 'cabor_id' => $cabor[0], 'kategori' => '100m',
        ])->assertStatus(201);

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id], 'cabor_id' => $cabor[0], 'kategori' => '200m',
        ])->assertStatus(201);

        $this->assertSame(2, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_subkegiatan_dinormalkan_dan_terbaca(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Normalisasi');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
            'kategori'  => "  Pemasaran   Digital  ",
        ])->assertStatus(201);

        $this->assertSame('Pemasaran Digital', RiwayatEvent::where('event_id', $event->id)->value('kategori'));

        // Spasi berlebih tidak boleh menjadi celah duplikasi.
        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
            'kategori'  => 'Pemasaran Digital',
        ])->assertStatus(422);

        $this->assertSame(1, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_subkegiatan_boleh_kosong(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Tanpa Subkegiatan');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
            'kategori'  => '   ',
        ])->assertStatus(201);

        $this->assertNull(RiwayatEvent::where('event_id', $event->id)->value('kategori'));
    }

    public function test_cabor_ditolak_pada_domain_tanpa_cabor(): void
    {
        $event = $this->buatEvent('perlombaan', 'Kepramukaan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Pramuka');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
            'cabor_id'  => Cabor::firstOrFail()->id,
        ])->assertStatus(422);

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_kepramukaan_dapat_dikelola_tanpa_cabor(): void
    {
        $event = $this->buatEvent('perlombaan', 'Kepramukaan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Kepramukaan');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
            'kategori'  => 'Lomba Tali Temali',
        ])->assertStatus(201);

        $baris = RiwayatEvent::where('event_id', $event->id)->firstOrFail();
        $this->assertNull($baris->cabor_id);
        $this->assertSame('Lomba Tali Temali', $baris->kategori);
    }

    public function test_cabor_di_luar_daftar_event_ditolak(): void
    {
        $cabor = Cabor::take(2)->pluck('id');
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', [$cabor[0]]);
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Atlet Cabor Asing');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
            'cabor_id'  => $cabor[1],
        ])->assertStatus(422);

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_tidak_ada_medali_atau_prestasi_yang_diberikan_massal(): void
    {
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', [Cabor::firstOrFail()->id]);
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Atlet Tanpa Medali Massal');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
            'cabor_id'  => Cabor::firstOrFail()->id,
            'medali'    => 'emas',
            'prestasi'  => 'Juara 1',
        ])->assertStatus(201);

        $baris = RiwayatEvent::where('event_id', $event->id)->firstOrFail();
        $this->assertNull($baris->medali, 'Medali tidak boleh diberikan massal saat pendaftaran.');
        $this->assertNull($baris->prestasi, 'Prestasi tidak boleh diberikan massal saat pendaftaran.');
    }

    public function test_mode_baca_saja_tidak_dapat_menambah_peserta(): void
    {
        $event = $this->buatEvent('pelatihan');
        $kepala = $this->buatUser('Kepala Dinas Provinsi');
        $orang = $this->buatOrang('Peserta Ditolak Readonly');

        $this->actAs($kepala)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
        ])->assertStatus(403);

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_event_di_luar_kewenangan_tidak_dapat_ditambahi_peserta(): void
    {
        $wilayah = KabKota::orderBy('id')->take(2)->get();

        $event = Event::create([
            'nama'          => 'Pelatihan Daerah Wilayah Satu',
            'jenis_id'      => Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail()->id,
            'kab_kota_id'   => $wilayah[0]->id,
            'skala_id'      => Skala::where('nama', 'Daerah')->firstOrFail()->id,
            'jenis_event'   => 'pelatihan',
            'penyelenggara' => 'Dispora',
            'tanggal_mulai' => now(),
        ]);

        $adminB = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah[1]->id]);
        $orang = $this->buatOrang('Peserta Wilayah B', $wilayah[1]->id);

        $this->actAs($adminB)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
        ])->assertNotFound();

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_detail_event_mengirim_mode_kegiatan(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);

        $this->actAs($admin)->getJson("/api/v1/events/{$event->id}")
            ->assertOk()
            ->assertJsonPath('mode.adalah_pelatihan', true)
            ->assertJsonPath('mode.medali_berlaku', false)
            ->assertJsonPath('mode.judul_peserta', 'Manajemen Peserta Pelatihan');
    }

    public function test_impor_berkas_tetap_nonaktif(): void
    {
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', [Cabor::firstOrFail()->id]);
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);

        $respons = $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/riwayat/import", []);

        $this->assertContains(
            $respons->getStatusCode(),
            [403, 422, 503],
            'Endpoint impor tidak boleh aktif kembali.'
        );
    }
}
