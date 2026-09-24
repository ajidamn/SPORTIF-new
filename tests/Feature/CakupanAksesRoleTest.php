<?php

namespace Tests\Feature;

use App\Exports\DataExport;
use App\Models\Cabor;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Peran;
use App\Models\Skala;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Matriks cakupan akses per role, diuji lewat endpoint sungguhan dengan
 * seluruh middleware aktif dan sesi MFA yang sah.
 *
 * Setiap aturan diuji dua sisi: permintaan di luar cakupan harus ditolak, dan
 * pekerjaan yang sah harus tetap berhasil. Penolakan menyeluruh bukan bukti
 * keberhasilan.
 */
class CakupanAksesRoleTest extends TestCase
{
    use RefreshDatabase;

    private KabKota $surabaya;
    private KabKota $malang;
    private Jenis $prestasi;
    private Jenis $masyarakat;
    private Jenis $kepemudaan;
    private Cabor $renang;
    private Cabor $atletik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->surabaya   = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->malang     = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $this->prestasi   = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $this->masyarakat = Jenis::where('nama', 'Olahraga Masyarakat')->firstOrFail();
        $this->kepemudaan = Jenis::where('nama', 'Kepemudaan')->firstOrFail();
        $this->renang     = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->firstOrFail();
        $this->atletik    = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->skip(1)->firstOrFail();
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function akun(string $role, array $atribut = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active'            => true,
            'google2fa_secret'     => 'SECRET1234567890',
            'auth_session_version' => 1,
            'kab_kota_id'          => null,
            'jenis_id'             => null,
            'cabor_id'             => null,
        ], $atribut));

        $user->assignRole($role);

        return $user->refresh();
    }

    private function masuk(User $user)
    {
        // Sesi dikosongkan lebih dulu supaya sisa sesi akun sebelumnya —
        // termasuk penanda MFA dan hash password milik AuthenticateSession —
        // tidak terbawa ke akun berikutnya dalam satu tes.
        $this->flushSession();

        // Guard yang sudah pernah dipakai menyimpan penggunanya. Tanpa
        // forgetGuards(), guard `sanctum` pada permintaan berikutnya masih
        // mengembalikan akun sebelumnya dan RequireMfa membuang penanda MFA
        // karena menganggap sesinya milik akun lain.
        $this->app['auth']->forgetGuards();

        // Guard `web` disebut eksplisit: sesudah sebuah permintaan API, guard
        // bawaan menjadi `sanctum`, dan middleware AuthenticateSession pada
        // route web memanggil viaRemember() yang tidak dimiliki RequestGuard.
        return $this->actingAs($user, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
            // AuthenticateSession membandingkan hash password pada sesi dengan
            // milik akun berjalan; tanpa nilai ini pergantian akun di dalam satu
            // tes dianggap sesi curian dan sesinya dibuang.
            'password_hash_web'    => $user->getAuthPassword(),
        ]);
    }

    /**
     * Membuat seorang Orang beserta daftar statusnya.
     *
     * @param  array<int, array{jenis: Jenis, cabor: ?Cabor}>  $status
     */
    private function orang(string $nama, KabKota $domisili, array $status): Orang
    {
        $orang = Orang::withoutGlobalScope('tenancy')->create([
            'nama'        => $nama,
            'domisili_id' => $domisili->id,
            'is_active'   => true,
        ]);

        foreach ($status as $s) {
            $peran = Peran::where('jenis_id', $s['jenis']->id)->firstOrFail();

            OrangStatus::create([
                'orang_id'  => $orang->id,
                'jenis_id'  => $s['jenis']->id,
                'peran_id'  => $peran->id,
                'cabor_id'  => $s['cabor']?->id,
                'is_active' => true,
            ]);
        }

        return $orang;
    }

    /** @return array<int, string> nama orang yang terlihat pada daftar */
    private function namaPadaDaftarOrang(): array
    {
        $r = $this->getJson('/api/v1/orang?per_page=100');
        $r->assertOk();

        return collect($r->json('data'))->pluck('nama')->sort()->values()->all();
    }

    // ── A & B. SuperAdmin dan Admin Dispora Provinsi ─────────────────────

    public function test_admin_dispora_provinsi_dibuat_tanpa_cabor_dan_memperoleh_cakupan_lintas_domain()
    {
        $superadmin = $this->akun('SuperAdmin');

        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Pemuda Malang', $this->malang, [
            ['jenis' => $this->kepemudaan, 'cabor' => null],
        ]);

        // Dibuat lewat endpoint sungguhan, tanpa cabor dan tanpa domain.
        $this->masuk($superadmin)->postJson('/api/v1/users', [
            'name'     => 'Admin Provinsi Uji',
            'username' => 'admin_prov_uji',
            'email'    => 'admin_prov_uji@contoh.test',
            'password' => 'Sportif2026!',
            'role'     => 'Admin Dispora Provinsi',
            'jenis_id' => '',
            'cabor_id' => '',
            'kab_kota_id' => '',
        ])->assertCreated();

        $adminProv = User::where('username', 'admin_prov_uji')->firstOrFail();
        $adminProv->forceFill(['google2fa_secret' => 'SECRET1234567890'])->save();

        $this->assertNull($adminProv->cabor_id);
        $this->assertNull($adminProv->jenis_id);

        $this->masuk($adminProv->refresh());

        // Lintas domain dan lintas wilayah.
        $this->assertSame(
            ['Atlet Prestasi Surabaya', 'Pemuda Malang'],
            $this->namaPadaDaftarOrang()
        );
    }

    public function test_admin_dispora_provinsi_tidak_memperoleh_kewenangan_pengelolaan_akun()
    {
        $adminProv = $this->akun('Admin Dispora Provinsi');

        // Cakupan data yang luas bukan kewenangan SuperAdmin.
        $this->masuk($adminProv)->getJson('/api/v1/users')->assertForbidden();
        $this->masuk($adminProv)->getJson('/api/v1/roles')->assertForbidden();

        $sasaran = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->surabaya->id]);
        $this->masuk($adminProv)
            ->post("/admin/users/{$sasaran->id}/reset-password", [
                'current_password'    => 'password',
                'one_time_password'   => '123456',
                'alasan'              => 'coba',
                'konfirmasi_username' => $sasaran->username,
            ])
            ->assertForbidden();
    }

    public function test_cakupan_yang_tersimpan_pada_akun_lintas_domain_tidak_mempersempit_datanya()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Pemuda Malang', $this->malang, [
            ['jenis' => $this->kepemudaan, 'cabor' => null],
        ]);

        // Nilai sisa dari konfigurasi lama pada kolom akun.
        $adminProv = $this->akun('Admin Dispora Provinsi', [
            'jenis_id'    => $this->prestasi->id,
            'kab_kota_id' => $this->surabaya->id,
            'cabor_id'    => $this->renang->id,
        ]);

        $this->masuk($adminProv);

        $this->assertSame(
            ['Atlet Prestasi Surabaya', 'Pemuda Malang'],
            $this->namaPadaDaftarOrang()
        );
    }

    // ── C. Admin Bidang Provinsi ─────────────────────────────────────────

    public function test_admin_bidang_provinsi_hanya_melihat_domainnya_di_seluruh_wilayah_dan_cabor()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Atlet Prestasi Malang', $this->malang, [
            ['jenis' => $this->prestasi, 'cabor' => $this->atletik],
        ]);
        $this->orang('Pemuda Surabaya', $this->surabaya, [
            ['jenis' => $this->kepemudaan, 'cabor' => null],
        ]);

        $adminBidang = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->prestasi->id]);
        $this->masuk($adminBidang);

        // Seluruh kab/kota dan seluruh cabor, tetapi hanya domainnya.
        $this->assertSame(
            ['Atlet Prestasi Malang', 'Atlet Prestasi Surabaya'],
            $this->namaPadaDaftarOrang()
        );
    }

    public function test_admin_bidang_provinsi_tanpa_domain_tidak_memperoleh_data_apa_pun()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $adminBidang = $this->akun('Admin Bidang Provinsi', ['jenis_id' => null]);

        $r = $this->masuk($adminBidang)->getJson('/api/v1/orang');

        $r->assertForbidden()
          ->assertJson(['code' => 'ACCOUNT_DOMAIN_INCOMPLETE']);

        // Alasannya disebutkan, bukan sekadar "akses ditolak".
        $this->assertStringContainsString('domain', strtolower(implode(' ', $r->json('alasan'))));

        // Halaman web menampilkan alasan yang sama.
        $this->masuk($adminBidang)->get('/admin')
            ->assertStatus(403)
            ->assertSee('wajib terikat pada satu domain', false);
    }

    // ── D. Admin Dispora Kab/Kota ────────────────────────────────────────

    /**
     * Keputusan UAT 23 September 2026 menggantikan aturan lama "wajib satu
     * domain": Admin Dispora Kab/Kota menaungi seluruh bidang di wilayahnya,
     * dan domain sisa konfigurasi lama pada akun tidak mempersempitnya.
     */
    public function test_admin_kab_kota_melihat_seluruh_bidang_hanya_di_wilayahnya()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Atlet Masyarakat Surabaya', $this->surabaya, [
            ['jenis' => $this->masyarakat, 'cabor' => null],
        ]);
        $this->orang('Atlet Prestasi Malang', $this->malang, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'admin_kab@contoh.test',
        ]);

        $this->masuk($adminKab);

        // Seluruh bidang dan cabor di wilayahnya; wilayah lain tetap tertutup.
        $this->assertSame(['Atlet Masyarakat Surabaya', 'Atlet Prestasi Surabaya'], $this->namaPadaDaftarOrang());
    }

    // ── E. Admin Pengprov Cabor ──────────────────────────────────────────

    public function test_admin_pengprov_dibatasi_domain_dan_cabor_pada_relasi_status_yang_sama()
    {
        // Cocok: domain dan cabor berada pada satu baris status.
        $this->orang('Cocok Satu Status', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        // Perangkap: domain cocok pada satu status, cabor cocok pada status
        // lain. Tidak boleh lolos.
        $this->orang('Silang Antar Status', $this->malang, [
            ['jenis' => $this->prestasi,   'cabor' => $this->atletik],
            ['jenis' => $this->masyarakat, 'cabor' => $this->renang],
        ]);

        // Cabor benar tetapi domain berbeda.
        $this->orang('Cabor Benar Domain Lain', $this->surabaya, [
            ['jenis' => $this->masyarakat, 'cabor' => $this->renang],
        ]);

        $pengprov = $this->akun('Admin Pengprov', [
            'jenis_id' => $this->prestasi->id,
            'cabor_id' => $this->renang->id,
        ]);

        $this->masuk($pengprov);

        $this->assertSame(['Cocok Satu Status'], $this->namaPadaDaftarOrang());
    }

    public function test_detail_orang_tidak_membocorkan_status_di_luar_cakupan()
    {
        $orang = $this->orang('Atlet Dua Status', $this->surabaya, [
            ['jenis' => $this->prestasi,   'cabor' => $this->renang],
            ['jenis' => $this->masyarakat, 'cabor' => $this->renang],
        ]);

        $pengprov = $this->akun('Admin Pengprov', [
            'jenis_id' => $this->prestasi->id,
            'cabor_id' => $this->renang->id,
        ]);

        $r = $this->masuk($pengprov)->getJson("/api/v1/orang/{$orang->id}");
        $r->assertOk();

        // Kunci relasi pada JSON memakai snake_case (status_list), sesuai
        // serialisasi bawaan Eloquent.
        $domain = collect($r->json('status_list'))->pluck('jenis_id')->unique()->values()->all();
        $this->assertSame([$this->prestasi->id], $domain);

        // Endpoint status pun tidak membocorkan baris di luar cakupan.
        $rs = $this->masuk($pengprov)->getJson("/api/v1/orang/{$orang->id}/status");
        $rs->assertOk();
        $this->assertSame(
            [$this->prestasi->id],
            collect($rs->json())->pluck('jenis_id')->unique()->values()->all()
        );
    }

    // ── Statistik, ekspor, dan manipulasi payload ────────────────────────

    public function test_statistik_dasbor_mengikuti_cakupan_yang_sama_dengan_daftar()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Atlet Prestasi Malang', $this->malang, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'kab@contoh.test',
        ]);

        $r = $this->masuk($adminKab)->getJson('/api/v1/dashboard/stats');
        $r->assertOk();
        $this->assertSame(1, $r->json('total_orang'));

        $adminProv = $this->akun('Admin Dispora Provinsi');
        $rp = $this->masuk($adminProv)->getJson('/api/v1/dashboard/stats');
        $rp->assertOk();
        $this->assertSame(2, $rp->json('total_orang'));
    }

    public function test_ekspor_mengikuti_cakupan_dan_menolak_tipe_di_luar_kewenangan()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Atlet Prestasi Malang', $this->malang, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'kab2@contoh.test',
        ]);

        $this->masuk($adminKab);

        // Isi ekspor mengikuti cakupan yang sama dengan daftar.
        $this->assertCount(1, (new DataExport('orang'))->collection());

        // Daftar akun dan log sistem bukan kewenangannya, termasuk lewat ekspor.
        $this->masuk($adminKab)->getJson('/api/v1/export/users')->assertForbidden();
        $this->masuk($adminKab)->getJson('/api/v1/export/log-sistem')->assertForbidden();
    }

    public function test_filter_di_luar_cakupan_tidak_melebarkan_hasil()
    {
        $this->orang('Atlet Prestasi Malang', $this->malang, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'kab3@contoh.test',
        ]);

        // Memaksa domisili wilayah lain lewat query string tidak membuka apa pun.
        $r = $this->masuk($adminKab)->getJson('/api/v1/orang?domisili_id=' . $this->malang->id);
        $r->assertOk();
        $this->assertSame(0, $r->json('total'));
    }

    public function test_manipulasi_id_pada_payload_ditolak_dan_operasi_sah_tetap_berhasil()
    {
        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'kab4@contoh.test',
        ]);

        // Wilayah lain lewat payload: ditolak, tidak ada baris yang lahir.
        $this->masuk($adminKab)->postJson('/api/v1/orang', [
            'nama'        => 'Selundupan Malang',
            'domisili_id' => $this->malang->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('orang', ['nama' => 'Selundupan Malang']);

        // Wilayah sendiri: berhasil.
        $this->masuk($adminKab)->postJson('/api/v1/orang', [
            'nama'        => 'Warga Surabaya',
            'domisili_id' => $this->surabaya->id,
        ])->assertCreated();

        $this->assertDatabaseHas('orang', [
            'nama'        => 'Warga Surabaya',
            'domisili_id' => $this->surabaya->id,
        ]);
    }

    public function test_akun_berdomain_dapat_menyimpan_orang_baru_lalu_statusnya()
    {
        // Penyimpanan berlangsung dua langkah: data pribadi dulu, status
        // menyusul. Akun berdomain harus tetap dapat menyentuh orang yang baru
        // saja ia simpan, walau orang itu belum punya domain apa pun.
        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'dua-langkah@contoh.test',
        ]);

        $buat = $this->masuk($adminKab)->postJson('/api/v1/orang', [
            'nama'        => 'Atlet Baru Surabaya',
            'domisili_id' => $this->surabaya->id,
        ]);
        $buat->assertCreated();
        $orangId = $buat->json('id');

        // Langkah kedua tidak boleh berakhir 404 karena orangnya belum berdomain.
        $this->masuk($adminKab)->getJson("/api/v1/orang/{$orangId}")->assertOk();

        $peran = Peran::where('jenis_id', $this->prestasi->id)->firstOrFail();

        $this->masuk($adminKab)->postJson("/api/v1/orang/{$orangId}/status/batch", [
            'items' => [[
                'jenis_id' => $this->prestasi->id,
                'peran_id' => $peran->id,
                'cabor_id' => $this->renang->id,
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('orang_status', [
            'orang_id' => $orangId,
            'jenis_id' => $this->prestasi->id,
        ]);

        // Sesudah berdomain, aturan pencocokan berlaku penuh lagi: akun
        // berdomain lain tetap tidak melihatnya.
        $adminBidangLain = $this->akun('Admin Bidang Provinsi', ['jenis_id' => $this->masyarakat->id]);
        $this->masuk($adminBidangLain)->getJson("/api/v1/orang/{$orangId}")->assertNotFound();
    }

    public function test_akun_bercabor_tidak_dapat_menambah_status_di_luar_cabornya()
    {
        $orang = $this->orang('Atlet Renang', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $pengprov = $this->akun('Admin Pengprov', [
            'jenis_id' => $this->prestasi->id,
            'cabor_id' => $this->renang->id,
        ]);

        $peranPrestasi = Peran::where('jenis_id', $this->prestasi->id)->firstOrFail();

        // Cabor lain ditolak.
        $this->masuk($pengprov)->postJson("/api/v1/orang/{$orang->id}/status", [
            'jenis_id' => $this->prestasi->id,
            'peran_id' => $peranPrestasi->id,
            'cabor_id' => $this->atletik->id,
        ])->assertForbidden();

        // Cabor sendiri tetap berhasil.
        $peranLain = Peran::where('jenis_id', $this->prestasi->id)->skip(1)->firstOrFail();

        $this->masuk($pengprov)->postJson("/api/v1/orang/{$orang->id}/status", [
            'jenis_id' => $this->prestasi->id,
            'peran_id' => $peranLain->id,
            'cabor_id' => $this->renang->id,
        ])->assertCreated();

        $this->assertDatabaseHas('orang_status', [
            'orang_id' => $orang->id,
            'peran_id' => $peranLain->id,
            'cabor_id' => $this->renang->id,
        ]);
    }

    // ── Event: hak melihat berbeda dari hak mengelola ────────────────────

    public function test_event_multi_cabor_terlihat_oleh_akun_bercabor_tetapi_tidak_dapat_dikelola_nonpembuat()
    {
        $pembuat = $this->akun('Admin Dispora Provinsi');
        $skalaProvinsi = Skala::where('nama', 'Provinsi')->firstOrFail();

        $event = Event::withoutGlobalScope('tenancy')->create([
            'nama'            => 'Porprov Multi Cabor',
            'jenis_id'        => $this->prestasi->id,
            'jenis_event'     => 'multi event',
            'penyelenggara'   => 'Dispora Jatim',
            'skala_id'        => $skalaProvinsi->id,
            'status'          => 'aktif',
            'approval_status' => 'approved',
            'created_by'      => $pembuat->id,
        ]);
        $event->cabors()->sync([$this->renang->id, $this->atletik->id]);

        $pengprovRenang = $this->akun('Admin Pengprov', [
            'jenis_id' => $this->prestasi->id,
            'cabor_id' => $this->renang->id,
        ]);

        // Terlihat karena cabor akunnya termasuk daftar cabor event.
        $r = $this->masuk($pengprovRenang)->getJson('/api/v1/events');
        $r->assertOk();
        $this->assertSame(['Porprov Multi Cabor'], collect($r->json('data'))->pluck('nama')->all());

        $this->masuk($pengprovRenang)->getJson("/api/v1/events/{$event->id}")->assertOk();

        // Melihat bukan mengelola: bukan pembuatnya, jadi ubah dan hapus ditolak.
        $this->masuk($pengprovRenang)->putJson("/api/v1/events/{$event->id}", [
            'nama'          => 'Diganti Diam-diam',
            'jenis_id'      => $this->prestasi->id,
            'jenis_event'   => 'multi event',
            'penyelenggara' => 'Dispora Jatim',
        ])->assertForbidden();

        $this->masuk($pengprovRenang)->deleteJson("/api/v1/events/{$event->id}")->assertForbidden();

        $this->assertDatabaseHas('events', ['id' => $event->id, 'nama' => 'Porprov Multi Cabor']);

        // Event di luar cabor akun tidak terlihat sama sekali.
        $eventLain = Event::withoutGlobalScope('tenancy')->create([
            'nama'            => 'Kejuaraan Atletik',
            'jenis_id'        => $this->prestasi->id,
            'jenis_event'     => 'single event',
            'penyelenggara'   => 'Pengprov Atletik',
            'skala_id'        => $skalaProvinsi->id,
            'status'          => 'aktif',
            'approval_status' => 'approved',
            'created_by'      => $pembuat->id,
        ]);
        $eventLain->cabors()->sync([$this->atletik->id]);

        $this->masuk($pengprovRenang)->getJson("/api/v1/events/{$eventLain->id}")->assertNotFound();
    }

    // ── Perubahan cakupan akun ───────────────────────────────────────────

    public function test_perubahan_cakupan_akun_tidak_meninggalkan_akses_lama()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Atlet Prestasi Malang', $this->malang, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'pindah@contoh.test',
        ]);

        $this->masuk($adminKab);
        $this->assertSame(['Atlet Prestasi Surabaya'], $this->namaPadaDaftarOrang());

        $versiLama = $adminKab->auth_session_version;

        // SuperAdmin memindahkan wilayah akun tersebut.
        $superadmin = $this->akun('SuperAdmin');
        $this->masuk($superadmin)->putJson("/api/v1/users/{$adminKab->id}", [
            'name'        => $adminKab->name,
            'username'    => $adminKab->username,
            'email'       => $adminKab->email,
            'role'        => 'Admin Dispora Kab/Kota',
            'kab_kota_id' => $this->malang->id,
        ])->assertOk();

        $adminKab->refresh();
        $this->assertSame($this->malang->id, $adminKab->kab_kota_id);

        // Sesi lama ditolak karena versi sesinya sudah naik.
        $this->assertGreaterThan($versiLama, $adminKab->auth_session_version);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($adminKab, 'web')->withSession([
            'mfa_verified'         => true,
            'mfa_verified_user_id' => $adminKab->id,
            'auth_session_version' => $versiLama,
            'password_hash_web'    => $adminKab->getAuthPassword(),
        ])->getJson('/api/v1/orang')->assertStatus(401);

        // Sesi baru melihat wilayah baru, bukan wilayah lama.
        $this->masuk($adminKab);
        $this->assertSame(['Atlet Prestasi Malang'], $this->namaPadaDaftarOrang());
    }

    // ── Halaman publik ───────────────────────────────────────────────────

    public function test_halaman_publik_tidak_ikut_disempitkan_cakupan_akun_admin()
    {
        $this->orang('Atlet Prestasi Surabaya', $this->surabaya, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);
        $this->orang('Atlet Prestasi Malang', $this->malang, [
            ['jenis' => $this->prestasi, 'cabor' => $this->renang],
        ]);

        $adminKab = $this->akun('Admin Dispora Kab/Kota', [
            'kab_kota_id' => $this->surabaya->id,
            'jenis_id'    => $this->prestasi->id,
            'email'       => 'publik@contoh.test',
        ]);

        $r = $this->masuk($adminKab)->getJson('/api/v1/public/orang?per_page=100');
        $r->assertOk();
        $this->assertSame(2, $r->json('total'));

        // Akun yang cakupan wajibnya belum lengkap pun tidak membuat halaman
        // publik menjadi kosong.
        $bidangTanpaDomain = $this->akun('Admin Bidang Provinsi');
        $rb = $this->masuk($bidangTanpaDomain)->getJson('/api/v1/public/orang?per_page=100');
        $rb->assertOk();
        $this->assertSame(2, $rb->json('total'));
    }
}
