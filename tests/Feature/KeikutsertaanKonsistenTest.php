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

/**
 * Menjaga agar seluruh jalur tulis keikutsertaan memakai aturan yang sama.
 *
 * Sebelumnya hanya jalur massal yang menormalkan nilai pengelompokan,
 * memeriksa duplikat, dan memeriksa cabor; jalur tambah tunggal
 * (POST /orang/{orang}/riwayat) dan jalur edit (PUT /riwayat-event/{id})
 * bisa menembus semuanya.
 */
class KeikutsertaanKonsistenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed');
    }

    private function buatUser(string $role, array $atribut = []): User
    {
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

    private function buatEvent(string $jenisEvent, string $domain = 'Olahraga Prestasi', array $caborIds = []): Event
    {
        $event = Event::create([
            'nama'          => ucfirst($jenisEvent) . ' ' . uniqid(),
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
     * 24 September 2026 menulis keikutsertaan memerlukan hak kelola event;
     * tes di sini menguji aturan konsistensi, jadi aktornya pengelola sah.
     */
    private function kelola(Event $event, User $user): void
    {
        $event->forceFill(['created_by' => $user->id])->save();
    }

    private function buatOrang(string $nama): Orang
    {
        return Orang::create([
            'sportif_id'  => 'SP-' . strtoupper(substr(uniqid(), -7)),
            'nama'        => $nama,
            'domisili_id' => KabKota::firstOrFail()->id,
            'is_active'   => true,
        ]);
    }

    // ── Jalur tambah tunggal ─────────────────────────────────

    public function test_tambah_tunggal_menolak_duplikat_identitas(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Tunggal');

        $item = ['event_id' => $event->id, 'kategori' => 'Kewirausahaan'];

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", ['items' => [$item]])
            ->assertStatus(201);

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", ['items' => [$item]])
            ->assertStatus(422);

        $this->assertSame(1, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_tambah_tunggal_menormalkan_pengelompokan(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Normalisasi Tunggal');

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", [
            'items' => [['event_id' => $event->id, 'kategori' => "  Pemasaran   Digital  "]],
        ])->assertStatus(201);

        $this->assertSame('Pemasaran Digital', RiwayatEvent::where('event_id', $event->id)->value('kategori'));

        // Spasi berlebih tidak boleh menjadi celah duplikasi pada jalur ini juga.
        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", [
            'items' => [['event_id' => $event->id, 'kategori' => 'Pemasaran Digital']],
        ])->assertStatus(422);

        $this->assertSame(1, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_tambah_tunggal_menolak_cabor_pada_domain_tanpa_cabor(): void
    {
        $event = $this->buatEvent('perlombaan', 'Kepemudaan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Kepemudaan Tunggal');

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", [
            'items' => [['event_id' => $event->id, 'cabor_id' => Cabor::firstOrFail()->id]],
        ])->assertStatus(422);

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_tambah_tunggal_menolak_cabor_di_luar_daftar_event(): void
    {
        $cabor = Cabor::take(2)->pluck('id');
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', [$cabor[0]]);
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Atlet Cabor Asing Tunggal');

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", [
            'items' => [['event_id' => $event->id, 'cabor_id' => $cabor[1]]],
        ])->assertStatus(422);

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_tambah_tunggal_menolak_duplikat_di_dalam_satu_permintaan(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Ganda Dalam Request');

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", [
            'items' => [
                ['event_id' => $event->id, 'kategori' => 'Kewirausahaan'],
                ['event_id' => $event->id, 'kategori' => 'Kewirausahaan'],
            ],
        ])->assertStatus(422);

        $this->assertSame(0, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_tambah_tunggal_menerima_subkegiatan_berbeda(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Dua Kelompok');

        $this->actAs($admin)->postJson("/api/v1/orang/{$orang->id}/riwayat", [
            'items' => [
                ['event_id' => $event->id, 'kategori' => 'Kewirausahaan'],
                ['event_id' => $event->id, 'kategori' => 'Pengelolaan Keuangan'],
            ],
        ])->assertStatus(201);

        $this->assertSame(2, RiwayatEvent::where('event_id', $event->id)->count());
    }

    // ── Jalur edit ───────────────────────────────────────────

    public function test_edit_menolak_pindah_ke_identitas_yang_sudah_ada(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Edit Bentrok');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id], 'kategori' => 'Kewirausahaan',
        ])->assertStatus(201);

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id], 'kategori' => 'Pemasaran Digital',
        ])->assertStatus(201);

        $kedua = RiwayatEvent::where('event_id', $event->id)
            ->where('kategori', 'Pemasaran Digital')->firstOrFail();

        // Memindahkannya ke subkegiatan yang sudah terisi harus ditolak.
        $this->actAs($admin)->putJson("/api/v1/riwayat-event/{$kedua->id}", [
            'kategori' => 'Kewirausahaan',
        ])->assertStatus(422);

        $this->assertSame('Pemasaran Digital', $kedua->fresh()->kategori);
        $this->assertSame(2, RiwayatEvent::where('event_id', $event->id)->count());
    }

    public function test_edit_menormalkan_pengelompokan(): void
    {
        $event = $this->buatEvent('pelatihan');
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Peserta Edit Normalisasi');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id],
        ])->assertStatus(201);

        $baris = RiwayatEvent::where('event_id', $event->id)->firstOrFail();

        $this->actAs($admin)->putJson("/api/v1/riwayat-event/{$baris->id}", [
            'kategori' => "  Kewirausahaan   Lanjutan ",
        ])->assertStatus(200);

        $this->assertSame('Kewirausahaan Lanjutan', $baris->fresh()->kategori);
    }

    public function test_edit_menolak_cabor_yang_dipilih_di_luar_daftar_event(): void
    {
        $cabor = Cabor::take(2)->pluck('id');
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', [$cabor[0]]);
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Atlet Edit Cabor');

        $this->actAs($admin)->postJson("/api/v1/events/{$event->id}/peserta", [
            'orang_ids' => [$orang->id], 'cabor_id' => $cabor[0],
        ])->assertStatus(201);

        $baris = RiwayatEvent::where('event_id', $event->id)->firstOrFail();

        $this->actAs($admin)->putJson("/api/v1/riwayat-event/{$baris->id}", [
            'cabor_id' => $cabor[1],
        ])->assertStatus(422);

        $this->assertSame((int) $cabor[0], (int) $baris->fresh()->cabor_id);
    }

    public function test_edit_field_lain_tetap_berjalan_pada_baris_lama_yang_tidak_konsisten(): void
    {
        $cabor = Cabor::take(2)->pluck('id');
        $event = $this->buatEvent('perlombaan', 'Olahraga Prestasi', [$cabor[0]]);
        $admin = $this->buatUser('Admin Dispora Provinsi');
        $this->kelola($event, $admin);
        $orang = $this->buatOrang('Atlet Baris Warisan');

        // Baris lama yang cabornya tidak ada di daftar event — keadaan yang bisa
        // muncul dari data sebelum aturan ini ada.
        $baris = RiwayatEvent::create([
            'event_id' => $event->id,
            'orang_id' => $orang->id,
            'cabor_id' => $cabor[1],
            'medali'   => 'perak',
        ]);

        $this->actAs($admin)->putJson("/api/v1/riwayat-event/{$baris->id}", [
            'medali' => 'emas',
        ])->assertStatus(200);

        $this->assertSame('emas', $baris->fresh()->medali);
        $this->assertSame(
            (int) $cabor[1],
            (int) $baris->fresh()->cabor_id,
            'Cabor lama tidak boleh diubah diam-diam oleh penyuntingan field lain.'
        );
    }
}
