<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Skala;
use App\Services\PublicDomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Kalender agenda pada beranda, diuji dengan tanggal tetap.
 *
 * Aturan yang diuji:
 *   - hanya event `approved` yang masuk kalender publik;
 *   - event approved yang dibatalkan tetap muncul di kalender dengan label,
 *     tetapi tidak pernah masuk daftar agenda mendatang;
 *   - kalender tetap tampil walau tidak ada agenda, dengan pesan yang jelas;
 *   - rentang tanggal event menandai seluruh hari yang dilewatinya.
 */
class PublicAgendaCalendarTest extends TestCase
{
    use RefreshDatabase;

    /** Tanggal acuan tetap agar hasil tidak bergantung pada hari menjalankan tes. */
    private const HARI_INI = '2026-09-15 08:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::HARI_INI);
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buatEvent(string $nama, string $approval, string $status, string $mulai, ?string $selesai = null): Event
    {
        return Event::create([
            'jenis_id'        => Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail()->id,
            'kab_kota_id'     => KabKota::first()->id,
            'nama'            => $nama,
            'tahun'           => (int) substr($mulai, 0, 4),
            'skala_id'        => Skala::where('nama', 'Provinsi')->first()->id,
            'jenis_event'     => 'perlombaan',
            'penyelenggara'   => 'Dispora Jawa Timur',
            'lokasi_kegiatan' => 'Surabaya',
            'tanggal_mulai'   => $mulai,
            'tanggal_selesai' => $selesai ?? $mulai,
            'status'          => $status,
            'approval_status' => $approval,
        ]);
    }

    private function nama(array $daftar): array
    {
        return array_column($daftar, 'nama');
    }

    // ── Status publikasi ─────────────────────────────────────────

    public function test_kalender_hanya_memuat_event_yang_disetujui(): void
    {
        $this->buatEvent('Kalender Disetujui', 'approved', 'aktif', '2026-09-20', '2026-09-22');
        $this->buatEvent('Kalender Menunggu', 'pending', 'aktif', '2026-09-20', '2026-09-22');
        $this->buatEvent('Kalender Ditolak', 'rejected', 'aktif', '2026-09-20', '2026-09-22');

        $kalender = app(PublicDomainService::class)->kalenderAgenda();

        $this->assertTrue($kalender['ok']);
        $this->assertContains('Kalender Disetujui', $this->nama($kalender['event']));
        $this->assertNotContains('Kalender Menunggu', $this->nama($kalender['event']));
        $this->assertNotContains('Kalender Ditolak', $this->nama($kalender['event']));
    }

    public function test_event_dibatalkan_tetap_di_kalender_tetapi_bukan_agenda_mendatang(): void
    {
        $this->buatEvent('Kegiatan Berjalan', 'approved', 'aktif', '2026-09-20', '2026-09-21');
        $this->buatEvent('Kegiatan Dibatalkan', 'approved', 'dibatalkan', '2026-09-23', '2026-09-24');

        $kalender = app(PublicDomainService::class)->kalenderAgenda();

        $this->assertContains('Kegiatan Dibatalkan', $this->nama($kalender['event']));
        $this->assertNotContains('Kegiatan Dibatalkan', $this->nama($kalender['mendatang']));
        $this->assertContains('Kegiatan Berjalan', $this->nama($kalender['mendatang']));

        $dibatalkan = collect($kalender['event'])->firstWhere('nama', 'Kegiatan Dibatalkan');
        $this->assertTrue($dibatalkan['dibatalkan'], 'Event dibatalkan harus ditandai agar dapat diberi label.');
    }

    public function test_event_lampau_tetap_di_kalender_tetapi_bukan_agenda_mendatang(): void
    {
        $this->buatEvent('Kegiatan Lampau', 'approved', 'selesai', '2026-05-02', '2026-05-04');

        $kalender = app(PublicDomainService::class)->kalenderAgenda();

        $this->assertContains('Kegiatan Lampau', $this->nama($kalender['event']));
        $this->assertNotContains('Kegiatan Lampau', $this->nama($kalender['mendatang']));
    }

