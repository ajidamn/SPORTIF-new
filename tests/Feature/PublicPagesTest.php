<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Peran;
use App\Models\Skala;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tahap 3–5 — halaman publik yang dipindahkan ke layout baru, ditambah
 * /agenda dan /cabang-olahraga.
 *
 * Yang diuji adalah perilakunya: penyaring yang tidak dikenali menahan hasil,
 * agenda hanya memuat event yang disetujui, daftar cabor mengikuti bidang,
 * dan alamat lama tetap hidup. Bukan kelas CSS-nya.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
    }

    private function jenisPrestasi(): Jenis
    {
        return Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
    }

    private function buatEvent(string $nama, string $approval, string $status, string $mulai): Event
    {
        return Event::create([
            'jenis_id'        => $this->jenisPrestasi()->id,
            'kab_kota_id'     => KabKota::first()->id,
            'nama'            => $nama,
            'tahun'           => (int) substr($mulai, 0, 4),
            'skala_id'        => Skala::where('nama', 'Provinsi')->first()->id,
            'jenis_event'     => 'perlombaan',
            'penyelenggara'   => 'Dispora Jawa Timur',
            'lokasi_kegiatan' => 'Surabaya',
            'tanggal_mulai'   => $mulai,
            'tanggal_selesai' => $mulai,
            'status'          => $status,
            'approval_status' => $approval,
        ]);
    }

    // ── /agenda ──────────────────────────────────────────────────

    public function test_agenda_publik_hanya_memuat_event_yang_disetujui(): void
    {
        $this->buatEvent('Kejuaraan Disetujui Uji', 'approved', 'aktif', '2026-03-01');
        $this->buatEvent('Kejuaraan Menunggu Uji', 'pending', 'aktif', '2026-03-02');
        $this->buatEvent('Kejuaraan Ditolak Uji', 'rejected', 'aktif', '2026-03-03');

        $respons = $this->get('/agenda')->assertOk();

        $respons->assertSee('Kejuaraan Disetujui Uji', false);
        $respons->assertDontSee('Kejuaraan Menunggu Uji', false);
        $respons->assertDontSee('Kejuaraan Ditolak Uji', false);
    }

    public function test_event_dibatalkan_tetap_terdaftar_tetapi_bukan_agenda_mendatang(): void
    {
        $batal = $this->buatEvent('Kejuaraan Dibatalkan Uji', 'approved', 'dibatalkan',
            now()->addMonth()->toDateString());
        $jalan = $this->buatEvent('Kejuaraan Mendatang Uji', 'approved', 'aktif',
            now()->addMonth()->toDateString());

        $respons = $this->get('/agenda')->assertOk();

        // Keduanya terdaftar; hanya yang berjalan yang masuk agenda mendatang.
        $respons->assertSee('Kejuaraan Dibatalkan Uji', false);
        $respons->assertSee('Kejuaraan Mendatang Uji', false);

        $mendatang = $respons->viewData('mendatang');
        $nama = $mendatang['item']->pluck('nama');

        $this->assertTrue($nama->contains('Kejuaraan Mendatang Uji'));
        $this->assertFalse($nama->contains('Kejuaraan Dibatalkan Uji'));
    }

    public function test_agenda_menahan_hasil_untuk_bidang_tidak_dikenal(): void
    {
        $this->buatEvent('Kejuaraan Tahan Uji', 'approved', 'aktif', '2026-04-01');

        $respons = $this->get('/agenda?domain=bidang-karangan')->assertOk();

        $respons->assertDontSee('Kejuaraan Tahan Uji', false);
        $respons->assertSee('Daftar tidak ditampilkan', false);
    }

    // ── /cabang-olahraga ─────────────────────────────────────────

    public function test_daftar_cabor_mengikuti_bidang_yang_dipilih(): void
    {
        $prestasi  = Cabor::create(['nama' => 'Cabor Prestasi Uji',  'tipe' => 'olahraga_prestasi']);
        $masyarakat = Cabor::create(['nama' => 'Cabor Masyarakat Uji', 'tipe' => 'olahraga_masyarakat']);

        $this->get('/cabang-olahraga?domain=olahraga-prestasi')
            ->assertOk()
            ->assertSee($prestasi->nama, false)
            ->assertDontSee($masyarakat->nama, false);

        $this->get('/cabang-olahraga?domain=olahraga-masyarakat')
            ->assertOk()
            ->assertSee($masyarakat->nama, false)
            ->assertDontSee($prestasi->nama, false);
    }

    public function test_bidang_tanpa_pemetaan_cabor_tidak_menampilkan_seluruh_cabor(): void
    {
        $cabor = Cabor::create(['nama' => 'Cabor Bocor Uji', 'tipe' => 'olahraga_prestasi']);

        // Kepemudaan tidak punya cabor_tipe: daftarnya ditahan, bukan dibuka penuh.
        $this->get('/cabang-olahraga?domain=kepemudaan')
            ->assertOk()
            ->assertDontSee($cabor->nama, false)
            ->assertSee('Data belum tersedia', false);
    }

    public function test_cabor_menahan_hasil_untuk_bidang_tidak_dikenal(): void
    {
        $cabor = Cabor::create(['nama' => 'Cabor Tahan Uji', 'tipe' => 'olahraga_prestasi']);

        $this->get('/cabang-olahraga?domain=bidang-karangan')
            ->assertOk()
            ->assertDontSee($cabor->nama, false)
            ->assertSee('Daftar tidak ditampilkan', false);
    }

    // ── /data-orang ──────────────────────────────────────────────

    private function buatOrang(string $nama, ?string $peranNama = null): Orang
    {
        $orang = Orang::create([
            'sportif_id' => 'UJI-' . substr(md5($nama), 0, 6),
            'nama'       => $nama,
            'nik'        => '3578010101900001',
            'gender'     => 'L',
            'telp'       => '081200000123',
            'alamat'     => 'Jalan Uji Rahasia 9',
            'tgl_lahir'  => '1990-01-01',
            'domisili_id'=> KabKota::first()->id,
            'is_active'  => true,
        ]);

        if ($peranNama) {
            $peran = Peran::where('jenis_id', $this->jenisPrestasi()->id)
                ->where('nama', $peranNama)->first();

            if ($peran) {
                OrangStatus::create([
                    'orang_id'  => $orang->id,
                    'jenis_id'  => $this->jenisPrestasi()->id,
                    'peran_id'  => $peran->id,
                    'is_active' => true,
                ]);
            }
        }

        return $orang;
    }

    public function test_halaman_data_orang_tidak_memuat_identitas_pribadi(): void
    {
        $this->buatOrang('Insan Uji Publik');

        $respons = $this->get('/data-orang')->assertOk();

        $respons->assertSee('Insan Uji Publik', false);
        $respons->assertDontSee('3578010101900001', false);
        $respons->assertDontSee('081200000123', false);
        $respons->assertDontSee('Jalan Uji Rahasia 9', false);
    }

    public function test_detail_insan_publik_tidak_membocorkan_nik_dan_kontak(): void
    {
        $orang = $this->buatOrang('Insan Detail Uji');

        $respons = $this->getJson("/api/v1/public/orang/{$orang->id}")->assertOk();

        foreach (['nik', 'telp', 'alamat', 'tgl_lahir', 'tinggi', 'berat', 'foto'] as $kolom) {
            $this->assertArrayNotHasKey($kolom, $respons->json());
        }

        $mentah = $respons->getContent();
        $this->assertStringNotContainsString('3578010101900001', $mentah);
        $this->assertStringNotContainsString('081200000123', $mentah);
        $this->assertStringNotContainsString('Jalan Uji Rahasia 9', $mentah);
        $this->assertSame('Insan Detail Uji', $respons->json('nama'));
    }

    public function test_daftar_insan_publik_tidak_mengirim_nik(): void
    {
        $this->buatOrang('Insan Daftar Uji');

        $respons = $this->getJson('/api/v1/public/orang')->assertOk();
        $mentah  = $respons->getContent();

        $this->assertStringNotContainsString('3578010101900001', $mentah);
        $this->assertStringNotContainsString('"nik"', $mentah);
        $this->assertStringContainsString('Insan Daftar Uji', $mentah);
    }

    public function test_data_orang_menahan_hasil_untuk_bidang_tidak_dikenal(): void
    {
        $this->buatOrang('Insan Tahan Uji');

        $this->get('/data-orang?domain=bidang-karangan')
            ->assertOk()
            ->assertDontSee('Insan Tahan Uji', false)
            ->assertSee('Daftar tidak ditampilkan', false);
    }

    public function test_data_orang_menahan_hasil_untuk_cabor_tidak_dikenal(): void
    {
        $this->buatOrang('Insan Cabor Uji');

        $this->get('/data-orang?cabor=99999')
            ->assertOk()
            ->assertDontSee('Insan Cabor Uji', false)
            ->assertSee('Daftar tidak ditampilkan', false);
    }

    public function test_penyaring_peran_data_orang_benar_benar_menyaring(): void
    {
        $atlet   = $this->buatOrang('Atlet Saring Uji', 'Atlet');
        $pelatih = $this->buatOrang('Pelatih Saring Uji', 'Pelatih');

        $respons = $this->get('/data-orang?domain=olahraga-prestasi&peran=atlet')->assertOk();

        $respons->assertSee($atlet->nama, false);
        $respons->assertDontSee($pelatih->nama, false);
    }

    // ── /organisasi ──────────────────────────────────────────────

    public function test_daftar_organisasi_publik_tidak_mengirim_kontak(): void
    {
        $organisasi = \App\Models\Organisasi::create([
            'jenis_id'   => $this->jenisPrestasi()->id,
            'nama'       => 'Organisasi Kontak Uji',
            'status'     => 'Aktif',
            'kab_kota_id'=> KabKota::first()->id,
            'narahubung' => 'Narahubung Rahasia Org',
            'telp'       => '081200000777',
            'email'      => 'rahasia@contoh.test',
        ]);

        $halaman = $this->get('/organisasi')->assertOk();
        $halaman->assertSee('Organisasi Kontak Uji', false);
        $halaman->assertDontSee('Narahubung Rahasia Org', false);
        $halaman->assertDontSee('081200000777', false);
        $halaman->assertDontSee('rahasia@contoh.test', false);

        $detail = $this->getJson("/api/v1/public/organisasi/{$organisasi->id}")->assertOk();
        foreach (['narahubung', 'telp', 'email'] as $kolom) {
            $this->assertArrayNotHasKey($kolom, $detail->json());
        }

        $daftar = $this->getJson('/api/v1/public/organisasi')->assertOk();
        $this->assertStringNotContainsString('Narahubung Rahasia Org', $daftar->getContent());
        $this->assertStringNotContainsString('081200000777', $daftar->getContent());
    }

    // ── URL lama dan halaman pelengkap ───────────────────────────

    public function test_landingpage2_dialihkan_permanen_ke_beranda(): void
    {
        $this->get('/landingpage2')
            ->assertStatus(301)
            ->assertRedirect('/');
    }

    public function test_alamat_publik_lama_tetap_hidup(): void
    {
        foreach (['/', '/data-orang', '/prasarana', '/organisasi', '/informasi'] as $alamat) {
            $this->get($alamat)->assertOk();
        }
    }

    public function test_halaman_baru_dapat_diakses(): void
    {
        foreach (['/agenda', '/cabang-olahraga'] as $alamat) {
            $this->get($alamat)->assertOk();
        }
    }

    public function test_halaman_404_memakai_tema_publik(): void
    {
        // Halaman 404 harus menawarkan jalan keluar ke halaman publik yang ada,
        // bukan berhenti sebagai halaman kosong.
        $this->get('/alamat-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan', false)
            ->assertSee(route('agenda.public'), false);
    }

    public function test_paginasi_publik_membawa_penyaring_pada_tautannya(): void
    {
        // 25 insan memaksa halaman kedua pada paginasi 20 per halaman.
        for ($i = 1; $i <= 25; $i++) {
            $this->buatOrang('Insan Paginasi Uji ' . $i, 'Atlet');
        }

        $respons = $this->get('/data-orang?domain=olahraga-prestasi&peran=atlet')->assertOk();

        $daftar = $respons->viewData('hasil')['data'];
        $this->assertTrue($daftar->hasPages());
        $this->assertStringContainsString('domain=olahraga-prestasi', $daftar->nextPageUrl());
        $this->assertStringContainsString('peran=atlet', $daftar->nextPageUrl());
    }

    // ── Detail kegiatan /agenda/{event} ──────────────────────────

    private function buatRiwayat(Event $event, Orang $orang, array $ganti = []): \App\Models\RiwayatEvent
    {
        return \App\Models\RiwayatEvent::create(array_merge([
            'event_id' => $event->id,
            'orang_id' => $orang->id,
            'kategori' => '100 meter Putra',
        ], $ganti));
    }

    public function test_detail_kegiatan_hanya_terbuka_untuk_event_yang_disetujui(): void
    {
        $disetujui = $this->buatEvent('Kejuaraan Detail Disetujui', 'approved', 'aktif', '2026-05-01');
        $menunggu  = $this->buatEvent('Kejuaraan Detail Menunggu', 'pending', 'aktif', '2026-05-02');
        $ditolak   = $this->buatEvent('Kejuaraan Detail Ditolak', 'rejected', 'aktif', '2026-05-03');

        $this->get("/agenda/{$disetujui->id}")->assertOk()->assertSee('Kejuaraan Detail Disetujui', false);

        // Menebak id lewat URL langsung tidak membuka kegiatan yang belum disetujui.
        $this->get("/agenda/{$menunggu->id}")->assertNotFound();
        $this->get("/agenda/{$ditolak->id}")->assertNotFound();
    }

    public function test_detail_kegiatan_dibatalkan_tetap_terbuka_dan_ditandai(): void
    {
        $batal = $this->buatEvent('Kejuaraan Detail Dibatalkan', 'approved', 'dibatalkan',
            now()->addMonth()->toDateString());

        $this->get("/agenda/{$batal->id}")
            ->assertOk()
            ->assertSee('Dibatalkan', false);

        // Tetap dikecualikan dari agenda mendatang.
        $mendatang = $this->get('/agenda')->viewData('mendatang');
        $this->assertFalse($mendatang['item']->pluck('nama')->contains('Kejuaraan Detail Dibatalkan'));
    }

    public function test_bentuk_penyajian_mengikuti_penanda_jenis_event(): void
    {
        $lomba = $this->buatEvent('Kejuaraan Bentuk Lomba', 'approved', 'aktif', '2026-06-01');
        $lomba->update(['jenis_event' => 'perlombaan']);

        $latih = $this->buatEvent('Pelatihan Bentuk Latih', 'approved', 'aktif', '2026-06-02');
        $latih->update(['jenis_event' => 'pelatihan']);

        // 'multi event' hanya menyatakan struktur cabor, bukan lomba/pelatihan.
        $netral = $this->buatEvent('Kegiatan Bentuk Netral', 'approved', 'aktif', '2026-06-03');
        $netral->update(['jenis_event' => 'multi event']);

        $orang = $this->buatOrang('Peserta Bentuk Uji');
        foreach ([$lomba, $latih, $netral] as $e) {
            $this->buatRiwayat($e, $orang);
        }

        $this->get("/agenda/{$lomba->id}")->assertOk()->assertSee('Peserta dan Perolehan Medali', false);
        $this->get("/agenda/{$latih->id}")->assertOk()->assertSee('Peserta Pelatihan', false);
        $this->get("/agenda/{$netral->id}")->assertOk()->assertSee('Peserta dan Hasil Kegiatan', false);
    }

    public function test_detail_kegiatan_tidak_membocorkan_identitas_peserta(): void
    {
        $event = $this->buatEvent('Kejuaraan Payload Uji', 'approved', 'aktif', '2026-07-01');
        $orang = $this->buatOrang('Peserta Payload Uji');
        $this->buatRiwayat($event, $orang, ['medali' => 'emas', 'prestasi' => 'juara 1']);

        $respons = $this->get("/agenda/{$event->id}")->assertOk();

        $respons->assertSee('Peserta Payload Uji', false);
        $respons->assertDontSee('3578010101900001', false);
        $respons->assertDontSee('081200000123', false);
        $respons->assertDontSee('Jalan Uji Rahasia 9', false);
    }

    public function test_kontingen_memakai_data_kegiatan_bukan_domisili_orang(): void
    {
        $domisili  = KabKota::orderBy('id')->first();
        $kontingen = KabKota::orderBy('id')->skip(1)->first();
        $this->assertNotSame($domisili->id, $kontingen->id, 'Butuh dua kab/kota berbeda.');

        $event = $this->buatEvent('Kejuaraan Kontingen Uji', 'approved', 'aktif', '2026-08-01');
        $orang = $this->buatOrang('Peserta Kontingen Uji');   // domisili = kab/kota pertama
        $this->buatRiwayat($event, $orang, ['kab_kota_id' => $kontingen->id]);

        $respons = $this->get("/agenda/{$event->id}")->assertOk();

        $baris = $respons->viewData('hasil')['data']->first();
        $this->assertSame($kontingen->id, $baris->kab_kota_id);
        $this->assertSame($kontingen->name, $baris->kab_kota->name);
        $this->assertNotSame($orang->domisili_id, $baris->kab_kota_id);
    }

    public function test_hasil_yang_belum_dicatat_tidak_dianggap_kemenangan(): void
    {
        $event = $this->buatEvent('Kegiatan Tanpa Hasil Uji', 'approved', 'aktif', '2026-08-10');
        $orang = $this->buatOrang('Peserta Tanpa Hasil Uji');
        $this->buatRiwayat($event, $orang);   // tanpa medali, tanpa prestasi

        $respons = $this->get("/agenda/{$event->id}")->assertOk();

        $respons->assertSee('Hasil belum dicatat', false);
        $respons->assertDontSee('Emas', false);
        $respons->assertDontSee('juara 1', false);

        // Rekap medali tetap nol, tidak menghitung peserta sebagai pemenang.
        $this->assertSame(['emas' => 0, 'perak' => 0, 'perunggu' => 0], $respons->viewData('rekapMedali'));
    }

    public function test_pencarian_peserta_menyaring_baris_kegiatan(): void
    {
        $event = $this->buatEvent('Kejuaraan Cari Peserta Uji', 'approved', 'aktif', '2026-08-20');
        $ada   = $this->buatOrang('Peserta Dicari Uji');
        $lain  = $this->buatOrang('Peserta Lain Uji');
        $this->buatRiwayat($event, $ada);
        $this->buatRiwayat($event, $lain);

        $respons = $this->get("/agenda/{$event->id}?q=Dicari")->assertOk();

        $respons->assertSee('Peserta Dicari Uji', false);
        $respons->assertDontSee('Peserta Lain Uji', false);
        $this->assertSame(1, $respons->viewData('hasil')['data']->total());
    }

    public function test_rekap_medali_menghitung_baris_yang_benar_benar_bermedali(): void
    {
        $event = $this->buatEvent('Kejuaraan Rekap Uji', 'approved', 'aktif', '2026-08-25');

        foreach ([['emas', 2], ['perak', 1], ['perunggu', 3]] as [$medali, $jumlah]) {
            for ($i = 0; $i < $jumlah; $i++) {
                $this->buatRiwayat($event, $this->buatOrang("Peraih {$medali} {$i} Uji"), ['medali' => $medali]);
            }
        }
        // Peserta tanpa medali tidak boleh ikut terhitung.
        $this->buatRiwayat($event, $this->buatOrang('Peserta Tanpa Medali Uji'));

        $rekap = $this->get("/agenda/{$event->id}")->assertOk()->viewData('rekapMedali');

        $this->assertSame(['emas' => 2, 'perak' => 1, 'perunggu' => 3], $rekap);
    }

    public function test_nama_kegiatan_pada_daftar_menautkan_halaman_detail(): void
    {
        $event = $this->buatEvent('Kejuaraan Tautan Uji', 'approved', 'aktif', '2026-09-01');

        $this->get('/agenda')
            ->assertOk()
            ->assertSee(route('agenda.show', $event->id), false);
    }

    // ── Logo dan label wilayah ───────────────────────────────────

    public function test_kartu_organisasi_memakai_logo_dan_label_provinsi(): void
    {
        $provinsi = \App\Models\Organisasi::create([
            'jenis_id'    => $this->jenisPrestasi()->id,
            'nama'        => 'Organisasi Provinsi Logo Uji',
            'status'      => 'Aktif',
            'skala_id'    => Skala::where('nama', 'Provinsi')->first()->id,
            'kab_kota_id' => null,
            'logo'        => 'organisasi/uji-logo.webp',
        ]);

        $daerah = \App\Models\Organisasi::create([
            'jenis_id'    => $this->jenisPrestasi()->id,
            'nama'        => 'Organisasi Daerah Logo Uji',
            'status'      => 'Aktif',
            'skala_id'    => Skala::where('nama', 'Daerah')->first()->id,
            'kab_kota_id' => KabKota::first()->id,
        ]);

        $respons = $this->get('/organisasi')->assertOk();

        $respons->assertSee('storage/organisasi/uji-logo.webp', false);
        // Skala Provinsi memakai label wilayah "Jawa Timur"…
        $respons->assertSee('Jawa Timur', false);
        // …sedangkan organisasi kabupaten/kota memakai wilayah aslinya.
        $respons->assertSee(KabKota::first()->name, false);

        // Data wilayah yang tersimpan tidak diubah oleh aturan tampilan itu.
        $this->assertNull($provinsi->fresh()->kab_kota_id);
        $this->assertSame(KabKota::first()->id, $daerah->fresh()->kab_kota_id);
    }

    public function test_detail_organisasi_publik_mengirim_logo_dan_wilayah(): void
    {
        $organisasi = \App\Models\Organisasi::create([
            'jenis_id' => $this->jenisPrestasi()->id,
            'nama'     => 'Organisasi Payload Logo Uji',
            'status'   => 'Aktif',
            'skala_id' => Skala::where('nama', 'Provinsi')->first()->id,
            'logo'     => 'organisasi/uji-payload.webp',
        ]);

        $respons = $this->getJson("/api/v1/public/organisasi/{$organisasi->id}")->assertOk();

        $this->assertStringContainsString('storage/organisasi/uji-payload.webp', $respons->json('logo'));
        $this->assertSame('Jawa Timur', $respons->json('wilayah'));
        foreach (['narahubung', 'telp', 'email'] as $kolom) {
            $this->assertArrayNotHasKey($kolom, $respons->json());
        }
    }

    public function test_kartu_cabor_memakai_logo_bila_kolomnya_terisi(): void
    {
        Cabor::create(['nama' => 'Cabor Berlogo Uji', 'tipe' => 'olahraga_prestasi', 'logo' => 'cabor/uji.webp']);
        Cabor::create(['nama' => 'Cabor Tanpa Logo Uji', 'tipe' => 'olahraga_prestasi']);

        $respons = $this->get('/cabang-olahraga?q=Uji')->assertOk();

        $respons->assertSee('storage/cabor/uji.webp', false);
        $respons->assertSee('Cabor Tanpa Logo Uji', false);
    }

    // ── Data Orang: nama sebagai pemicu detail ───────────────────

    public function test_nama_insan_menjadi_pemicu_detail_dan_kolom_aksi_dihapus(): void
    {
        $orang = $this->buatOrang('Insan Pemicu Uji');

        $respons = $this->get('/data-orang')->assertOk();

        // Pemicu membawa id yang benar dan tidak ada lagi tombol terpisah.
        $respons->assertSee('data-orang="' . $orang->id . '"', false);
        $respons->assertDontSee('Lihat Detail', false);
    }
}
