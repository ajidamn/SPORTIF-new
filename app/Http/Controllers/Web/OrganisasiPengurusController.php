<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\{LogSistem, Orang, Organisasi, PengurusOrganisasi};
use App\Traits\MenjagaCakupan;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Riwayat kepengurusan sebuah organisasi.
 *
 * Dua hal yang diperbaiki di sini:
 *
 *  1. Pengurus tidak lagi wajib berupa record Data Orang. Namanya boleh
 *     diketik langsung; menautkannya ke Data Orang bersifat pilihan. Nama yang
 *     diketik TIDAK pernah membuat record Orang baru.
 *  2. Seluruh jalur — daftar, simpan, hapus — kini menembus Organisasi yang
 *     ter-scope lebih dulu. Sebelumnya `data()` dan `destroy()` menerima id
 *     organisasi apa pun dari URL, sehingga kepengurusan organisasi di luar
 *     cakupan dapat dibaca dan dihapus.
 */
class OrganisasiPengurusController extends Controller
{
    use MenjagaCakupan;

    /** Jabatan inti yang disimpan tabel ini. */
    private const JABATAN = ['ketua', 'sekretaris', 'bendahara'];

    public function index($id)
    {
        $organisasi = $this->organisasiTerjangkau($id, ['jenis', 'kabKota']);

        // Menulis kepengurusan mengikuti hak kelola organisasi induknya,
        // termasuk penugasan bagi role organisasi.
        $isReadOnly = ! \App\Support\KewenanganModul::bolehKelolaOrganisasi(auth()->user(), $organisasi);

        return view('admin.organisasi-pengurus', [
            'title' => 'Pengurus - ' . $organisasi->nama,
            'pageSlug' => 'organisasi.pengurus',
            'organisasi' => $organisasi,
            'isReadOnly' => $isReadOnly
        ]);
    }

    public function data($id)
    {
        $organisasi = $this->organisasiTerjangkau($id);

        $data = PengurusOrganisasi::with(['ketua:id,nama,sportif_id', 'sekretaris:id,nama,sportif_id', 'bendahara:id,nama,sportif_id'])
            ->where('organisasi_id', $organisasi->id)
            ->latest()
            ->get()
            ->map(fn (PengurusOrganisasi $p) => [
                'id'               => $p->id,
                'sk_kepengurusan'  => $p->sk_kepengurusan,
                'tgl_awal'         => $p->tgl_awal?->format('Y-m-d'),
                'tgl_akhir'        => $p->tgl_akhir?->format('Y-m-d'),
                'jumlah_anggota'   => $p->jumlah_anggota,
                'ketua'            => $this->penyajianJabatan($p, 'ketua'),
                'sekretaris'       => $this->penyajianJabatan($p, 'sekretaris'),
                'bendahara'        => $this->penyajianJabatan($p, 'bendahara'),
            ]);

        return response()->json($data);
    }

    public function store(Request $request, $id)
    {
        $organisasi = $this->organisasiTerjangkau($id);
        $this->pastikanBolehKelola($organisasi);

        $data = $request->validate([
            'ketua_id'          => 'nullable|integer',
            'sekretaris_id'     => 'nullable|integer',
            'bendahara_id'      => 'nullable|integer',
            'ketua_nama'        => 'nullable|string|max:255',
            'sekretaris_nama'   => 'nullable|string|max:255',
            'bendahara_nama'    => 'nullable|string|max:255',
            'jumlah_anggota'    => 'nullable|integer|min:0',
            'sk_kepengurusan'   => 'required|string|max:255',
            'tgl_awal'          => 'required|date',
            'tgl_akhir'         => 'nullable|date|after_or_equal:tgl_awal',
        ], [
            'sk_kepengurusan.required' => 'Nomor SK kepengurusan wajib diisi.',
            'tgl_awal.required'        => 'Tanggal mulai periode wajib diisi.',
            'tgl_akhir.after_or_equal' => 'Tanggal berakhir tidak boleh mendahului tanggal mulai.',
        ]);

        $tersimpan = ['organisasi_id' => $organisasi->id];

        foreach (self::JABATAN as $jabatan) {
            [$orangId, $nama] = $this->resolveJabatan($data, $jabatan);
            $tersimpan[$jabatan . '_id']   = $orangId;
            $tersimpan[$jabatan . '_nama'] = $nama;
        }

        foreach (['jumlah_anggota', 'sk_kepengurusan', 'tgl_awal', 'tgl_akhir'] as $kolom) {
            $tersimpan[$kolom] = $data[$kolom] ?? null;
        }

        if ($request->filled('id')) {
            // Baris yang diubah harus memang milik organisasi yang terjangkau.
            $pengurus = PengurusOrganisasi::where('organisasi_id', $organisasi->id)
                ->findOrFail($request->input('id'));
            $pengurus->update($tersimpan);
            LogSistem::catat('UPDATE', 'PengurusOrganisasi', "Mengubah riwayat kepengurusan {$organisasi->nama}");
        } else {
            PengurusOrganisasi::create($tersimpan);
            LogSistem::catat('CREATE', 'PengurusOrganisasi', "Menambah riwayat kepengurusan {$organisasi->nama}");
        }

        return response()->json(['message' => 'Berhasil disimpan']);
    }

