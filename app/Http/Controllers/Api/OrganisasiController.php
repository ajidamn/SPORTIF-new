<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Organisasi, LogSistem};
use App\Support\KewenanganModul;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class OrganisasiController extends Controller
{
    use \App\Traits\MenjagaCakupan;

    public function index(Request $r)
    {
        // Wilayah, domain, dan cabor akun diterapkan TenancyScope; penyaring
        // di bawah hanya mempersempit, tidak pernah melebarkan.
        $r->validate([
            'search'      => 'nullable|string|max:100',
            'jenis_id'    => 'nullable|integer',
            'cabor_id'    => 'nullable|integer',
            'kab_kota_id' => 'nullable|integer',
            'status'      => 'nullable|string|max:20',
            'per_page'    => 'nullable|integer|min:1|max:100',
        ]);

        $q = Organisasi::with(['jenis', 'kabKota', 'cabor']);

        if ($r->search)      $q->where('nama', 'like', "%{$r->search}%");
        if ($r->jenis_id)    $q->where('jenis_id', $r->jenis_id);
        if ($r->cabor_id)    $q->where('cabor_id', $r->cabor_id);
        if ($r->status)      $q->where('status', $r->status);
        if ($r->kab_kota_id) $q->where('kab_kota_id', $r->kab_kota_id);

        // Dipakai dropdown organisasi pada modul lain (status orang): hanya
        // organisasi yang terjangkau akun, tanpa kolom kontak.
        if ($r->has('all')) {
            return response()->json($q->orderBy('nama')->get(['id', 'nama', 'jenis_id', 'cabor_id', 'kab_kota_id']));
        }

        $perPage = min(max((int) $r->input('per_page', 15), 1), 100);
        $halaman = $q->latest()->paginate($perPage);

        // Tanda hak kelola per baris, supaya antarmuka hanya menampilkan
        // tombol ubah/hapus pada organisasi yang memang boleh dikelola.
        // Penegakan sesungguhnya tetap di update()/destroy().
        $user = $r->user();
        $penuh = KewenanganModul::kelolaOrganisasiPenuh($user);
        $tertugas = KewenanganModul::kelolaOrganisasiTertugas($user)
            ? $user->organisasiDitugaskan()->pluck('organisasi.id')->map(fn ($id) => (int) $id)->all()
            : [];
        $roles = $user?->getRoleNames()->all() ?? [];

        $halaman->getCollection()->each(function (Organisasi $o) use ($penuh, $tertugas, $roles) {
            $o->setAttribute('boleh_kelola', $penuh
                || (in_array((int) $o->id, $tertugas, true) && KewenanganModul::tingkatSesuai($roles, $o->skala_id)));
        });

        return response()->json($halaman);
    }

    public function publicIndex(Request $r)
    {
        $q = Organisasi::with(['jenis:id,nama', 'kabKota:id,name', 'skala:id,nama'])
            ->select('id', 'jenis_id', 'kab_kota_id', 'skala_id', 'nama', 'status',
                     'sk_pendirian', 'tgl_sk_pendirian');
        // Hanya yang aktif untuk publik
        $q->where('status', 'aktif');

        if ($r->jenis_id)    $q->where('jenis_id', $r->jenis_id);
        if ($r->kab_kota_id) $q->where('kab_kota_id', $r->kab_kota_id);

        if ($r->search) {
            $q->where('nama', 'like', "%{$r->search}%");
        }

        if ($r->skala) {
            $q->whereHas('skala', function($query) use ($r) {
                // If front-end sends Kabupaten/Kota, map it to Daerah if needed, or just match exactly
                if ($r->skala == 'Kabupaten/Kota') {
                    $query->whereIn('nama', ['Kabupaten/Kota', 'Daerah']);
                } else {
                    $query->where('nama', $r->skala);
                }
            });
        }

        $hal = $q->latest()->paginate($r->per_page ?? 12);

        // Kolom kontak (narahubung, telp, email) tidak dikirim ke publik.
        $hal->getCollection()->transform(fn($o) => [
            'id'       => $o->id,
            'nama'     => $o->nama,
            'status'   => $o->status,
            'bidang'   => $o->jenis->nama ?? null,
            'kab_kota' => $o->kabKota->name ?? null,
            'skala'    => $o->skala->nama ?? null,
        ]);

        return response()->json($hal);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'jenis_id' => 'required|exists:jenis,id',
            'cabor_id' => 'nullable|exists:cabors,id',
            'nama' => 'required',
            'alamat' => 'nullable',
            'telp' => 'nullable',
            'narahubung' => 'nullable',
            'email' => 'nullable|email',
            'sk_pendirian' => 'nullable',
            'tgl_sk_pendirian' => 'nullable|date',
            'longitude' => 'nullable',
            'latitude' => 'nullable',
            'status' => 'nullable',
            'skala_id' => 'nullable|exists:skala,id',
            'kab_kota_id' => 'nullable|exists:kab_kota,id',
            'logo' => 'nullable|image|max:2048'
        ]);

        // Wilayah dan domain di luar cakupan akun ditolak, termasuk bila
        // dikirim langsung ke API tanpa lewat formulir.
        $d = $this->terapkanCakupan($d, ['kab_kota_id' => 'wilayah', 'jenis_id' => 'jenis', 'cabor_id' => 'cabor']);
        $this->pastikanCaborSesuaiDomain($d['cabor_id'] ?? null, (int) $d['jenis_id']);

        $user = $r->user();
        $tertugas = KewenanganModul::kelolaOrganisasiTertugas($user);
        if (! $tertugas && ! KewenanganModul::kelolaOrganisasiPenuh($user)) {
            abort(403, 'Akses ditolak: role akun Anda tidak berwenang menambah organisasi.');
        }
        $this->pastikanTingkatSesuai($user, $d['skala_id'] ?? null);

        if ($r->hasFile('logo')) {
            $d['logo'] = $this->uploadWebp($r->file('logo'));
        }

        // Organisasi baru dan penugasan pembuatnya disimpan dalam satu
        // transaksi. Payload tidak pernah menentukan siapa yang ditugaskan.
        try {
            $m = DB::transaction(function () use ($d, $user, $tertugas) {
                $m = Organisasi::create($d);

                if ($tertugas) {
                    $m->pengelola()->attach($user->id, ['ditugaskan_oleh' => $user->id]);
                }

                LogSistem::catat('CREATE', 'Organisasi', "Menambah: {$m->nama}"
                    . ($tertugas ? ' (ditugaskan otomatis kepada pembuatnya)' : ''));

                return $m;
            });
        } catch (\Throwable $e) {
            if (! empty($d['logo'])) {
                Storage::disk('public')->delete($d['logo']);
            }
            throw $e;
        }

        return response()->json($m, 201);
    }

    public function show(Organisasi $organisasi)
    {
        return response()->json($organisasi->load(['jenis','skala','kabKota','cabor','pengurus.ketua','pengurus.sekretaris']));
    }

    public function publicShow($id)
    {
        // T-4: the public payload only needs the officer names. Loading the full
        // Orang model would serialise nik (decrypted by cast), telp, alamat and
        // tgl_lahir even though the UI never renders them.
        $organisasi = Organisasi::with([
            'jenis:id,nama',
            'skala:id,nama',
            'kabKota:id,name',
            'pengurus:id,organisasi_id,ketua_id,sekretaris_id,bendahara_id,tgl_awal,tgl_akhir',
            'pengurus.ketua:id,nama',
            'pengurus.sekretaris:id,nama',
            'pengurus.bendahara:id,nama',
        ])->find($id, ['id', 'jenis_id', 'kab_kota_id', 'skala_id', 'nama', 'status',
                       'alamat', 'sk_pendirian', 'tgl_sk_pendirian', 'logo']);

        if (!$organisasi) {
            return response()->json(['message' => 'Organisasi tidak ditemukan.'], 404);
        }

        // Payload disusun kolom per kolom: `narahubung`, `telp`, dan `email`
        // tidak pernah ikut, dan pengurus hanya diwakili namanya (T-4).
        return response()->json([
            'id'       => $organisasi->id,
            'nama'     => $organisasi->nama,
            'status'   => $organisasi->status,
            'bidang'   => $organisasi->jenis->nama ?? null,
            'kab_kota' => $organisasi->kabKota->name ?? null,
            'skala'    => $organisasi->skala->nama ?? null,
            'logo'     => $organisasi->logo ? asset('storage/' . $organisasi->logo) : null,
            // Aturan penyajian yang sama dengan kartu: organisasi berskala
            // Provinsi menaungi seluruh Jawa Timur. Data wilayah tersimpan
            // tidak diubah, hanya labelnya yang disiapkan di sini.
            'wilayah'  => ($organisasi->skala->nama ?? null) === 'Provinsi'
                ? 'Jawa Timur'
                : ($organisasi->kabKota->name ?? null),
            'alamat'   => $organisasi->alamat,
            'sk_pendirian'     => $organisasi->sk_pendirian,
            'tgl_sk_pendirian' => $organisasi->tgl_sk_pendirian?->format('d/m/Y'),
            'pengurus' => $organisasi->pengurus->map(fn($p) => [
                'ketua'      => $p->ketua->nama ?? null,
                'sekretaris' => $p->sekretaris->nama ?? null,
                'bendahara'  => $p->bendahara->nama ?? null,
                'periode'    => $p->tgl_awal && $p->tgl_akhir
                    ? $p->tgl_awal->format('Y') . '–' . $p->tgl_akhir->format('Y')
                    : null,
            ])->values(),
        ]);
    }

    public function update(Request $r, Organisasi $organisasi)
    {
        // Organisasi di luar cakupan sudah berakhir 404 pada route model
        // binding (TenancyScope). Role organisasi hanya boleh mengubah
        // organisasi yang ditugaskan kepadanya. Nilai baru diperiksa terpisah
        // di bawah supaya data tidak dapat dipindahkan keluar cakupan.
        $this->pastikanBolehKelola($r, $organisasi);

        $d = $r->validate([
            'jenis_id' => 'required|exists:jenis,id',
            'cabor_id' => 'nullable|exists:cabors,id',
            'nama' => 'required',
            'alamat' => 'nullable',
            'telp' => 'nullable',
            'narahubung' => 'nullable',
            'email' => 'nullable|email',
            'sk_pendirian' => 'nullable',
            'tgl_sk_pendirian' => 'nullable|date',
            'longitude' => 'nullable',
            'latitude' => 'nullable',
            'status' => 'nullable',
            'skala_id' => 'nullable|exists:skala,id',
            'kab_kota_id' => 'nullable|exists:kab_kota,id',
            'logo' => 'nullable|image|max:2048'
        ]);

        $d = $this->terapkanCakupan($d, ['kab_kota_id' => 'wilayah', 'jenis_id' => 'jenis', 'cabor_id' => 'cabor']);

        // Cabor yang berlaku sesudah penyimpanan: nilai baru bila dikirim,
        // selain itu nilai lama. Keduanya harus sah untuk domain yang baru —
        // berganti domain tidak boleh meninggalkan cabor yang tidak sah.
        $caborEfektif = array_key_exists('cabor_id', $d) ? $d['cabor_id'] : $organisasi->cabor_id;
        $this->pastikanCaborSesuaiDomain($caborEfektif, (int) $d['jenis_id']);
        $this->pastikanTingkatSesuai($r->user(), array_key_exists('skala_id', $d) ? $d['skala_id'] : $organisasi->skala_id);

        if ($r->hasFile('logo')) {
            if ($organisasi->logo) {
                Storage::disk('public')->delete($organisasi->logo);
            }
            $d['logo'] = $this->uploadWebp($r->file('logo'));
        }

        $organisasi->update($d);
        LogSistem::catat('UPDATE','Organisasi',"Update: {$organisasi->nama}");
        return response()->json($organisasi);
    }

    public function destroy(Request $r, Organisasi $organisasi)
    {
        $this->pastikanBolehKelola($r, $organisasi);

        if ($organisasi->logo) {
            Storage::disk('public')->delete($organisasi->logo);
        }
        LogSistem::catat('DELETE','Organisasi',"Menghapus: {$organisasi->nama}");
        $organisasi->delete();
        return response()->json(['message'=>'Deleted']);
    }

    /**
     * Hak mengubah/menghapus organisasi ini, diperiksa ulang setiap permintaan
     * sehingga pencabutan penugasan langsung berlaku.
     */
    private function pastikanBolehKelola(Request $r, Organisasi $organisasi): void
    {
        if (KewenanganModul::bolehKelolaOrganisasi($r->user(), $organisasi)) {
            return;
        }

        abort(403, KewenanganModul::kelolaOrganisasiTertugas($r->user())
            ? 'Organisasi ini belum ditugaskan kepada akun Anda. Hubungi SuperAdmin untuk penugasan organisasi.'
            : 'Akses ditolak: akun Anda tidak berwenang mengubah organisasi ini.');
    }

    /** Skala organisasi harus sesuai tingkat role organisasi akun. */
    private function pastikanTingkatSesuai($user, $skalaId): void
    {
        if ($user && ! KewenanganModul::tingkatSesuai($user->getRoleNames()->all(), $skalaId)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'skala_id' => ['Skala organisasi tidak sesuai tingkat akun Anda (akun tingkat kabupaten/kota hanya untuk organisasi berskala Daerah; akun tingkat provinsi tidak untuk organisasi berskala Daerah).'],
            ]);
        }
    }

    /**
     * Cabor organisasi harus cocok dengan domainnya.
     *
     * Hanya Olahraga Prestasi dan Olahraga Masyarakat yang mengenal cabor;
     * domain lain tidak boleh menyimpan cabor, dan cabor harus bertipe sesuai
     * domainnya.
     */
    private function pastikanCaborSesuaiDomain($caborId, int $jenisId): void
    {
        if ($caborId === null || $caborId === '') {
            return;
        }

        $tipeWajib = \App\Models\Cabor::TIPE_PER_JENIS[$jenisId] ?? null;

        if ($tipeWajib === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'cabor_id' => ['Domain organisasi ini tidak memakai cabang olahraga. Kosongkan pilihan Cabor.'],
            ]);
        }

        if (\App\Models\Cabor::whereKey($caborId)->value('tipe') !== $tipeWajib) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'cabor_id' => ['Cabang olahraga yang dipilih bukan milik domain organisasi ini.'],
            ]);
        }
    }

    private function uploadWebp($file)
    {
        $manager = new ImageManager(new Driver());
        $img = $manager->read($file->getRealPath());

        $filename = 'organisasi/' . uniqid() . '.webp';

        Storage::disk('public')->makeDirectory('organisasi');

        $encoded = $img->toWebp(80);
        Storage::disk('public')->put($filename, $encoded->toString());

        return $filename;
    }
}
