<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LogSistem;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Peran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Traits\MenjagaCakupan;

class OrangController extends Controller
{
    use MenjagaCakupan;

    public function index(Request $request)
    {
        // Penyaring hanya mempersempit cakupan akun (TenancyScope). Nilai yang
        // tidak valid ditolak, tidak pernah ditafsirkan sebagai "semua".
        $request->validate([
            'search'      => 'nullable|string|max:100',
            'jenis_id'    => 'nullable|integer',
            'peran_id'    => 'nullable|integer',
            'cabor_id'    => 'nullable|integer',
            'domisili_id' => 'nullable|integer',
            'gender'      => 'nullable|in:L,P',
            'per_page'    => 'nullable|integer|min:1|max:100',
        ]);

        $query = Orang::with([
            'domisili',
            'statusList' => fn ($q) => $this->batasiStatusOrang($q),
            'statusList.jenis', 'statusList.peran', 'statusList.cabor',
        ]);

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('nama', 'like', "%{$request->search}%")
                  ->orWhere('nik', 'like', "%{$request->search}%")
                  ->orWhere('sportif_id', 'like', "%{$request->search}%");
            });
        }
        if ($request->domisili_id) {
            $query->where('domisili_id', $request->domisili_id);
        }
        if ($request->gender) {
            $query->where('gender', $request->gender);
        }
        // Domain, peran, dan cabor pada penyaring harus cocok pada BARIS STATUS
        // YANG SAMA — aturan yang sama dengan TenancyScope. Tiga whereHas
        // terpisah dulu meloloskan orang yang domainnya cocok di satu status
        // dan cabornya cocok di status lain.
        if ($request->jenis_id || $request->peran_id || $request->cabor_id) {
            $query->whereHas('statusList', function ($q) use ($request) {
                if ($request->jenis_id) $q->where('jenis_id', $request->jenis_id);
                if ($request->peran_id) $q->where('peran_id', $request->peran_id);
                if ($request->cabor_id) $q->where('cabor_id', $request->cabor_id);
            });
        }

        // Penyaringan wilayah/domain/cabor dikerjakan TenancyScope agar
        // daftar, total, paginasi, dan ekspor memakai aturan yang sama.
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return response()->json($query->latest()->paginate($perPage));
    }

    public function store(Request $request)
    {
        // Formulir mengirim multipart (karena foto), sehingga daftar status
        // awal datang sebagai teks JSON.
        if (is_string($request->input('status_items'))) {
            $terurai = json_decode($request->input('status_items'), true);
            $request->merge(['status_items' => is_array($terurai) ? $terurai : null]);
        }

        $request->validate([
            'status_items'                      => 'nullable|array',
            'status_items.*.jenis_id'           => 'required|exists:jenis,id',
            'status_items.*.peran_id'           => 'required|exists:peran,id',
            'status_items.*.cabor_id'           => 'nullable|exists:cabors,id',
            'status_items.*.organisasi_id'      => 'nullable|exists:organisasi,id',
            'status_items.*.skala_id'           => 'nullable|exists:skala,id',
            'status_items.*.id_sitenor'         => 'nullable|string|max:100',
            'status_items.*.sertifikat_profesi' => 'nullable|string|max:255',
        ]);

        $statusAwal = array_values($request->input('status_items') ?? []);
        $scope = $this->cakupanAkun();

        // Akun berdomain/bercabor hanya melihat orang lewat status dalam
        // cakupannya. Orang tanpa status akan langsung hilang dari pandangan
        // pembuatnya — dan dulu justru terlihat oleh akun lain di wilayah yang
        // sama — jadi status awal diwajibkan dan disimpan dalam satu transaksi.
        if (($scope->jenisId() !== null || $scope->caborId() !== null) && $statusAwal === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'status_items' => ['Isi minimal satu status (domain dan peran' . ($scope->caborId() !== null ? ', beserta cabor akun Anda' : '') . ') pada tab Status Orang sebelum menyimpan.'],
            ]);
        }

        foreach ($statusAwal as $i => $item) {
            $this->pastikanItemStatusSah($item, 'Status baris ' . ($i + 1));
        }

        $data = $request->validate([
            'nik'         => 'nullable|string|max:16',
            'nama'        => 'required|string|max:255',
            'tgl_lahir'   => 'nullable|date',
            'telp'        => 'nullable|string|max:20',
            'alamat'      => 'nullable|string',
            'gender'      => 'nullable|in:L,P',
            'disabilitas'        => 'nullable|boolean',
            'jenis_disabilitas'  => 'nullable|in:fisik,intelektual,mental,sensorik_netra,sensorik_rungu,ganda',
            'tinggi'      => 'nullable|numeric',
            'berat'       => 'nullable|numeric',
            'gol_darah'   => 'nullable|in:A,B,AB,O',
            'domisili_id' => 'nullable|exists:kab_kota,id',
            'foto'        => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        // Handle File Upload & WebP Conversion
        if ($request->hasFile('foto')) {
            $file = $request->file('foto');
            $filename = Str::uuid() . '.webp';
            $path = storage_path('app/public/fotos/orang');
            if (!file_exists($path)) {
                mkdir($path, 0755, true);
            }
            
            $manager = new ImageManager(new Driver());
            $image = $manager->read($file);
            $image->toWebp(80)->save($path . '/' . $filename);
            
            $data['foto'] = 'fotos/orang/' . $filename;
        }

        // Wilayah di luar cakupan akun ditolak, bukan ditimpa diam-diam,
        // supaya manipulasi payload benar-benar gagal.
        $data = $this->terapkanCakupan($data, ['domisili_id' => 'wilayah']);

        try {
            $orang = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $statusAwal) {
                $orang = Orang::create($data);

                foreach ($statusAwal as $item) {
                    $orang->statusList()->create([
                        'jenis_id'           => $item['jenis_id'],
                        'peran_id'           => $item['peran_id'],
                        'cabor_id'           => $item['cabor_id'] ?? null,
                        'organisasi_id'      => $item['organisasi_id'] ?? null,
                        'skala_id'           => $item['skala_id'] ?? null,
                        'id_sitenor'         => $item['id_sitenor'] ?? null,
                        'sertifikat_profesi' => $item['sertifikat_profesi'] ?? null,
                        'is_active'          => true,
                    ]);
                }

                LogSistem::catat('CREATE', 'Orang', "Menambah data orang: {$orang->nama}", null, $orang->toArray());

                return $orang;
            });
        } catch (\Throwable $e) {
            // Foto yang sudah telanjur ditulis tidak boleh tertinggal tanpa
            // pemilik bila penyimpanan dibatalkan.
            if (! empty($data['foto'])) {
                Storage::disk('public')->delete($data['foto']);
            }
            throw $e;
        }

        return response()->json($orang->load(['domisili', 'statusList']), 201);
    }

    public function show(Orang $orang)
    {
        // Berwenang atas orangnya tidak berarti berwenang atas seluruh
        // relasinya: status dan riwayat di luar cakupan akun tidak dikirim.
        return response()->json($orang->load([
            'domisili',
            'statusList' => fn ($q) => $this->batasiStatusOrang($q),
            'statusList.jenis', 'statusList.peran', 'statusList.cabor', 'statusList.skala',
            'riwayatEvent' => fn ($q) => $this->batasiRiwayatOrang($q),
            'riwayatEvent.event', 'riwayatEvent.cabor',
        ]));
    }

    public function update(Request $request, Orang $orang)
    {
        $old = $orang->toArray();
        $data = $request->validate([
            'nik'         => 'nullable|string|max:16',
            'nama'        => 'required|string|max:255',
            'tgl_lahir'   => 'nullable|date',
            'telp'        => 'nullable|string|max:20',
            'alamat'      => 'nullable|string',
            'gender'      => 'nullable|in:L,P',
            'disabilitas'        => 'nullable|boolean',
            'jenis_disabilitas'  => 'nullable|in:fisik,intelektual,mental,sensorik_netra,sensorik_rungu,ganda',
            'tinggi'      => 'nullable|numeric',
            'berat'       => 'nullable|numeric',
            'gol_darah'   => 'nullable|in:A,B,AB,O',
            'domisili_id' => 'nullable|exists:kab_kota,id',
            'foto'        => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        // Handle File Upload & WebP Conversion
        if ($request->hasFile('foto')) {
            $file = $request->file('foto');
            $filename = Str::uuid() . '.webp';
            $path = storage_path('app/public/fotos/orang');
            if (!file_exists($path)) {
                mkdir($path, 0755, true);
            }
            
            $manager = new ImageManager(new Driver());
            $image = $manager->read($file);
            $image->toWebp(80)->save($path . '/' . $filename);
            
            $data['foto'] = 'fotos/orang/' . $filename;

            // Hapus foto lama jika ada
            if ($orang->foto && Storage::disk('public')->exists($orang->foto)) {
                Storage::disk('public')->delete($orang->foto);
            }
        }

        $data = $this->terapkanCakupan($data, ['domisili_id' => 'wilayah']);

        $orang->update($data);
        LogSistem::catat('UPDATE', 'Orang', "Mengubah data orang: {$orang->nama}", $old, $orang->toArray());

        return response()->json($orang->load('domisili'));
    }

    public function destroy(Orang $orang)
    {
        LogSistem::catat('DELETE', 'Orang', "Menghapus data orang: {$orang->nama}", $orang->toArray());
        $orang->delete();
        return response()->json(['message' => 'Data berhasil dihapus']);
    }

    // ══════════════════════════════════════════════════════════
    //  PUBLIC API — ISO 27001: Data Minimization
    // ══════════════════════════════════════════════════════════

    /**
     * Public listing — mask NIK, exclude alamat & telp.
     */
    public function publicIndex(Request $request)
    {
        // ISO 27001: Input validation
        $request->validate([
            'search'      => 'nullable|string|max:100',
            'gender'      => 'nullable|in:L,P',
            'jenis_id'    => 'nullable|integer|exists:jenis,id',
            'peran_id'    => 'nullable|integer|exists:peran,id',
            'cabor_id'    => 'nullable|integer|exists:cabors,id',
            'domisili_id' => 'nullable|integer|exists:kab_kota,id',
            'per_page'    => 'nullable|integer|min:1|max:100',
        ]);

        $query = Orang::with(['domisili:id,name', 'statusList.peran:id,nama',
                              'statusList.cabor:id,nama', 'statusList.jenis:id,nama'])
            ->withCount('riwayatEvent')
            ->where('is_active', true);

        if ($request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('sportif_id', 'like', "%{$search}%");
                // ISO 27001: Tidak boleh search by NIK lengkap di public
            });
        }
        if ($request->gender) {
            $query->where('gender', $request->gender);
        }
        if ($request->jenis_id) {
            $query->whereHas('statusList', fn($q) => $q->where('jenis_id', $request->jenis_id));
        }
        if ($request->peran_id) {
            $query->whereHas('statusList', fn($q) => $q->where('peran_id', $request->peran_id));
        }
        if ($request->cabor_id) {
            $query->whereHas('statusList', fn($q) => $q->where('cabor_id', $request->cabor_id));
        }
        if ($request->domisili_id) {
            $query->where('domisili_id', $request->domisili_id);
        }

        $cacheKey = 'public_orang_index_' . md5(json_encode($request->all()));

        $data = Cache::remember($cacheKey, 600, function() use ($query, $request) {
            $paginator = $query->orderBy('nama')->paginate($request->per_page ?? 20);
            
            // Data minimization: baris daftar publik disusun kolom per kolom.
            // NIK tidak dikirim sama sekali, termasuk dalam bentuk tersamar,
            // karena daftar tidak membutuhkannya.
            $paginator->getCollection()->transform(fn($o) => [
                'id'         => $o->id,
                'sportif_id' => $o->sportif_id,
                'nama'       => $o->nama,
                'gender'     => $o->gender,
                'umur'       => $o->umur,
                'disabilitas'=> (bool) $o->disabilitas,
                'domisili'   => $o->domisili->name ?? null,
                'riwayat_count' => $o->riwayat_event_count ?? 0,
                'peran'      => $o->statusList->map(fn($st) => [
                    'bidang' => $st->jenis->nama ?? null,
                    'peran'  => $st->peran->nama ?? null,
                    'cabor'  => $st->cabor->nama ?? null,
                ])->values(),
            ]);
            
            return $paginator;
        });

        return response()->json($data);
    }

    /**
     * Public summary — count per peran (Atlet, Pelatih, Wasit/Juri, Total).
     */
    public function publicSummary()
    {
        $data = Cache::remember('public_orang_summary', 3600, function() {
            $total = Orang::where('is_active', true)->count();

            // Hitung orang unik per peran
            $peranCounts = OrangStatus::join('peran', 'orang_status.peran_id', '=', 'peran.id')
                ->join('orang', 'orang_status.orang_id', '=', 'orang.id')
                ->where('orang.is_active', true)
                ->where('orang_status.is_active', true)
                ->selectRaw("peran.nama, COUNT(DISTINCT orang_status.orang_id) as jumlah")
                ->groupBy('peran.nama')
                ->pluck('jumlah', 'nama');

            return [
                'total'     => $total,
                'atlet'     => $peranCounts->get('Atlet', 0),
                'pelatih'   => $peranCounts->get('Pelatih', 0),
                'wasit'     => $peranCounts->get('Wasit/Juri', 0),
            ];
        });

        return response()->json($data);
    }

    /**
     * Public detail orang — ISO 27001: mask NIK, hide alamat/telp.
     */
    public function publicShow(int $id)
    {
        $data = Cache::remember("public_orang_detail_{$id}", 600, function() use ($id) {
            $o = Orang::with([
                'domisili:id,name',
                'statusList' => fn($q) => $q->where('is_active', true)
                    ->select('id', 'orang_id', 'jenis_id', 'peran_id', 'cabor_id'),
                'statusList.jenis:id,nama',
                'statusList.peran:id,nama',
                'statusList.cabor:id,nama',
                'riwayatEvent:id,orang_id,event_id,cabor_id,kategori,prestasi,medali',
                'riwayatEvent.event:id,nama,tahun',
                'riwayatEvent.cabor:id,nama',
            ])->where('is_active', true)
              ->find($id, ['id', 'sportif_id', 'nama', 'gender', 'tgl_lahir',
                           'disabilitas', 'jenis_disabilitas', 'domisili_id']);

            if (!$o) return null;

            // Payload disusun kolom per kolom, bukan model utuh. NIK (ber-cast
            // encrypted), telepon, alamat, foto, tinggi, berat, dan golongan
            // darah tidak pernah ikut — termasuk dalam bentuk tersamar.
            // `tgl_lahir` dibaca hanya untuk menurunkan umur, lalu dibuang.
            return [
                'id'         => $o->id,
                'sportif_id' => $o->sportif_id,
                'nama'       => $o->nama,
                'gender'     => $o->gender,
                'umur'       => $o->umur,
                'disabilitas'       => (bool) $o->disabilitas,
                'jenis_disabilitas' => $o->disabilitas ? $o->jenis_disabilitas : null,
                'domisili'   => $o->domisili->name ?? null,
                'peran'      => $o->statusList->map(fn($s) => [
                    'bidang' => $s->jenis->nama ?? null,
                    'peran'  => $s->peran->nama ?? null,
                    'cabor'  => $s->cabor->nama ?? null,
                ])->values(),
                'riwayat'    => $o->riwayatEvent->map(fn($r) => [
                    'event'    => $r->event->nama ?? null,
                    'tahun'    => $r->event->tahun ?? null,
                    'cabor'    => $r->cabor->nama ?? null,
                    'kategori' => $r->kategori,
                    'prestasi' => $r->prestasi,
                    'medali'   => $r->medali,
                ])->values(),
            ];
        });

        if (!$data) {
            return response()->json(['message' => 'Data tidak ditemukan.'], 404);
        }

        return response()->json($data);
    }

    /**
     * ISO 27001: Mask NIK — tampilkan hanya 4 digit awal + 4 digit akhir.
     * Contoh: 3201XXXXXXXX1234
     */
    private function maskNik(?string $nik): ?string
    {
        if (!$nik || strlen($nik) < 8) return $nik;
        $len = strlen($nik);
        return substr($nik, 0, 4) . str_repeat('*', $len - 8) . substr($nik, -4);
    }
}
