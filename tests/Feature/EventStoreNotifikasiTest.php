<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Skala;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi untuk kegagalan "Route [events.peserta] not defined" saat menyimpan
 * event melalui modal Tambah Data.
 *
 * Berjalan pada database tes terisolasi (phpunit.xml memaksa sqlite :memory:),
 * bukan pada sportif_db.
 */
class EventStoreNotifikasiTest extends TestCase
{
    use \Tests\Feature\Concerns\MelengkapiCakupanUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed');

        // Penanda sirkuit broadcast bersifat statis, jadi direset antar tes.
        \App\Providers\AppServiceProvider::$broadcastGagal = false;
        \App\Providers\AppServiceProvider::$broadcastDilewati = 0;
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

    /** Payload persis seperti pada tangkapan layar: Pelatihan, skala Provinsi. */
    private function payloadPelatihan(array $tambahan = []): array
    {
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skala = Skala::where('nama', 'Provinsi')->firstOrFail();

        return array_merge([
            'jenis_id'        => $jenis->id,
            'nama'            => 'Pelatihan Pelatih Muda Jawa Timur',
            'tahun'           => 2026,
            'skala_id'        => $skala->id,
            'jenis_event'     => 'pelatihan',
            'penyelenggara'   => 'Dinas Kepemudaan dan Olahraga',
            'lokasi_kegiatan' => 'Balai Latihan Kerja Kec. Singosari',
            'tanggal_mulai'   => '2026-07-20',
            'tanggal_selesai' => '2026-07-22',
            'status'          => 'aktif',
        ], $tambahan);
    }

    /**
     * Penerima notifikasi harus benar-benar ada: Notification::send() pada
     * koleksi kosong tidak pernah memanggil toArray(), sehingga bug rute tidak
     * muncul. Inilah sebabnya kegagalan hanya terlihat di lingkungan berisi.
     */
    private function buatPenerima(int $jenisId): User
    {
        return $this->buatUser('Admin Dispora Provinsi', [
            'jenis_id' => $jenisId,
            'email'    => 'penerima.' . uniqid() . '@sportif.test',
        ]);
    }

    public function test_simpan_event_pelatihan_skala_provinsi_berhasil(): void
    {
        $pembuat = $this->buatUser('Admin Dispora Provinsi');
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        $respons = $this->actAs($pembuat)->postJson('/api/v1/events', $payload);

        $respons->assertStatus(201);
        $this->assertSame(1, Event::where('nama', $payload['nama'])->count());

        $event = Event::where('nama', $payload['nama'])->firstOrFail();
        $this->assertSame('pelatihan', $event->jenis_event);
        $this->assertSame('approved', $event->approval_status);
        $respons->assertJsonPath('id', $event->id);
    }

    public function test_notifikasi_menautkan_halaman_peserta_yang_benar_benar_ada(): void
    {
        $pembuat = $this->buatUser('Admin Dispora Provinsi');
        $payload = $this->payloadPelatihan();
        $penerima = $this->buatPenerima($payload['jenis_id']);

        $this->actAs($pembuat)->postJson('/api/v1/events', $payload)->assertStatus(201);

        $event = Event::where('nama', $payload['nama'])->firstOrFail();

        $notifikasi = DB::table('notifications')
            ->where('notifiable_id', $penerima->id)
            ->orderByDesc('created_at')
            ->first();

        $this->assertNotNull($notifikasi, 'Notifikasi event baru harus tersimpan.');

        $data = json_decode($notifikasi->data, true);
        $this->assertSame('event_created', $data['type']);
        $this->assertSame(
            route('admin.events.peserta', $event->id),
            $data['url'],
            'URL notifikasi harus memakai named route yang benar-benar terdaftar.'
        );
        $this->assertStringContainsString("/admin/events/{$event->id}/peserta", $data['url']);
    }

    public function test_relasi_cabor_tersimpan_konsisten(): void
    {
        $pembuat = $this->buatUser('Admin Dispora Provinsi');
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        $cabor = Cabor::take(2)->pluck('id');
        $this->assertGreaterThan(0, $cabor->count(), 'Prasyarat: seeder menyediakan cabor.');

        $this->actAs($pembuat)
            ->postJson('/api/v1/events', $payload + ['cabor_ids' => $cabor->all()])
            ->assertStatus(201);

        $event = Event::where('nama', $payload['nama'])->firstOrFail();
        $this->assertEqualsCanonicalizing($cabor->all(), $event->cabors()->pluck('cabors.id')->all());
        $this->assertSame($cabor->count(), DB::table('cabor_event')->where('event_id', $event->id)->count());
    }

    public function test_percobaan_ulang_tidak_menghasilkan_duplikasi(): void
    {
        $pembuat = $this->buatUser('Admin Dispora Provinsi');
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        $this->actAs($pembuat)->postJson('/api/v1/events', $payload)->assertStatus(201);
        $this->actAs($pembuat)->postJson('/api/v1/events', $payload)->assertStatus(422);

        $this->assertSame(1, Event::where('nama', $payload['nama'])->count());
    }

