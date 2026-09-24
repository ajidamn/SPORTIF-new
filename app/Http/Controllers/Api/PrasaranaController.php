<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FasilitasPrasarana;
use App\Models\FotoPrasarana;
use App\Models\LogSistem;
use App\Models\Prasarana;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrasaranaController extends Controller
{
    use \App\Traits\MenjagaCakupan;

    // ── Index (admin & public) ───────────────────────────────

    /**
     * Daftar prasarana DALAM CAKUPAN akun (data internal, termasuk narahubung).
     * Dipakai formulir kelola dan dropdown modul lain. Katalog lintas cakupan
     * memakai katalogIndex dengan kolom eksplisit.
     */
    public function index(Request $r)
    {
        $r->validate([
            'search'    => 'nullable|string|max:100',
            'lokasi_id' => 'nullable|integer',
            'jenis_id'  => 'nullable|integer',
            'cabor_id'  => 'nullable|integer',
            'pengelola' => 'nullable|string|max:100',
            'kategori'  => 'nullable|string|max:255',
            'standar'   => 'nullable|string|max:100',
            'per_page'  => 'nullable|integer|min:1|max:100',
        ]);

        $q = Prasarana::with(['lokasi', 'cabors', 'fasilitas', 'fotos']);
        if ($r->search)     $q->where('nama', 'like', "%{$r->search}%");
        if ($r->lokasi_id)  $q->where('lokasi_id', $r->lokasi_id);
        if ($r->pengelola)  $q->where('pengelola', $r->pengelola);
        if ($r->jenis_id)   $q->where('jenis_id', $r->jenis_id);
        if ($r->kategori)   $q->where('kategori', $r->kategori);
        if ($r->standar)    $q->where('standar', $r->standar);
        if ($r->cabor_id)   $q->whereHas('cabors', fn($x) => $x->where('cabors.id', $r->cabor_id));
        return response()->json(
            $r->has('all') ? $q->orderBy('nama')->get() : $q->latest()->paginate($r->per_page ?? 15)
        );
    }

    public function publicIndex(Request $r)
    {
        // ISO 27001: Input validation
        $r->validate([
            'jenis_id'  => 'nullable|integer|exists:jenis,id',
            'cabor_id'  => 'nullable|integer|exists:cabors,id',
            'lokasi_id' => 'nullable|integer|exists:kab_kota,id',
            'pengelola' => 'nullable|string|in:Pemerintah Kabupaten/Kota,Pemerintah Provinsi,Swasta,BUMN/BUMD,Kepolisian,Militer',
            'kategori'  => 'nullable|string',
            'standar'   => 'nullable|string|in:Belum di Standarisasi,Regional,Nasional,Internasional',
        ]);

        $q = Prasarana::with(['lokasi:id,name', 'cabors:id,nama',
                              'fotos:id,prasarana_id,foto', 'jenis:id,nama'])
            ->select('id', 'jenis_id', 'lokasi_id', 'nama', 'kategori', 'standar',
                     'pengelola', 'alamat', 'kapasitas', 'keterangan', 'latitude', 'longitude');

        if ($r->jenis_id) {
            $q->where('jenis_id', $r->jenis_id);
        }
        if ($r->cabor_id) {
            $q->whereHas('cabors', fn($x) => $x->where('cabors.id', $r->cabor_id));
        }
        if ($r->lokasi_id) {
            $q->where('lokasi_id', $r->lokasi_id);
        }
        if ($r->pengelola) {
            $q->where('pengelola', $r->pengelola);
        }
        if ($r->kategori) {
            $q->where('kategori', $r->kategori);
        }
        if ($r->standar) {
            $q->where('standar', $r->standar);
        }

        // Daftar publik disusun kolom per kolom. Narahubung dan teleponnya
        // tidak pernah ikut, sekalipun kelak ada kolom baru pada tabel.
        $data = $q->orderBy('nama')->get()->map(fn($p) => [
            'id'        => $p->id,
            'nama'      => $p->nama,
            'kategori'  => $p->kategori,
            'standar'   => $p->standar,
            'pengelola' => $p->pengelola,
            'alamat'    => $p->alamat,
            'kapasitas' => $p->kapasitas,
            'keterangan'=> $p->keterangan,
            'lokasi'    => $p->lokasi ? ['id' => $p->lokasi->id, 'name' => $p->lokasi->name] : null,
            'bidang'    => $p->jenis->nama ?? null,
            'latitude'  => $p->latitude !== null ? (float) $p->latitude : null,
            'longitude' => $p->longitude !== null ? (float) $p->longitude : null,
            'cabors'    => $p->cabors->map(fn($c) => ['id' => $c->id, 'nama' => $c->nama])->values(),
            'fotos'     => $p->fotos->map(fn($f) => ['url' => asset('storage/' . $f->foto)])->values(),
        ])->values();

        return response()->json($data);
    }

    // ── Show publik ──────────────────────────────────────────

    /**
     * Detail satu prasarana untuk halaman publik.
     *
     * Payload disusun kolom per kolom, bukan dengan mengembalikan model utuh,
     * supaya kolom identitas/kontak narahubung (`narahubung`, `telp_narahubung`)
     * tidak pernah ikut terkirim ke publik walau kelak ada kolom baru.
     */
    public function publicShow(int $id)
    {
        $p = $this->cariUntukKatalog($id);

        if (!$p) {
            return response()->json(['message' => 'Prasarana tidak ditemukan.'], 404);
        }

        return response()->json($this->payloadPublik($p));
    }

    // ── Katalog lintas cakupan (akun yang masuk) ──────────────

    /**
     * Kolom informasi umum venue. Satu daftar untuk daftar katalog, detail
     * katalog, dan detail publik — narahubung, teleponnya, dan kolom internal
     * lain tidak pernah ada di sini.
     */
    private const KOLOM_KATALOG = [
        'id', 'jenis_id', 'lokasi_id', 'nama', 'kategori', 'standar',
        'pengelola', 'alamat', 'kapasitas', 'keterangan', 'latitude', 'longitude',
    ];

    /**
     * Satu prasarana untuk katalog/publik, tanpa TenancyScope.
     *
     * Pelepasan scope terbatas pada query ini saja — bukan global — dan
     * hasilnya selalu disusun ulang lewat payloadPublik().
     */
    private function cariUntukKatalog(int $id): ?Prasarana
    {
        return Prasarana::withoutGlobalScope('tenancy')
            ->with([
                'lokasi:id,name',
                'jenis:id,nama',
                'cabors:id,nama',
                'fasilitas:id,prasarana_id,nama,jumlah,kondisi,keterangan',
                'fotos:id,prasarana_id,foto,deskripsi',
            ])
            ->find($id, self::KOLOM_KATALOG);
    }

    /**
     * Hak tulis per prasarana untuk akun yang sedang masuk: role pengelola
     * prasarana, bukan role baca-saja, dan prasarana berada dalam cakupan
     * TULIS akun (TenancyScope). Katalog lintas cakupan tidak mengubah ini.
     *
     * @param  array<int, int>  $ids
     * @return array<int, true>  id => true untuk yang boleh dikelola
     */
    private function idDapatDikelola(array $ids): array
    {
        $user = auth()->user();

        if ($ids === []
            || \App\Support\KewenanganModul::hanyaBaca($user)
            || ! \App\Support\KewenanganModul::boleh($user, \App\Support\KewenanganModul::KELOLA_PRASARANA)) {
            return [];
        }

        return Prasarana::whereIn('id', $ids)->pluck('id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /**
     * Katalog prasarana Jawa Timur untuk akun yang masuk — baca saja, lintas
     * domain/cabor/wilayah.
     *
     * Penyaring di sini adalah penelusuran katalog, bukan cakupan data, jadi
     * boleh memilih domain/cabor/wilayah mana pun dan "Reset" kembali ke
     * seluruh katalog. Hak tulis tetap diputuskan per baris lewat
     * `dapat_dikelola` dan ditegakkan pada endpoint tulis yang ter-scope.
     */
    public function katalogIndex(Request $r)
    {
        $r->validate([
            'search'    => 'nullable|string|max:100',
            'jenis_id'  => 'nullable|integer',
            'cabor_id'  => 'nullable|integer',
            'lokasi_id' => 'nullable|integer',
            'pengelola' => 'nullable|string|in:Pemerintah Kabupaten/Kota,Pemerintah Provinsi,Swasta,BUMN/BUMD,Kepolisian,Militer',
            'kategori'  => 'nullable|string|max:255',
            'standar'   => 'nullable|string|in:Belum di Standarisasi,Regional,Nasional,Internasional',
            'kelolaan'  => 'nullable|in:0,1',
            'per_page'  => 'nullable|integer|min:1|max:100',
        ]);

        $q = Prasarana::withoutGlobalScope('tenancy')
            ->with(['lokasi:id,name', 'jenis:id,nama', 'cabors:id,nama', 'fotos:id,prasarana_id,foto'])
            ->select(self::KOLOM_KATALOG);

        if ($r->filled('search')) {
            $kata = $r->search;
            $q->where(fn ($w) => $w->where('nama', 'like', "%{$kata}%")->orWhere('alamat', 'like', "%{$kata}%"));
        }
        if ($r->filled('jenis_id'))  $q->where('jenis_id', (int) $r->jenis_id);
        if ($r->filled('lokasi_id')) $q->where('lokasi_id', (int) $r->lokasi_id);
        if ($r->filled('pengelola')) $q->where('pengelola', $r->pengelola);
        if ($r->filled('kategori'))  $q->where('kategori', $r->kategori);
        if ($r->filled('standar'))   $q->where('standar', $r->standar);
        if ($r->filled('cabor_id')) {
            $q->whereHas('cabors', fn ($x) => $x->where('cabors.id', (int) $r->cabor_id));
        }

        // "Hanya yang dapat saya kelola": dipersempit ke cakupan tulis akun.
        if ($r->input('kelolaan') === '1') {
            $user = $r->user();
            if (\App\Support\KewenanganModul::hanyaBaca($user)
                || ! \App\Support\KewenanganModul::boleh($user, \App\Support\KewenanganModul::KELOLA_PRASARANA)) {
                $q->whereRaw('1 = 0');
            } else {
                $q->whereIn('prasarana.id', Prasarana::query()->select('prasarana.id'));
            }
        }

        $halaman = $q->orderBy('nama')->paginate((int) $r->input('per_page', 15));
        $kelola = $this->idDapatDikelola($halaman->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all());

        $halaman->setCollection($halaman->getCollection()->map(function (Prasarana $p) use ($kelola) {
            $foto = $p->fotos->first();

            return [
                'id'             => $p->id,
                'nama'           => $p->nama,
                'kategori'       => $p->kategori,
                'standar'        => $p->standar,
                'pengelola'      => $p->pengelola,
                'kapasitas'      => $p->kapasitas,
                'lokasi'         => $p->lokasi ? ['id' => $p->lokasi->id, 'name' => $p->lokasi->name] : null,
                'bidang'         => $p->jenis->nama ?? null,
                'cabors'         => $p->cabors->map(fn ($c) => ['id' => $c->id, 'nama' => $c->nama])->values(),
                'foto'           => $foto ? asset('storage/' . $foto->foto) : null,
                'dapat_dikelola' => isset($kelola[(int) $p->id]),
            ];
        }));

        return response()->json($halaman);
    }

    /** Detail katalog: informasi umum yang sama dengan detail publik. */
    public function katalogShow(int $id)
    {
        $p = $this->cariUntukKatalog($id);

        if (! $p) {
            return response()->json(['message' => 'Prasarana tidak ditemukan.'], 404);
        }

        return response()->json($this->payloadPublik($p) + [
            'dapat_dikelola' => isset($this->idDapatDikelola([(int) $p->id])[(int) $p->id]),
        ]);
    }

    /** @return array<string, mixed> */
    private function payloadPublik(Prasarana $p): array
    {
        $lat = $p->latitude !== null ? (float) $p->latitude : null;
        $lng = $p->longitude !== null ? (float) $p->longitude : null;

        // Koordinat hanya diteruskan bila masuk akal untuk wilayah Indonesia,
        // supaya tombol peta tidak mengarah ke titik yang keliru.
        $koordinatSah = $lat !== null && $lng !== null
            && $lat >= -12 && $lat <= 7 && $lng >= 94 && $lng <= 142;

        return [
            'id'        => $p->id,
            'nama'      => $p->nama,
            'kategori'  => $p->kategori,
            'standar'   => $p->standar,
            'pengelola' => $p->pengelola,
            'alamat'    => $p->alamat,
            'kapasitas' => $p->kapasitas,
            'keterangan' => $p->keterangan,
            'lokasi'    => $p->lokasi->name ?? null,
            'bidang'    => $p->jenis->nama ?? null,
            'latitude'  => $koordinatSah ? $lat : null,
            'longitude' => $koordinatSah ? $lng : null,
            'cabors'    => $p->cabors->map(fn ($c) => ['id' => $c->id, 'nama' => $c->nama])->values(),
            'fasilitas' => $p->fasilitas->map(fn ($f) => [
                'nama'       => $f->nama,
                'jumlah'     => $f->jumlah,
                'kondisi'    => $f->kondisi,
                'keterangan' => $f->keterangan,
            ])->values(),
            'fotos'     => $p->fotos->map(fn ($f) => [
                'url'       => asset('storage/' . $f->foto),
                'deskripsi' => $f->deskripsi,
            ])->values(),
        ];
    }
    // ── Show ─────────────────────────────────────────────────

    public function show(Prasarana $prasarana)
    {
        return response()->json(
            $prasarana->load(['lokasi', 'cabors', 'fasilitas', 'fotos', 'jenis'])
        );
    }

    // ── Store ────────────────────────────────────────────────

    public function store(Request $request)
    {
        $data = $this->validatePrasarana($request);

        // Nilai di luar cakupan ditolak, bukan ditimpa diam-diam.
        $data = $this->terapkanCakupan($data, ['lokasi_id' => 'wilayah', 'jenis_id' => 'jenis']);
        foreach ((array) $request->input('cabor_ids', []) as $caborId) {
            $this->pastikanCaborDalamCakupan($caborId);
        }

        DB::beginTransaction();
        try {
            $prasarana = Prasarana::create($data);

            // Multi-cabor
            if (!empty($request->cabor_ids)) {
                $prasarana->cabors()->sync($request->cabor_ids);
            }

            // Fasilitas (multi-row: nama, jumlah, kondisi, keterangan)
            if ($request->fasilitas && is_array($request->fasilitas)) {
                $this->syncFasilitas($prasarana, $request->fasilitas);
            }

            LogSistem::catat('CREATE', 'Prasarana', "Menambah: {$prasarana->nama}");
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['message' => 'Gagal: ' . $e->getMessage()], 500);
        }

        return response()->json($prasarana->load(['lokasi', 'cabors', 'fasilitas']), 201);
    }

    // ── Update ───────────────────────────────────────────────

    public function update(Request $request, Prasarana $prasarana)
    {
        $data = $this->validatePrasarana($request);

        // Nilai di luar cakupan ditolak, bukan ditimpa diam-diam.
        $data = $this->terapkanCakupan($data, ['lokasi_id' => 'wilayah', 'jenis_id' => 'jenis']);
        foreach ((array) $request->input('cabor_ids', []) as $caborId) {
            $this->pastikanCaborDalamCakupan($caborId);
        }

        DB::beginTransaction();
        try {
            $oldData = $prasarana->toArray();
            $prasarana->update($data);

            if ($request->has('cabor_ids')) {
                $prasarana->cabors()->sync($request->cabor_ids ?? []);
            }

            if ($request->fasilitas && is_array($request->fasilitas)) {
                $this->syncFasilitas($prasarana, $request->fasilitas);
            }

            LogSistem::catat('UPDATE', 'Prasarana', "Mengubah: {$prasarana->nama}", $oldData, $prasarana->toArray());
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['message' => 'Gagal: ' . $e->getMessage()], 500);
        }

        return response()->json($prasarana->load(['lokasi', 'cabors', 'fasilitas']));
    }

    // ── Destroy ──────────────────────────────────────────────

    public function destroy(Prasarana $prasarana)
    {
        $oldData = $prasarana->toArray();
        LogSistem::catat('DELETE', 'Prasarana', "Menghapus: {$prasarana->nama}", $oldData);
        $prasarana->delete();
        return response()->json(['message' => 'Prasarana berhasil dihapus']);
    }

    // ── Fasilitas Sub-routes ─────────────────────────────────

    public function storeFasilitas(Request $request, Prasarana $prasarana)
    {
        $request->validate([
            'nama'       => 'required|string|max:255',
            'jumlah'     => 'nullable|integer|min:1',
            'kondisi'    => 'nullable|in:Baik,Rusak Ringan,Rusak Berat',
            'keterangan' => 'nullable|string',
        ]);

        $fasilitas = $prasarana->fasilitas()->create($request->only('nama', 'jumlah', 'kondisi', 'keterangan'));
        return response()->json($fasilitas, 201);
    }

    public function updateFasilitas(Request $request, Prasarana $prasarana, FasilitasPrasarana $fasilitas)
    {
        $this->pastikanFasilitasMilikPrasarana($prasarana, $fasilitas);

        $request->validate([
            'nama'       => 'required|string|max:255',
            'jumlah'     => 'nullable|integer|min:1',
            'kondisi'    => 'nullable|in:Baik,Rusak Ringan,Rusak Berat',
            'keterangan' => 'nullable|string',
        ]);
        $fasilitas->update($request->only('nama', 'jumlah', 'kondisi', 'keterangan'));
        return response()->json($fasilitas);
    }

    public function destroyFasilitas(Prasarana $prasarana, FasilitasPrasarana $fasilitas)
    {
        $this->pastikanFasilitasMilikPrasarana($prasarana, $fasilitas);

        $fasilitas->delete();
        return response()->json(['message' => 'Fasilitas dihapus']);
    }

    // ── Foto Multi-upload ────────────────────────────────────

    public function uploadFoto(Request $request, Prasarana $prasarana)
    {
        $request->validate([
            'fotos'    => 'required|array',
            'fotos.*'  => 'image|mimes:jpeg,png,jpg,gif,webp|max:2048', // Maks 2MB
        ]);

        $saved = [];
        $manager = new ImageManager(new Driver());

        foreach ($request->file('fotos') as $foto) {
            $filename = Str::uuid() . '.webp';
            $image = $manager->read($foto->getRealPath());
            $encoded = $image->toWebp(80);
            
            $path = "prasarana/{$prasarana->id}/fotos/" . $filename;
            Storage::disk('public')->put($path, $encoded->toString());

            $saved[] = $prasarana->fotos()->create([
                'foto'      => $path,
                'deskripsi' => $request->deskripsi ?? null,
            ]);
        }

        return response()->json(['message' => count($saved) . ' foto berhasil diupload', 'data' => $saved], 201);
    }

    public function destroyFoto(FotoPrasarana $foto)
    {
        // Foto dialamatkan langsung tanpa induk pada route, jadi kewenangannya
        // diverifikasi lewat Prasarana yang ter-scope.
        if (! Prasarana::whereKey($foto->prasarana_id)->exists()) {
            abort(404);
        }

        Storage::disk('public')->delete($foto->foto);
        $foto->delete();
        return response()->json(['message' => 'Foto dihapus']);
    }

    /**
     * Fasilitas harus benar-benar milik Prasarana pada route.
     * Prasarana sendiri sudah ter-scope oleh TenancyScope, sehingga
     * pemeriksaan ini menutup penggabungan id lintas wilayah.
     */
    private function pastikanFasilitasMilikPrasarana(Prasarana $prasarana, FasilitasPrasarana $fasilitas): void
    {
        if ($fasilitas->prasarana_id !== $prasarana->id) {
            abort(404);
        }
    }

    // ── Private Helpers ──────────────────────────────────────

    private function validatePrasarana(Request $r): array
    {
        return $r->validate([
            'nama'            => 'required|string|max:255',
            'jenis_id'        => 'nullable|exists:jenis,id',
            'lokasi_id'       => 'nullable|exists:kab_kota,id',
            'alamat'          => 'nullable|string',
            'latitude'        => 'nullable|numeric',
            'longitude'       => 'nullable|numeric',
            'pengelola'       => 'nullable|string|in:Pemerintah Kabupaten/Kota,Pemerintah Provinsi,Swasta,BUMN/BUMD,Kepolisian,Militer',
            'kategori'        => 'nullable|string',
            'standar'         => 'nullable|string|in:Belum di Standarisasi,Regional,Nasional,Internasional',
            'kapasitas'       => 'nullable|integer',
            'narahubung'      => 'nullable|string|max:255',
            'telp_narahubung' => 'nullable|string|max:20',
            'keterangan'      => 'nullable|string',
        ]);
    }

    /**
     * Sync fasilitas: hapus yang tidak ada di request, update yang ada, buat baru.
     */
    private function syncFasilitas(Prasarana $prasarana, array $fasilitasList): void
    {
        $incomingIds = collect($fasilitasList)->pluck('id')->filter()->toArray();

        // Hapus fasilitas lama yang tidak ada di daftar baru
        $prasarana->fasilitas()->whereNotIn('id', $incomingIds)->delete();

        foreach ($fasilitasList as $item) {
            $payload = [
                'nama'       => $item['nama'],
                'jumlah'     => $item['jumlah'] ?? 1,
                'kondisi'    => $item['kondisi'] ?? 'Baik',
                'keterangan' => $item['keterangan'] ?? null,
            ];

            if (!empty($item['id'])) {
                FasilitasPrasarana::where('id', $item['id'])
                    ->where('prasarana_id', $prasarana->id)
                    ->update($payload);
            } else {
                $prasarana->fasilitas()->create($payload);
            }
        }
    }
}
