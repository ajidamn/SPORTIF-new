<?php

namespace Tests\Feature;

use App\Models\Cabor;
use App\Models\FasilitasPrasarana;
use App\Models\FotoPrasarana;
use App\Models\Jenis;
use App\Models\KabKota;
use App\Models\Prasarana;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Keputusan UAT 24 September 2026: katalog prasarana Jawa Timur boleh dibaca
 * lintas domain/cabor/wilayah (baca saja), tetapi hak tulis tetap terbatas
 * pada cakupan tulis akun. Katalog memakai kolom eksplisit yang sama dengan
 * detail publik — narahubung, telepon, dan kolom internal tidak ikut.
 */
class KatalogPrasaranaLintasCakupanTest extends TestCase
{
    use RefreshDatabase;

    private KabKota $sby;
    private KabKota $mlg;
    private Jenis $prestasi;
    private Cabor $caborA;
    private Cabor $caborB;
    private Prasarana $pSby;
    private Prasarana $pMlg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);

        $this->sby = KabKota::where('name', 'Kota Surabaya')->firstOrFail();
        $this->mlg = KabKota::where('name', 'Kota Malang')->firstOrFail();
        $this->prestasi = Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
        $this->caborA = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->firstOrFail();
        $this->caborB = Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->skip(1)->firstOrFail();

        $this->pSby = $this->prasarana('Stadion Surabaya', $this->sby, $this->caborA);
        $this->pMlg = $this->prasarana('GOR Malang', $this->mlg, $this->caborB);
    }

    private function prasarana(string $nama, KabKota $kab, Cabor $cabor): Prasarana
    {
        $p = Prasarana::withoutGlobalScope('tenancy')->create([
            'nama' => $nama, 'lokasi_id' => $kab->id, 'jenis_id' => $this->prestasi->id,
            'narahubung' => 'Narahubung Pribadi ' . $nama, 'telp_narahubung' => '081234567890',
            'kapasitas' => 5000, 'kategori' => 'Stadion (Sepak bola, atletik)',
            'alamat' => 'Jalan ' . $nama,
        ]);
        $p->cabors()->sync([$cabor->id]);
        FasilitasPrasarana::create(['prasarana_id' => $p->id, 'nama' => 'Tribun ' . $nama, 'jumlah' => 1, 'kondisi' => 'Baik']);
        FotoPrasarana::create(['prasarana_id' => $p->id, 'foto' => "prasarana/{$p->id}/fotos/uji.webp"]);

        return $p;
    }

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

    // ── 4. Katalog lintas cakupan tanpa field sensitif ──────────────────

    public function test_admin_pengprov_membaca_katalog_lintas_cabor_dan_wilayah_tanpa_field_sensitif()
    {
        $this->masuk($this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborA->id]));

        $r = $this->getJson('/api/v1/prasarana/katalog?per_page=100')->assertOk();
        $this->assertEqualsCanonicalizing(['Stadion Surabaya', 'GOR Malang'], collect($r->json('data'))->pluck('nama')->all());
        $this->assertSame(2, $r->json('total'));

        // Admin Pengprov bukan role pengelola prasarana: seluruhnya baca saja.
        $this->assertSame([false, false], collect($r->json('data'))->pluck('dapat_dikelola')->all());

        $isi = strtolower($r->getContent());
        $this->assertStringNotContainsString('narahubung', $isi);
        $this->assertStringNotContainsString('081234567890', $isi);
        $this->assertStringNotContainsString('telp', $isi);

        $detail = $this->getJson("/api/v1/prasarana/katalog/{$this->pMlg->id}")->assertOk();
        $detail->assertJsonPath('nama', 'GOR Malang')
            ->assertJsonPath('lokasi', 'Kota Malang')
            ->assertJsonPath('kapasitas', 5000)
            ->assertJsonPath('fasilitas.0.nama', 'Tribun GOR Malang')
            ->assertJsonPath('dapat_dikelola', false);
        $this->assertNotEmpty($detail->json('fotos'));
        $this->assertStringNotContainsString('narahubung', strtolower($detail->getContent()));
        $this->assertStringNotContainsString('081234567890', $detail->getContent());

        // Detail INTERNAL (dengan narahubung) tetap ter-scope.
        $this->getJson("/api/v1/prasarana/{$this->pMlg->id}")->assertNotFound();
        $this->getJson("/api/v1/prasarana/{$this->pSby->id}")->assertOk();
    }

    public function test_penyaring_katalog_lintas_cakupan_dan_reset_kembali_ke_seluruh_katalog()
    {
        $this->masuk($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]));

        $nama = fn ($q) => collect($this->getJson('/api/v1/prasarana/katalog?per_page=100' . $q)->assertOk()->json('data'))->pluck('nama')->all();

        // Wilayah lain boleh ditelusuri di katalog…
        $this->assertSame(['GOR Malang'], $nama('&lokasi_id=' . $this->mlg->id));
        $this->assertSame(['GOR Malang'], $nama('&cabor_id=' . $this->caborB->id));
        // …Reset kembali ke seluruh katalog…
        $this->assertCount(2, $nama(''));
        // …dan "yang dapat saya kelola" hanya cakupan tulis.
        $this->assertSame(['Stadion Surabaya'], $nama('&kelolaan=1'));

        $baris = collect($this->getJson('/api/v1/prasarana/katalog?per_page=100')->json('data'))->keyBy('nama');
        $this->assertTrue($baris['Stadion Surabaya']['dapat_dikelola']);
        $this->assertFalse($baris['GOR Malang']['dapat_dikelola']);

        // Daftar internal (untuk formulir kelola) tetap dalam cakupan.
        $this->assertSame(['Stadion Surabaya'], collect($this->getJson('/api/v1/prasarana?per_page=100')->json('data'))->pluck('nama')->all());
    }

    // ── 5. Hak tulis tetap terbatas pada seluruh endpoint ───────────────

    public function test_prasarana_di_luar_cakupan_tulis_tidak_dapat_diubah_lewat_semua_endpoint()
    {
        Storage::fake('public');
        $this->masuk($this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]));

        $id = $this->pMlg->id;
        $fasilitas = FasilitasPrasarana::where('prasarana_id', $id)->firstOrFail();
        $foto = FotoPrasarana::where('prasarana_id', $id)->firstOrFail();

        $this->putJson("/api/v1/prasarana/{$id}", ['nama' => 'Diubah', 'lokasi_id' => $this->sby->id])->assertNotFound();
        $this->deleteJson("/api/v1/prasarana/{$id}")->assertNotFound();
        $this->postJson("/api/v1/prasarana/{$id}/fasilitas", ['nama' => 'Fasilitas Titipan'])->assertNotFound();
        $this->putJson("/api/v1/prasarana/{$id}/fasilitas/{$fasilitas->id}", ['nama' => 'Diubah'])->assertNotFound();
        $this->deleteJson("/api/v1/prasarana/{$id}/fasilitas/{$fasilitas->id}")->assertNotFound();
        $this->post("/api/v1/prasarana/{$id}/foto", ['fotos' => [UploadedFile::fake()->image('a.jpg')]], ['Accept' => 'application/json'])->assertNotFound();
        $this->deleteJson("/api/v1/prasarana/foto/{$foto->id}")->assertNotFound();
        // Konteks katalog pada payload/query tidak membuka hak tulis.
        $this->putJson("/api/v1/prasarana/{$id}?katalog=1&konteks=publik", ['nama' => 'Diubah', 'katalog' => true])->assertNotFound();

        $segar = Prasarana::withoutGlobalScope('tenancy')->findOrFail($id);
        $this->assertSame('GOR Malang', $segar->nama);
        $this->assertSame($this->mlg->id, (int) $segar->lokasi_id);
        $this->assertDatabaseHas('fasilitas_prasarana', ['id' => $fasilitas->id, 'nama' => 'Tribun GOR Malang']);
        $this->assertDatabaseMissing('fasilitas_prasarana', ['nama' => 'Fasilitas Titipan']);
        $this->assertDatabaseHas('foto_prasarana', ['id' => $foto->id]);
        $this->assertSame(1, FotoPrasarana::where('prasarana_id', $id)->count());

        // Sisi sah: prasarana dalam cakupan tetap dapat diubah.
        $this->putJson("/api/v1/prasarana/{$this->pSby->id}", ['nama' => 'Stadion Surabaya Baru', 'lokasi_id' => $this->sby->id])->assertOk();
        $this->assertDatabaseHas('prasarana', ['id' => $this->pSby->id, 'nama' => 'Stadion Surabaya Baru']);
    }

    public function test_role_bukan_pengelola_dan_baca_saja_tidak_dapat_menulis_walau_membaca_katalog()
    {
        foreach ([
            $this->akun('Admin Pengprov', ['jenis_id' => $this->prestasi->id, 'cabor_id' => $this->caborA->id]),
            $this->akun('Kepala Dinas Kab/Kota', ['kab_kota_id' => $this->sby->id]),
        ] as $akun) {
            $this->masuk($akun);
            $this->getJson('/api/v1/prasarana/katalog')->assertOk();
            $this->assertSame([], collect($this->getJson('/api/v1/prasarana/katalog?kelolaan=1')->json('data'))->all());
            $this->putJson("/api/v1/prasarana/{$this->pSby->id}", ['nama' => 'Diubah Bukan Pengelola'])->assertForbidden();
            $this->postJson('/api/v1/prasarana', ['nama' => 'Baru Bukan Pengelola'])->assertForbidden();
        }

        $this->assertDatabaseMissing('prasarana', ['nama' => 'Diubah Bukan Pengelola']);
        $this->assertDatabaseMissing('prasarana', ['nama' => 'Baru Bukan Pengelola']);
    }

    public function test_halaman_prasarana_memakai_katalog_dan_tidak_mengunci_penyaring_katalog()
    {
        $akun = $this->akun('Admin Dispora Kab/Kota', ['kab_kota_id' => $this->sby->id]);
        $html = $this->masuk($akun)->get('/admin/prasarana')->assertOk()->getContent();

        $this->assertStringContainsString("listApi: '/api/v1/prasarana/katalog'", $html);
        $this->assertStringContainsString('filterKatalog: true', $html);
    }
}
