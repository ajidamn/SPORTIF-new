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
 * B-10 — atribusi medali per wilayah mengikuti kontingen yang diwakili
 * saat event (riwayat_event.kab_kota_id), bukan lokasi event maupun
 * domisili atlet.
 */
class DashboardMedaliAttributionTest extends TestCase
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

    protected function rekap(User $user, array $query = []): array
    {
        $url = '/api/v1/dashboard/prestasi' . (empty($query) ? '' : '?' . http_build_query($query));
        $response = $this->actAs($user)->getJson($url);
        $response->assertStatus(200);

        return $response->json('rekap_medali');
    }

    /**
     * Fixture:
     * - emas  : kontingen A, atlet berdomisili B, event skala Daerah di B
     * - perak : kontingen B, atlet berdomisili B, event di B
     * - perunggu: tanpa kontingen, atlet berdomisili A, event di A
     */
    protected function fixture(): array
    {
        $kabA = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $kabB = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $kabC = KabKota::where('name', 'Kota Kediri')->firstOrFail();

        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $skalaDaerah = Skala::where('nama', 'Daerah')->firstOrFail();
        $cabor = Cabor::first();

        $eventDiA = Event::create([
            'nama' => 'Kejuaraan di Surabaya',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabA->id,
            'skala_id' => $skalaDaerah->id,
            'penyelenggara' => 'Dispora Surabaya',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        // Skala Daerah di wilayah B: tidak terlihat oleh akun kab/kota A.
        $eventDiB = Event::create([
            'nama' => 'Kejuaraan di Malang',
            'jenis_id' => $jenis->id,
            'kab_kota_id' => $kabB->id,
            'skala_id' => $skalaDaerah->id,
            'penyelenggara' => 'Dispora Malang',
            'tanggal_mulai' => now(),
            'tanggal_selesai' => now()->addDays(2),
        ]);

        $atletDomisiliB = Orang::create([
            'nama' => 'Atlet Domisili Malang',
            'domisili_id' => $kabB->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($atletDomisiliB);

        $atletDomisiliA = Orang::create([
            'nama' => 'Atlet Domisili Surabaya',
            'domisili_id' => $kabA->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($atletDomisiliA);

        // Emas untuk kontingen A, diraih atlet berdomisili B, di event wilayah B.
        $medaliKontingenA = RiwayatEvent::create([
            'event_id' => $eventDiB->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atletDomisiliB->id,
            'kab_kota_id' => $kabA->id,
            'medali' => 'emas',
            'prestasi' => 'Juara 1 mewakili Surabaya',
        ]);

        // Perak untuk kontingen B.
        $medaliKontingenB = RiwayatEvent::create([
            'event_id' => $eventDiB->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atletDomisiliB->id,
            'kab_kota_id' => $kabB->id,
            'medali' => 'perak',
            'prestasi' => 'Juara 2 mewakili Malang',
        ]);

        // Perunggu tanpa kontingen.
        $medaliTanpaKontingen = RiwayatEvent::create([
            'event_id' => $eventDiA->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atletDomisiliA->id,
            'kab_kota_id' => null,
            'medali' => 'perunggu',
            'prestasi' => 'Juara 3 tanpa kontingen',
        ]);

        return compact(
            'kabA', 'kabB', 'kabC', 'cabor', 'eventDiA', 'eventDiB',
            'atletDomisiliA', 'atletDomisiliB',
            'medaliKontingenA', 'medaliKontingenB', 'medaliTanpaKontingen'
        );
    }

    public function test_medali_kontingen_a_di_event_wilayah_b_masuk_rekap_a()
    {
        ['kabA' => $kabA] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $rekap = $this->rekap($adminA);

        $this->assertEquals(1, $rekap['emas']);
        $this->assertEquals(1, $rekap['total']);
    }

    public function test_atlet_domisili_b_yang_mewakili_a_dihitung_untuk_a_bukan_b()
    {
        ['kabA' => $kabA, 'kabB' => $kabB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $adminB = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabB->id]);

        $rekapA = $this->rekap($adminA);
        $rekapB = $this->rekap($adminB);

        // Emas milik kontingen A meski atletnya berdomisili di B.
        $this->assertEquals(1, $rekapA['emas']);
        $this->assertEquals(0, $rekapA['perak']);

        // Wilayah B hanya mendapat medali kontingennya sendiri.
        $this->assertEquals(0, $rekapB['emas']);
        $this->assertEquals(1, $rekapB['perak']);
        $this->assertEquals(1, $rekapB['total']);
    }

    public function test_perubahan_domisili_atlet_tidak_mengubah_atribusi_historis()
    {
        ['kabA' => $kabA, 'kabC' => $kabC, 'atletDomisiliB' => $atlet] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $sebelum = $this->rekap($adminA);

        // Atlet pindah domisili ke wilayah ketiga.
        $atlet->forceFill(['domisili_id' => $kabC->id])->save();

        $sesudah = $this->rekap($adminA);

        $this->assertEquals(1, $sebelum['emas']);
        $this->assertEquals($sebelum, $sesudah, 'Atribusi medali historis tidak boleh berubah karena domisili atlet berubah.');
    }

    public function test_akun_kab_kota_tidak_dapat_meminta_rekap_wilayah_lain()
    {
        ['kabA' => $kabA, 'kabB' => $kabB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $rekapDenganFilterLain = $this->rekap($adminA, ['kab_kota_id' => $kabB->id]);

        // Tetap agregat wilayah sendiri, bukan wilayah B.
        $this->assertEquals(1, $rekapDenganFilterLain['emas']);
        $this->assertEquals(0, $rekapDenganFilterLain['perak']);
        $this->assertEquals(1, $rekapDenganFilterLain['total']);
    }

    public function test_akun_provinsi_mendapat_agregat_seluruh_kontingen()
    {
        $this->fixture();

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);
        $kepalaProv = $this->createAdmin('Kepala Dinas Provinsi', ['kab_kota_id' => null]);

        foreach ([$adminProv, $kepalaProv] as $user) {
            $rekap = $this->rekap($user);

            $this->assertEquals(1, $rekap['emas']);
            $this->assertEquals(1, $rekap['perak']);
            $this->assertEquals(1, $rekap['perunggu'], 'Riwayat tanpa kontingen tetap terhitung pada agregat provinsi.');
            $this->assertEquals(3, $rekap['total']);
        }
    }

    public function test_riwayat_tanpa_kontingen_tidak_masuk_rekap_kab_kota()
    {
        ['kabA' => $kabA, 'kabB' => $kabB] = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);
        $adminB = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabB->id]);

        // Perunggu tanpa kontingen tidak boleh diatribusikan ke wilayah mana pun,
        // termasuk wilayah domisili atletnya (A) atau lokasi eventnya (A).
        $this->assertEquals(0, $this->rekap($adminA)['perunggu']);
        $this->assertEquals(0, $this->rekap($adminB)['perunggu']);
    }

    public function test_kepala_dinas_kab_kota_membaca_rekap_wilayahnya()
    {
        ['kabA' => $kabA] = $this->fixture();

        $kepalaA = $this->createAdmin('Kepala Dinas Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $rekap = $this->rekap($kepalaA);

        $this->assertEquals(1, $rekap['emas']);
        $this->assertEquals(1, $rekap['total']);
    }

    // ─────────────────────────────────────────────────────────────
    //  Drill-down atlet: /api/v1/dashboard/atlet-riwayat/{orang_id}
    // ─────────────────────────────────────────────────────────────

    /**
     * Dua riwayat tambahan untuk atlet yang dapat diakses akun wilayah A:
     * satu mewakili kontingen A di event wilayah B, satu mewakili kontingen B.
     */
    protected function riwayatDrilldown(array $f): void
    {
        RiwayatEvent::create([
            'event_id' => $f['eventDiB']->id,
            'cabor_id' => $f['cabor']->id,
            'orang_id' => $f['atletDomisiliA']->id,
            'kab_kota_id' => $f['kabA']->id,
            'medali' => 'emas',
            'prestasi' => 'Drilldown kontingen A',
        ]);

        RiwayatEvent::create([
            'event_id' => $f['eventDiA']->id,
            'cabor_id' => $f['cabor']->id,
            'orang_id' => $f['atletDomisiliA']->id,
            'kab_kota_id' => $f['kabB']->id,
            'medali' => 'perak',
            'prestasi' => 'Drilldown kontingen B',
        ]);
    }

    public function test_drilldown_memfilter_riwayat_berdasarkan_kontingen()
    {
        $f = $this->fixture();
        $this->riwayatDrilldown($f);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $response = $this->actAs($adminA)
            ->getJson("/api/v1/dashboard/atlet-riwayat/{$f['atletDomisiliA']->id}");
        $response->assertStatus(200);

        $prestasi = collect($response->json('riwayat'))->pluck('prestasi')->all();

        // Kontingen A tetap terhitung meski event digelar di wilayah B.
        $this->assertContains('Drilldown kontingen A', $prestasi);
        // Medali yang diraih untuk kontingen lain bukan milik wilayah A.
        $this->assertNotContains('Drilldown kontingen B', $prestasi);
        // Riwayat tanpa kontingen tidak diatribusikan ke wilayah mana pun.
        $this->assertNotContains('Juara 3 tanpa kontingen', $prestasi);
        $this->assertCount(1, $prestasi);
    }

    public function test_drilldown_mengabaikan_parameter_wilayah_lain()
    {
        $f = $this->fixture();
        $this->riwayatDrilldown($f);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        $response = $this->actAs($adminA)->getJson(
            "/api/v1/dashboard/atlet-riwayat/{$f['atletDomisiliA']->id}?kab_kota_id={$f['kabB']->id}"
        );
        $response->assertStatus(200);

        $prestasi = collect($response->json('riwayat'))->pluck('prestasi')->all();

        $this->assertEquals(['Drilldown kontingen A'], $prestasi);
    }

    public function test_drilldown_atlet_di_luar_scope_tetap_404()
    {
        $f = $this->fixture();

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $f['kabA']->id]);

        // Atlet berdomisili B tetap di luar kewenangan akun A, meski sebagian
        // medalinya diatribusikan ke kontingen A (B-13 masih menunggu keputusan).
        $this->actAs($adminA)
            ->getJson("/api/v1/dashboard/atlet-riwayat/{$f['atletDomisiliB']->id}")
            ->assertStatus(404);
    }

    public function test_drilldown_akun_provinsi_mengakses_riwayat_yang_sah()
    {
        $f = $this->fixture();
        $this->riwayatDrilldown($f);

        $adminProv = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $response = $this->actAs($adminProv)
            ->getJson("/api/v1/dashboard/atlet-riwayat/{$f['atletDomisiliB']->id}");
        $response->assertStatus(200);

        $prestasi = collect($response->json('riwayat'))->pluck('prestasi')->all();

        // Tanpa batas wilayah, seluruh medali atlet tersebut terlihat.
        $this->assertContains('Juara 1 mewakili Surabaya', $prestasi);
        $this->assertContains('Juara 2 mewakili Malang', $prestasi);
    }

    // ─────────────────────────────────────────────────────────────
    //  B-14 — metrik peserta vs medali tidak dicampur
    // ─────────────────────────────────────────────────────────────

    protected function topAtlet(User $user): array
    {
        return $this->actAs($user)->getJson('/api/v1/dashboard/prestasi')->json('top_atlet');
    }

    public function test_dua_medali_pada_satu_event_dihitung_satu_event()
    {
        ['kabA' => $kabA, 'cabor' => $cabor, 'eventDiB' => $event, 'atletDomisiliB' => $atlet] = $this->fixture();

        // Medali kedua untuk atlet dan event yang sama, kontingen A.
        RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atlet->id,
            'kab_kota_id' => $kabA->id,
            'medali' => 'perunggu',
            'prestasi' => 'Juara 3 nomor lain',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $baris = collect($this->topAtlet($adminA))->firstWhere('orang_id', $atlet->id);

        $this->assertEquals(2, $baris['total_medali'], 'Dua medali dihitung sebagai dua medali.');
        $this->assertEquals(1, $baris['total_event'], 'Keduanya diraih pada satu event yang sama.');
        $this->assertEquals(1, $baris['emas']);
        $this->assertEquals(1, $baris['perunggu']);
    }

    public function test_peserta_tanpa_medali_tidak_dihitung_sebagai_peraih_medali()
    {
        ['kabA' => $kabA, 'cabor' => $cabor, 'eventDiA' => $event] = $this->fixture();

        $atletTanpaMedali = Orang::create([
            'nama' => 'Peserta Tanpa Medali',
            'domisili_id' => $kabA->id,
            'is_active' => true,
        ]);
        $this->statusDomainUji($atletTanpaMedali);

        // Dua bentuk "tanpa medali" yang ada di data: tanda '-' dan NULL.
        RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atletTanpaMedali->id,
            'kab_kota_id' => $kabA->id,
            'medali' => '-',
            'prestasi' => 'Ikut serta',
        ]);
        RiwayatEvent::create([
            'event_id' => $event->id,
            'cabor_id' => $cabor->id,
            'orang_id' => $atletTanpaMedali->id,
            'kab_kota_id' => $kabA->id,
            'medali' => null,
            'prestasi' => 'Ikut serta tanpa keterangan medali',
        ]);

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $top = collect($this->topAtlet($adminA));
        $this->assertNull(
            $top->firstWhere('orang_id', $atletTanpaMedali->id),
            'Peserta tanpa medali tidak boleh muncul pada daftar peraih medali.'
        );

        // Rekap medali juga tidak ikut bertambah.
        $rekap = $this->rekap($adminA);
        $this->assertEquals(1, $rekap['total']);
    }

    public function test_top_atlet_kosong_saat_tidak_ada_medali_pada_cakupan_akun()
    {
        ['kabC' => $kabC] = $this->fixture();

        // Wilayah ketiga: tidak punya medali kontingen sama sekali.
        $adminC = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabC->id]);

        $this->assertSame([], $this->topAtlet($adminC));

        $rekap = $this->rekap($adminC);
        $this->assertEquals(0, $rekap['total']);
        $this->assertEquals(0, $rekap['emas']);
    }

    public function test_metrik_top_atlet_mengikuti_batas_kontingen_akun()
    {
        ['kabB' => $kabB, 'atletDomisiliB' => $atlet] = $this->fixture();

        $adminB = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabB->id]);

        $baris = collect($this->topAtlet($adminB))->firstWhere('orang_id', $atlet->id);

        // Atlet yang sama punya emas untuk kontingen A dan perak untuk B;
        // akun B hanya menghitung yang menjadi haknya.
        $this->assertEquals(1, $baris['total_medali']);
        $this->assertEquals(1, $baris['perak']);
        $this->assertEquals(0, $baris['emas']);
    }

    public function test_rekap_tidak_terduplikasi_oleh_relasi()
    {
        [
            'kabA' => $kabA,
            'eventDiB' => $eventDiB,
            'atletDomisiliB' => $atlet,
        ] = $this->fixture();

        // Event dengan banyak cabor dan atlet dengan banyak baris status:
        // relasi jamak tidak boleh menggandakan hitungan medali.
        $cabors = Cabor::limit(3)->pluck('id');
        $eventDiB->cabors()->sync($cabors);

        $jenis = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $peran = Peran::first();
        foreach ($cabors as $caborId) {
            OrangStatus::create([
                'orang_id' => $atlet->id,
                'jenis_id' => $jenis->id,
                'peran_id' => $peran->id,
                'cabor_id' => $caborId,
                'is_active' => true,
            ]);
        }

        $adminA = $this->createAdmin('Admin Dispora Kab/Kota', ['kab_kota_id' => $kabA->id]);

        $rekap = $this->rekap($adminA);

        $this->assertEquals(1, $rekap['emas']);
        $this->assertEquals(1, $rekap['total']);
    }
}