    public function test_agenda_mendatang_memasukkan_kegiatan_yang_sedang_berlangsung(): void
    {
        // Mulai kemarin, selesai lusa — masih relevan sebagai agenda.
        $this->buatEvent('Sedang Berlangsung', 'approved', 'aktif', '2026-09-14', '2026-09-17');

        $kalender = app(PublicDomainService::class)->kalenderAgenda();

        $this->assertContains('Sedang Berlangsung', $this->nama($kalender['mendatang']));
    }

    // ── Rentang tanggal ──────────────────────────────────────────

    public function test_rentang_tanggal_event_dikirim_utuh_ke_kalender(): void
    {
        $this->buatEvent('Lintas Bulan', 'approved', 'aktif', '2026-09-28', '2026-10-03');

        $kalender = app(PublicDomainService::class)->kalenderAgenda();
        $event = collect($kalender['event'])->firstWhere('nama', 'Lintas Bulan');

        $this->assertSame('2026-09-28', $event['mulai']);
        $this->assertSame('2026-10-03', $event['selesai']);
    }

    public function test_event_tanpa_tanggal_selesai_memakai_tanggal_mulai(): void
    {
        Event::create([
            'jenis_id'        => Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail()->id,
            'kab_kota_id'     => KabKota::first()->id,
            'nama'            => 'Sehari Saja',
            'tahun'           => 2026,
            'skala_id'        => Skala::where('nama', 'Provinsi')->first()->id,
            'jenis_event'     => 'perlombaan',
            'penyelenggara'   => 'Dispora Jawa Timur',
            'tanggal_mulai'   => '2026-09-19',
            'tanggal_selesai' => null,
            'status'          => 'aktif',
            'approval_status' => 'approved',
        ]);

        $event = collect(app(PublicDomainService::class)->kalenderAgenda()['event'])
            ->firstWhere('nama', 'Sehari Saja');

        $this->assertSame('2026-09-19', $event['mulai']);
        $this->assertSame('2026-09-19', $event['selesai']);
    }

    // ── Tampilan beranda ─────────────────────────────────────────

    public function test_beranda_menampilkan_kalender_meski_tanpa_agenda(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Agenda Kegiatan', false)
            ->assertSee('id="kalenderGrid"', false)
            ->assertSee('Belum ada agenda mendatang', false);
    }

    public function test_beranda_memuat_bulan_berjalan_pada_judul_kalender(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('September 2026', false);
    }

    public function test_beranda_mengirim_event_disetujui_ke_kalender_dan_menyembunyikan_yang_belum(): void
    {
        $this->buatEvent('Tampil Di Kalender', 'approved', 'aktif', '2026-09-20', '2026-09-21');
        $this->buatEvent('Tidak Boleh Tampil', 'pending', 'aktif', '2026-09-20', '2026-09-21');

        $this->get('/')
            ->assertOk()
            ->assertSee('Tampil Di Kalender', false)
            ->assertDontSee('Tidak Boleh Tampil', false);
    }

    public function test_panel_bawaan_beranda_hanya_memuat_agenda_mendatang(): void
    {
        $this->buatEvent('Mendatang Sah', 'approved', 'aktif', '2026-09-20', '2026-09-21');
        $this->buatEvent('Batal Tapi Approved', 'approved', 'dibatalkan', '2026-09-22', '2026-09-23');

        $isi = $this->get('/')->assertOk()->getContent();

        $posisiPanel = strpos($isi, 'id="agendaDaftar"');
        $this->assertNotFalse($posisiPanel);

        $panel = substr($isi, $posisiPanel, 2600);

        $this->assertStringContainsString('Mendatang Sah', $panel);
        $this->assertStringNotContainsString('Batal Tapi Approved', $panel,
            'Event dibatalkan tidak boleh dipromosikan sebagai agenda mendatang.');
    }
}
