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

class KlasemenMedaliBereguTest extends TestCase
{
    use \Tests\Feature\Concerns\MelengkapiCakupanUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
    }

    public function test_medali_beregu_empat_atlet_satu_nomor_dihitung_satu_medali_kontingen(): void
    {
        $kab = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skala = Skala::where('nama', 'Provinsi')->firstOrFail();
        $caborVoli = Cabor::where('tipe', 'olahraga_prestasi')->firstOrFail();
        $caborSenam = Cabor::where('tipe', 'olahraga_prestasi')->where('id', '!=', $caborVoli->id)->firstOrFail();
        $peranAtlet = Peran::where('jenis_id', $jenis->id)->where('nama', 'Atlet')->firstOrFail();

        $event = Event::create([
            'nama' => 'POPDA Uji Medali Beregu',
            'tahun' => 2026,
            'jenis_id' => $jenis->id,
            'skala_id' => $skala->id,
            'jenis_event' => 'multi event',
            'penyelenggara' => 'DISPORA JATIM',
            'tanggal_mulai' => '2026-11-06',
            'tanggal_selesai' => '2026-11-11',
            'status' => 'selesai',
            'approval_status' => 'approved',
        ]);
        $event->cabors()->sync([$caborVoli->id, $caborSenam->id]);

        // 4 atlet dalam 1 kontingen & nomor pertandingan yang sama (Voli Pantai Putri) meraih Emas -> harus dihitung +1
        for ($i = 1; $i <= 4; $i++) {
            $atlet = Orang::create([
                'nama' => "Atlet Voli Pantai {$i}",
                'gender' => 'P',
                'domisili_id' => $kab->id,
                'is_active' => true,
            ]);
            OrangStatus::create([
                'orang_id' => $atlet->id,
                'jenis_id' => $jenis->id,
                'peran_id' => $peranAtlet->id,
                'cabor_id' => $caborVoli->id,
                'is_active' => true,
            ]);
            RiwayatEvent::create([
                'event_id' => $event->id,
                'cabor_id' => $caborVoli->id,
                'orang_id' => $atlet->id,
                'kab_kota_id' => $kab->id,
                'kategori' => 'Bola Voli Pantai Putri',
                'prestasi' => 'Juara 1',
                'medali' => 'emas',
                'tanggal' => '2026-11-11',
            ]);
        }

        // 1 atlet Senam meraih 2 Emas di 2 alat berbeda (FX dan VT) -> harus dihitung +2
        $pesenam = Orang::create([
            'nama' => 'Atlet Senam Uji',
            'gender' => 'L',
            'domisili_id' => $kab->id,
            'is_active' => true,
        ]);
        OrangStatus::create([
            'orang_id' => $pesenam->id,
            'jenis_id' => $jenis->id,
            'peran_id' => $peranAtlet->id,
            'cabor_id' => $caborSenam->id,
            'is_active' => true,
        ]);
        foreach (['Perorangan Per Alat (Kompetisi III) Putra - FX', 'Perorangan Per Alat (Kompetisi III) Putra - VT'] as $kat) {
            RiwayatEvent::create([
                'event_id' => $event->id,
                'cabor_id' => $caborSenam->id,
                'orang_id' => $pesenam->id,
                'kab_kota_id' => $kab->id,
                'kategori' => $kat,
                'prestasi' => 'Juara 1',
                'medali' => 'emas',
                'tanggal' => '2026-11-11',
            ]);
        }

        $admin = User::factory()->create([
            'is_active' => true,
            'google2fa_secret' => 'SECRET1234567890',
            'auth_session_version' => 1,
        ]);
        $admin->assignRole('Admin Dispora Provinsi');

        $acting = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'auth_session_version' => $admin->auth_session_version,
        ]);

        // 1. Dashboard API: total emas harus 1 (beregu Voli) + 2 (Senam FX + VT) = 3, bukan 6
        $prestasiRes = $acting->getJson("/api/v1/dashboard/prestasi?event_id={$event->id}")
            ->assertStatus(200);
        $this->assertSame(3, $prestasiRes->json('rekap_medali.emas'));
        $this->assertSame(3, $prestasiRes->json('rekap_medali.total'));

        // 2. Public Event detail API: rekap_medali.emas harus 3
        $eventRes = $this->getJson("/api/v1/public/events/{$event->id}")
            ->assertStatus(200);
        $this->assertSame(3, $eventRes->json('rekap_medali.emas'));

        // 3. Halaman publik agenda (sebagai tamu): rekap medali harus 3 emas
        $this->app['auth']->forgetGuards();
        $this->get("/agenda/{$event->id}")
            ->assertStatus(200)
            ->assertViewHas('rekapMedali', fn ($rekap) => ($rekap['emas'] ?? null) === 3);
    }
}