    public function test_event_pending_dari_kab_kota_juga_tersimpan(): void
    {
        $wilayah = KabKota::firstOrFail();
        $pembuat = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah->id]);
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        $respons = $this->actAs($pembuat)->postJson('/api/v1/events', $payload);

        $respons->assertStatus(201);
        $event = Event::where('nama', $payload['nama'])->firstOrFail();
        $this->assertSame('pending', $event->approval_status, 'Skala di atas Daerah dari kab/kota harus menunggu persetujuan.');
        $this->assertSame($wilayah->id, $event->kab_kota_id);
    }

    public function test_persetujuan_event_tidak_gagal_karena_notifikasi(): void
    {
        $wilayah = KabKota::firstOrFail();
        $pembuat = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah->id]);
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        $this->actAs($pembuat)->postJson('/api/v1/events', $payload)->assertStatus(201);
        $event = Event::where('nama', $payload['nama'])->firstOrFail();

        $penyetuju = $this->buatUser('Admin Dispora Provinsi');
        $respons = $this->actAs($penyetuju)->postJson("/api/v1/events/{$event->id}/approve");

        $respons->assertStatus(200);
        $this->assertSame('approved', $event->fresh()->approval_status);
    }

    /**
     * Notifikasi kini dikirim di luar transaksi. Kegagalan apa pun di sana
     * tidak boleh membatalkan event yang sudah ter-commit, dan tidak boleh
     * membuat antarmuka menyatakan penyimpanan gagal.
     */
    public function test_kegagalan_notifikasi_tidak_membatalkan_event_yang_sudah_tersimpan(): void
    {
        $pembuat = $this->buatUser('Admin Dispora Provinsi');
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        \Illuminate\Support\Facades\Notification::shouldReceive('send')
            ->andThrow(new \RuntimeException('kanal notifikasi sedang bermasalah'));

        $respons = $this->actAs($pembuat)->postJson('/api/v1/events', $payload);

        $respons->assertStatus(201);
        $this->assertSame(
            1,
            Event::where('nama', $payload['nama'])->count(),
            'Event harus tetap tersimpan walau notifikasinya gagal.'
        );
        $this->assertSame(1, DB::table('event_edit_logs')->count());
    }

    public function test_kegagalan_notifikasi_tidak_membatalkan_persetujuan(): void
    {
        $wilayah = KabKota::firstOrFail();
        $pembuat = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah->id]);
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        $this->actAs($pembuat)->postJson('/api/v1/events', $payload)->assertStatus(201);
        $event = Event::where('nama', $payload['nama'])->firstOrFail();

        \Illuminate\Support\Facades\Notification::shouldReceive('send')
            ->andThrow(new \RuntimeException('kanal notifikasi sedang bermasalah'));

        $penyetuju = $this->buatUser('Admin Dispora Provinsi');
        $this->actAs($penyetuju)->postJson("/api/v1/events/{$event->id}/approve")->assertStatus(200);

        $this->assertSame('approved', $event->fresh()->approval_status);
    }

    /**
     * Server websocket yang mati pernah membuat penyimpanan terlihat gagal:
     * tiap penerima memicu satu panggilan broadcast sinkron yang baru menyerah
     * setelah batas waktu, sehingga request menembus max_execution_time padahal
     * event sudah ter-commit.
     *
     * Sesudah perbaikan, kegagalan pertama mematikan percobaan berikutnya pada
     * permintaan yang sama.
     */
    public function test_websocket_mati_hanya_dicoba_sekali_dan_event_tetap_tersimpan(): void
    {
        $pembuat = $this->buatUser('Admin Dispora Provinsi');
        $payload = $this->payloadPelatihan();

        // Beberapa penerima, supaya terlihat bedanya satu percobaan vs per orang.
        foreach (range(1, 4) as $i) {
            $this->buatPenerima($payload['jenis_id']);
        }

        $percobaan = 0;
        $tiruan = \Mockery::mock(\Illuminate\Contracts\Broadcasting\Factory::class);
        $tiruan->shouldReceive('queue')->andReturnUsing(function () use (&$percobaan) {
            $percobaan++;
            throw new \RuntimeException('cURL error 7: Failed to connect to 127.0.0.1 port 8080');
        });
        $this->app->instance(\Illuminate\Contracts\Broadcasting\Factory::class, $tiruan);

        $respons = $this->actAs($pembuat)->postJson('/api/v1/events', $payload);

        $respons->assertStatus(201);
        $this->assertSame(
            1,
            Event::where('nama', $payload['nama'])->count(),
            'Event harus tetap tersimpan walau server websocket mati.'
        );
        $this->assertSame(
            1,
            $percobaan,
            'Broadcast hanya boleh dicoba sekali per permintaan; sisanya dilewati.'
        );
        $this->assertGreaterThan(
            0,
            \App\Providers\AppServiceProvider::$broadcastDilewati,
            'Penerima berikutnya harus tercatat dilewati, bukan ikut menunggu batas waktu.'
        );

        // Notifikasi di basis data tetap tersimpan untuk seluruh penerima —
        // yang dilewati hanya dorongan realtime-nya. Jumlah penerima jauh lebih
        // besar daripada jumlah percobaan broadcast, dan justru itulah inti
        // perbaikannya: dahulu tiap penerima menanggung satu batas waktu.
        $jumlahNotifikasi = DB::table('notifications')->count();
        $this->assertGreaterThan(4, $jumlahNotifikasi, 'Seluruh penerima tetap mendapat notifikasi basis data.');
        $this->assertSame(
            $jumlahNotifikasi - 1,
            \App\Providers\AppServiceProvider::$broadcastDilewati,
            'Setiap penerima sesudah kegagalan pertama harus dilewati.'
        );
    }

    /** Membuka halaman peserta lewat guard web, seperti klik dari notifikasi. */
    private function bukaHalamanPeserta(User $user, Event $event)
    {
        return $this->actingAs($user, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ])->get(route('admin.events.peserta', $event->id));
    }

    private function buatEventDiWilayah(int $wilayahId): Event
    {
        $event = Event::create([
            'nama'          => 'Pelatihan Wilayah ' . uniqid(),
            'jenis_id'      => Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail()->id,
            'kab_kota_id'   => $wilayahId,
            'skala_id'      => Skala::where('nama', 'Daerah')->firstOrFail()->id,
            'jenis_event'   => 'pelatihan',
            'penyelenggara' => 'Dispora',
            'tanggal_mulai' => now(),
        ]);

        return $event;
    }

    public function test_admin_wilayah_lain_tidak_dapat_membuka_halaman_peserta(): void
    {
        $wilayah = KabKota::orderBy('id')->take(2)->get();
        $eventDiA = $this->buatEventDiWilayah($wilayah[0]->id);

        $adminB = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah[1]->id]);

        $this->bukaHalamanPeserta($adminB, $eventDiA)->assertNotFound();
    }

    public function test_admin_wilayah_sendiri_dapat_membuka_halaman_peserta(): void
    {
        $wilayah = KabKota::firstOrFail();
        $event = $this->buatEventDiWilayah($wilayah->id);

        $adminA = $this->buatUser('Admin Dispora Kab/Kota', ['kab_kota_id' => $wilayah->id]);

        $this->bukaHalamanPeserta($adminA, $event)->assertOk();
    }

    public function test_kepala_dinas_membuka_halaman_peserta_sebagai_hanya_baca(): void
    {
        $wilayah = KabKota::firstOrFail();
        $event = $this->buatEventDiWilayah($wilayah->id);

        $kepala = $this->buatUser('Kepala Dinas Kab/Kota', ['kab_kota_id' => $wilayah->id]);

        $this->bukaHalamanPeserta($kepala, $event)
            ->assertOk()
            ->assertViewHas('isReadOnly', true);
    }

    public function test_tamu_diarahkan_ke_login_bukan_diberi_halaman_peserta(): void
    {
        $event = $this->buatEventDiWilayah(KabKota::firstOrFail()->id);

        $this->get(route('admin.events.peserta', $event->id))
            ->assertRedirect(route('admin.login'));
    }

    public function test_pengguna_tanpa_mfa_diarahkan_ke_setup_sebelum_halaman_peserta(): void
    {
        $wilayah = KabKota::firstOrFail();
        $event = $this->buatEventDiWilayah($wilayah->id);

        $tanpaMfa = User::factory()->create([
            'email'            => 'tanpamfa.' . uniqid() . '@sportif.test',
            'is_active'        => true,
            'kab_kota_id'      => $wilayah->id,
            'google2fa_secret' => null,
        ]);
        $tanpaMfa->assignRole('Admin Dispora Kab/Kota');

        $this->actingAs($tanpaMfa->refresh(), 'web')
            ->get(route('admin.events.peserta', $event->id))
            ->assertRedirect(route('admin.mfa.setup'));
    }

    public function test_halaman_peserta_dapat_dibuka_pembuat_event(): void
    {
        $pembuat = $this->buatUser('Admin Dispora Provinsi');
        $payload = $this->payloadPelatihan();
        $this->buatPenerima($payload['jenis_id']);

        $this->actAs($pembuat)->postJson('/api/v1/events', $payload)->assertStatus(201);
        $event = Event::where('nama', $payload['nama'])->firstOrFail();

        $this->actingAs($pembuat, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $pembuat->id,
            'auth_session_version' => $pembuat->auth_session_version,
        ])->get(route('admin.events.peserta', $event->id))->assertOk();
    }
}
