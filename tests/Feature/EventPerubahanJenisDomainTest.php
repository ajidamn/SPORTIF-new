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
 * Perubahan jenis atau domain event yang sudah berisi peserta, cabor, atau
 * hasil.
 *
 * Menyembunyikan data lama di tampilan saja tidak cukup: perubahan yang
 * membuat data lama mustahil ditolak backend dengan pesan yang jelas, dan
 * tidak ada hasil historis yang dihapus atau diubah otomatis.
 */
class EventPerubahanJenisDomainTest extends TestCase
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

    /** @return array{event: Event, admin: User, cabor: int, orang: Orang} */
    private function siapkan(string $jenisEvent = 'perlombaan', string $domain = 'Olahraga Prestasi'): array
    {
        $admin = $this->buatUser('SuperAdmin');
        $cabor = Cabor::firstOrFail()->id;

        $event = Event::create([
            'nama'          => 'Kejuaraan Uji ' . uniqid(),
            'jenis_id'      => Jenis::where('nama', $domain)->firstOrFail()->id,
            'kab_kota_id'   => KabKota::firstOrFail()->id,
            'skala_id'      => Skala::where('nama', 'Provinsi')->firstOrFail()->id,
            'jenis_event'   => $jenisEvent,
            'penyelenggara' => 'Dispora',
            'tanggal_mulai' => now(),
        ]);
        $event->cabors()->sync([$cabor]);

        $orang = Orang::create([
            'sportif_id'  => 'SP-' . strtoupper(substr(uniqid(), -7)),
            'nama'        => 'Atlet Uji Perubahan',
            'domisili_id' => KabKota::firstOrFail()->id,
            'is_active'   => true,
        ]);

        return ['event' => $event->fresh(), 'admin' => $admin, 'cabor' => $cabor, 'orang' => $orang];
    }

    private function payload(Event $event, array $ubah = []): array
    {
        return array_merge([
            'jenis_id'      => $event->jenis_id,
            'nama'          => $event->nama,
            'tahun'         => $event->tahun,
            'skala_id'      => $event->skala_id,
            'jenis_event'   => $event->jenis_event,
            'penyelenggara' => $event->penyelenggara,
            'cabor_ids'     => $event->cabors->pluck('id')->all(),
        ], $ubah);
    }

    public function test_pindah_ke_domain_tanpa_cabor_ditolak_bila_peserta_memakai_cabor(): void
    {
        ['event' => $event, 'admin' => $admin, 'cabor' => $cabor, 'orang' => $orang] = $this->siapkan();

        RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $orang->id, 'cabor_id' => $cabor,
        ]);

        $respons = $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event, [
            'jenis_id'  => Jenis::where('nama', 'Kepemudaan')->firstOrFail()->id,
            'cabor_ids' => [],
        ]));

        $respons->assertStatus(422);
        $respons->assertJsonFragment(['message' => $respons->json('message')]);
        $this->assertStringContainsString('tidak memakai cabang olahraga', $respons->json('message'));

        // Tidak ada yang berubah maupun terhapus.
        $this->assertSame((int) $event->jenis_id, (int) $event->fresh()->jenis_id);
        $this->assertSame(1, RiwayatEvent::where('event_id', $event->id)->whereNotNull('cabor_id')->count());
        $this->assertSame(1, $event->fresh()->cabors()->count());
    }

    public function test_pindah_ke_pelatihan_ditolak_bila_medali_sudah_tercatat(): void
    {
        ['event' => $event, 'admin' => $admin, 'cabor' => $cabor, 'orang' => $orang] = $this->siapkan();

        RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $orang->id, 'cabor_id' => $cabor, 'medali' => 'emas',
        ]);

        $respons = $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event, [
            'jenis_event' => 'pelatihan',
        ]));

        $respons->assertStatus(422);
        $this->assertStringContainsString('catatan medali', $respons->json('message'));

        $this->assertSame('perlombaan', $event->fresh()->jenis_event);
        $this->assertSame('emas', RiwayatEvent::where('event_id', $event->id)->value('medali'));
    }

    public function test_pindah_ke_domain_tanpa_cabor_ditolak_bila_medali_tercatat(): void
    {
        ['event' => $event, 'admin' => $admin, 'orang' => $orang] = $this->siapkan();

        RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $orang->id, 'medali' => 'perunggu',
        ]);

        $respons = $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event, [
            'jenis_id'  => Jenis::where('nama', 'Kepramukaan')->firstOrFail()->id,
            'cabor_ids' => [],
        ]));

        $respons->assertStatus(422);
        $this->assertSame('perunggu', RiwayatEvent::where('event_id', $event->id)->value('medali'));
    }

    public function test_melepas_cabor_yang_masih_dipakai_peserta_ditolak(): void
    {
        ['event' => $event, 'admin' => $admin, 'cabor' => $cabor, 'orang' => $orang] = $this->siapkan();

        RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $orang->id, 'cabor_id' => $cabor,
        ]);

        $respons = $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event, [
            'cabor_ids' => [],
        ]));

        $respons->assertStatus(422);
        $this->assertStringContainsString('masih dipakai keikutsertaan', $respons->json('message'));
        $this->assertSame(1, $event->fresh()->cabors()->count());
    }

    public function test_perubahan_yang_tetap_kompatibel_boleh_dilanjutkan(): void
    {
        ['event' => $event, 'admin' => $admin, 'cabor' => $cabor, 'orang' => $orang] = $this->siapkan();

        RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $orang->id, 'cabor_id' => $cabor, 'medali' => 'emas',
        ]);

        // perlombaan → multi event: sama-sama kompetisi olahraga bermedali.
        $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event, [
            'jenis_event' => 'multi event',
        ]))->assertStatus(200);

        $this->assertSame('multi event', $event->fresh()->jenis_event);
        $this->assertSame('emas', RiwayatEvent::where('event_id', $event->id)->value('medali'));
    }

    public function test_pindah_ke_pelatihan_boleh_bila_belum_ada_medali(): void
    {
        ['event' => $event, 'admin' => $admin, 'cabor' => $cabor, 'orang' => $orang] = $this->siapkan();

        RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $orang->id, 'cabor_id' => $cabor, 'kategori' => '100m',
        ]);

        $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event, [
            'jenis_event' => 'pelatihan',
        ]))->assertStatus(200);

        $this->assertSame('pelatihan', $event->fresh()->jenis_event);

        // Cabor dan kategori lama tidak dihapus, hanya berganti cara tampil.
        $baris = RiwayatEvent::where('event_id', $event->id)->firstOrFail();
        $this->assertSame((int) $cabor, (int) $baris->cabor_id);
        $this->assertSame('100m', $baris->kategori);
    }

    public function test_pindah_ke_domain_tanpa_cabor_boleh_bila_tidak_ada_data_cabor(): void
    {
        ['event' => $event, 'admin' => $admin, 'orang' => $orang] = $this->siapkan('perlombaan');
        $event->cabors()->sync([]);

        RiwayatEvent::create([
            'event_id' => $event->id, 'orang_id' => $orang->id, 'kategori' => 'Lomba Pidato',
        ]);

        $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event->fresh(), [
            'jenis_id'  => Jenis::where('nama', 'Kepemudaan')->firstOrFail()->id,
            'cabor_ids' => [],
        ]))->assertStatus(200);

        $this->assertSame(
            (int) Jenis::where('nama', 'Kepemudaan')->firstOrFail()->id,
            (int) $event->fresh()->jenis_id
        );
        $this->assertSame('Lomba Pidato', RiwayatEvent::where('event_id', $event->id)->value('kategori'));
    }

    public function test_daftar_cabor_baru_ditolak_pada_domain_tanpa_cabor(): void
    {
        ['event' => $event, 'admin' => $admin, 'cabor' => $cabor] = $this->siapkan();

        $respons = $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event, [
            'jenis_id'  => Jenis::where('nama', 'Kepemudaan')->firstOrFail()->id,
            'cabor_ids' => [$cabor],
        ]));

        $respons->assertStatus(422);
        $this->assertStringContainsString('harus dikosongkan', $respons->json('message'));
    }

    public function test_event_tanpa_data_bebas_berganti_jenis_dan_domain(): void
    {
        ['event' => $event, 'admin' => $admin] = $this->siapkan();
        $event->cabors()->sync([]);

        $this->actAs($admin)->putJson("/api/v1/events/{$event->id}", $this->payload($event->fresh(), [
            'jenis_event' => 'pelatihan',
            'jenis_id'    => Jenis::where('nama', 'Kepramukaan')->firstOrFail()->id,
            'cabor_ids'   => [],
        ]))->assertStatus(200);

        $this->assertSame('pelatihan', $event->fresh()->jenis_event);
    }
}