    public function destroy($id, $pengurus_id)
    {
        $organisasi = $this->organisasiTerjangkau($id);
        $this->pastikanBolehKelola($organisasi);

        $pengurus = PengurusOrganisasi::where('organisasi_id', $organisasi->id)->findOrFail($pengurus_id);
        $pengurus->delete();

        LogSistem::catat('DELETE', 'PengurusOrganisasi', "Menghapus riwayat kepengurusan {$organisasi->nama}");

        return response()->json(['message' => 'Berhasil dihapus']);
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function pastikanBolehKelola(Organisasi $organisasi): void
    {
        if (! \App\Support\KewenanganModul::bolehKelolaOrganisasi(auth()->user(), $organisasi)) {
            abort(403, 'Akses ditolak: kepengurusan hanya dapat diubah oleh pengelola organisasi ini. Hubungi SuperAdmin untuk penugasan organisasi.');
        }
    }

    /**
     * Organisasi yang benar-benar terjangkau akun.
     *
     * TenancyScope aktif pada model Organisasi, sehingga id di luar cakupan
     * berakhir 404 — bukan 200 dengan data organisasi orang lain.
     */
    private function organisasiTerjangkau($id, array $relasi = []): Organisasi
    {
        $q = Organisasi::query();

        if ($relasi !== []) {
            $q->with($relasi);
        }

        return $q->findOrFail($id);
    }

    /**
     * Menentukan pasangan (orang_id, nama) untuk satu jabatan.
     *
     * Menautkan ke Data Orang bersifat pilihan. Bila ditautkan, orangnya harus
     * berada dalam cakupan akun — id di luar cakupan ditolak walau dikirim
     * langsung ke endpoint. Bila hanya nama yang diisi, namanya disimpan apa
     * adanya dan TIDAK ada record Orang yang dibuat.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?int, 1: ?string}
     */
    private function resolveJabatan(array $data, string $jabatan): array
    {
        $orangId = $data[$jabatan . '_id'] ?? null;
        $nama    = trim((string) ($data[$jabatan . '_nama'] ?? ''));

        if ($orangId !== null && $orangId !== '') {
            // Orang::query() sudah ter-scope; id di luar cakupan tidak ada.
            $orang = Orang::whereKey($orangId)->first();

            if (! $orang) {
                throw ValidationException::withMessages([
                    $jabatan . '_id' => ['Orang yang dipilih untuk ' . $jabatan . ' tidak ditemukan dalam cakupan akses Anda.'],
                ]);
            }

            return [(int) $orang->id, null];
        }

        return [null, $nama === '' ? null : $nama];
    }

    /**
     * Penyajian satu jabatan untuk tabel.
     *
     * Nama diambil dari Data Orang bila tertaut, selain itu dari nama yang
     * diketik. NIK tidak pernah dikirim ke halaman ini — untuk membedakan
     * orang yang bernama sama, `sportif_id` sudah cukup.
     *
     * @return array{nama: string, orang_id: ?int, sportif_id: ?string, tertaut: bool}|null
     */
    private function penyajianJabatan(PengurusOrganisasi $p, string $jabatan): ?array
    {
        $orang = $p->{$jabatan};

        if ($orang) {
            return [
                'nama'       => $orang->nama,
                'orang_id'   => $orang->id,
                'sportif_id' => $orang->sportif_id,
                'tertaut'    => true,
            ];
        }

        $nama = $p->{$jabatan . '_nama'};

        if (! $nama) {
            return null;
        }

        return [
            'nama'       => $nama,
            'orang_id'   => null,
            'sportif_id' => null,
            'tertaut'    => false,
        ];
    }
}
