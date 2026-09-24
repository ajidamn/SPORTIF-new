<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LogSistem;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\PenugasanOrganisasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pengelolaan akun (User & Role). Seluruh route-nya dibatasi SuperAdmin.
 *
 * Catatan akar masalah yang diperbaiki di sini: formulir mengirim string kosong
 * untuk dimensi cakupan yang tidak diisi. Aturan `nullable|exists` melewatkan
 * string kosong tanpa mengubahnya menjadi NULL, lalu `?? null` tidak menangkap
 * string kosong, sehingga `''` ikut tersimpan ke kolom integer. MySQL/MariaDB
 * dalam mode strict menolaknya (SQLSTATE 22007 — Incorrect integer value), dan
 * penangan galat API mengubahnya menjadi "Terjadi kesalahan server" tanpa
 * menunjuk field mana pun. Normalisasi dikerjakan sekali di
 * {@see normalkanMasukan()} sebelum validasi.
 */
class UserController extends Controller
{
    /** Dimensi cakupan yang dikelola formulir ini. */
    private const FIELD_CAKUPAN = ['kab_kota_id', 'cabor_id', 'jenis_id'];

    public function index(Request $r)
    {
        $q = User::with(['roles', 'kabKota', 'cabor', 'jenis', 'organisasiDitugaskan:id,nama']);

        if ($r->filled('search')) {
            $cari = trim((string) $r->search);
            $q->where(function ($query) use ($cari) {
                $query->where('name', 'like', "%{$cari}%")
                      ->orWhere('email', 'like', "%{$cari}%")
                      ->orWhere('username', 'like', "%{$cari}%");
            });
        }

        if ($r->filled('role')) {
            $q->whereHas('roles', fn ($query) => $query->where('name', $r->role));
        }

        if ($r->filled('kab_kota_id')) $q->where('kab_kota_id', $r->kab_kota_id);
        if ($r->filled('cabor_id'))    $q->where('cabor_id', $r->cabor_id);
        if ($r->filled('jenis_id'))    $q->where('jenis_id', $r->jenis_id);
        if ($r->filled('status'))      $q->where('is_active', (bool) (int) $r->status);

        // Penyaring khusus untuk menemukan akun lama yang cakupan wajibnya
        // belum terisi. Akun itu tidak diubah otomatis — hanya ditandai supaya
        // SuperAdmin dapat melengkapinya satu per satu.
        if ($r->input('cakupan') === 'belum_lengkap') {
            $q->cakupanBelumLengkap();
        }

        $perPage = min(max((int) $r->input('per_page', 15), 1), 100);

        $halaman = $q->latest()->paginate($perPage);

        $halaman->getCollection()->each(function (User $user) {
            $ringkasan = $user->ringkasanCakupan();
            $user->setAttribute('cakupan_lengkap', $ringkasan['lengkap']);
            $user->setAttribute('cakupan_kekurangan', array_column($ringkasan['kekurangan'], 'pesan'));
        });

        return response()->json($halaman);
    }

    public function store(Request $r)
    {
        $this->normalkanMasukan($r);

        $d = $r->validate([
            'name'        => 'required|string|max:255',
            'username'    => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')],
            'email'       => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'password'    => ['required', Password::min(8)->letters()->numbers()->symbols()],
            'role'        => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'kab_kota_id' => 'nullable|integer|exists:kab_kota,id',
            'cabor_id'    => 'nullable|integer|exists:cabors,id',
            'jenis_id'    => 'nullable|integer|exists:jenis,id',
            'is_active'   => 'nullable|boolean',
            'organisasi_ids'   => 'nullable|array',
            'organisasi_ids.*' => 'integer|distinct',
        ], $this->pesanValidasi(), $this->labelField());

        $cakupan = $this->cakupanTervalidasi([$d['role']], [
            'kab_kota_id' => $d['kab_kota_id'] ?? null,
            'cabor_id'    => $d['cabor_id'] ?? null,
            'jenis_id'    => $d['jenis_id'] ?? null,
        ]);

        // Penugasan organisasi diperiksa terhadap role dan cakupan akun yang
        // akan dibuat, bukan cakupan SuperAdmin.
        $organisasiIds = PenugasanOrganisasi::validasi([$d['role']], $cakupan, $d['organisasi_ids'] ?? []);

        $u = DB::transaction(function () use ($r, $d, $cakupan, $organisasiIds) {
            $u = User::create([
                'name'        => $d['name'],
                'username'    => $d['username'],
                'email'       => $d['email'] ?? null,
                'password'    => Hash::make($d['password']),
                'kab_kota_id' => $cakupan['kab_kota_id'],
                'cabor_id'    => $cakupan['cabor_id'],
                'jenis_id'    => $cakupan['jenis_id'],
                'is_active'   => $r->has('is_active') ? $r->boolean('is_active') : true,
            ]);

            $u->syncRoles([$d['role']]);
            $this->simpanPenugasan($u, $organisasiIds);

            return $u;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        LogSistem::catat('CREATE', 'User', "Menambah user: {$u->name} ({$d['role']})");

        return response()->json($u->load('roles', 'kabKota', 'cabor', 'jenis', 'organisasiDitugaskan:id,nama'), 201);
    }

    public function show(User $user)
    {
        $user->load('roles', 'kabKota', 'cabor', 'jenis', 'organisasiDitugaskan:id,nama');

        $ringkasan = $user->ringkasanCakupan();
        $user->setAttribute('cakupan_lengkap', $ringkasan['lengkap']);
        $user->setAttribute('cakupan_kekurangan', array_column($ringkasan['kekurangan'], 'pesan'));

        return response()->json($user);
    }

    public function update(Request $r, User $user)
    {
        $this->normalkanMasukan($r);

        $d = $r->validate([
            'name'        => 'required|string|max:255',
            'username'    => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user->id)],
            'email'       => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password'    => ['nullable', Password::min(8)->letters()->numbers()->symbols()],
            'role'        => ['nullable', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'kab_kota_id' => 'nullable|integer|exists:kab_kota,id',
            'cabor_id'    => 'nullable|integer|exists:cabors,id',
            'jenis_id'    => 'nullable|integer|exists:jenis,id',
            'is_active'   => 'nullable|boolean',
            'organisasi_ids'   => 'nullable|array',
            'organisasi_ids.*' => 'integer|distinct',
        ], $this->pesanValidasi(), $this->labelField());

        $roleLama = $user->getRoleNames()->all();
        $roleFinal = $r->has('role') ? [$d['role']] : $roleLama;

        // Key tidak dikirim berarti nilai tersimpan dipertahankan; null eksplisit
        // berarti permintaan penghapusan cakupan.
        $cakupanDiminta = [
            'kab_kota_id' => $r->has('kab_kota_id') ? ($d['kab_kota_id'] ?? null) : $user->kab_kota_id,
            'cabor_id'    => $r->has('cabor_id')    ? ($d['cabor_id'] ?? null)    : $user->cabor_id,
            'jenis_id'    => $r->has('jenis_id')    ? ($d['jenis_id'] ?? null)    : $user->jenis_id,
        ];

        $cakupan = $this->cakupanTervalidasi($roleFinal, $cakupanDiminta);

        // Penugasan: bila dikirim, seluruhnya divalidasi terhadap role dan
        // cakupan final. Bila tidak dikirim, penugasan lama yang tidak lagi
        // sah untuk role/cakupan final dilepas — dan dilaporkan — supaya
        // perubahan role tidak meninggalkan hak kelola yang tidak berdasar.
        $penugasanLama = $user->organisasiDitugaskan()->withoutGlobalScope('tenancy')
            ->pluck('organisasi.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $penugasanDilepas = [];
        if ($r->has('organisasi_ids')) {
            $penugasanBaru = PenugasanOrganisasi::validasi($roleFinal, $cakupan, $d['organisasi_ids'] ?? []);
        } else {
            $masihSah = PenugasanOrganisasi::rolePakaiPenugasan($roleFinal)
                ? PenugasanOrganisasi::kandidat($roleFinal, $cakupan)->whereIn('organisasi.id', $penugasanLama)
                    ->pluck('organisasi.id')->map(fn ($id) => (int) $id)->all()
                : [];
            $penugasanBaru = array_values(array_intersect($penugasanLama, $masihSah));
            $penugasanDilepas = array_values(array_diff($penugasanLama, $penugasanBaru));
        }
        sort($penugasanBaru);

        $aktifBaru = $r->has('is_active') ? $r->boolean('is_active') : (bool) $user->is_active;

        // Urutan disengaja: bila akun ini SuperAdmin aktif terakhir, pesannya
        // harus menjelaskan sebab sesungguhnya, bukan sekadar "tidak boleh
        // mengubah akun sendiri". Ketika masih ada SuperAdmin aktif lain,
        // penjaga kedua yang berbicara.
        $this->jagaSuperAdminTerakhir($user, $roleFinal, $aktifBaru);
        $this->jagaKewenanganSendiri($r, $user, $roleLama, $roleFinal, $aktifBaru);

        // Keadaan sebelum penyimpanan direkam lebih dulu: sesudah update,
        // getOriginal() sudah menunjuk nilai yang baru.
        $cakupanLama = [
            'kab_kota_id' => $user->kab_kota_id === null ? null : (int) $user->kab_kota_id,
            'cabor_id'    => $user->cabor_id === null ? null : (int) $user->cabor_id,
            'jenis_id'    => $user->jenis_id === null ? null : (int) $user->jenis_id,
        ];
        $aktifLama = (bool) $user->is_active;

        $user = DB::transaction(function () use ($r, $d, $user, $cakupan, $aktifBaru, $penugasanBaru) {
            $updateData = [
                'name'      => $d['name'],
                'username'  => $d['username'],
                'is_active' => $aktifBaru,
            ];

            if ($r->has('email')) {
                $updateData['email'] = $d['email'] ?? null;
            }

            foreach (self::FIELD_CAKUPAN as $field) {
                $updateData[$field] = $cakupan[$field];
            }

            if ($r->filled('password')) {
                $updateData['password'] = Hash::make($r->password);
                $updateData['must_change_password'] = false;
                $updateData['password_changed_at'] = now();
            }

            $user->update($updateData);

            if ($r->has('role')) {
                $user->syncRoles([$d['role']]);
            }

            $this->simpanPenugasan($user, $penugasanBaru);

            return $user;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Kewenangan yang berubah harus berlaku pada permintaan berikutnya:
        // sesi, cookie "ingat saya", dan token API lama dibatalkan supaya
        // cakupan lama tidak ikut terbawa.
        $roleBaru = $user->fresh()->getRoleNames()->all();
        sort($roleLama);
        sort($roleBaru);

        $kewenanganBerubah = $roleLama !== $roleBaru
            || $cakupanLama !== $cakupan
            || $penugasanLama !== $penugasanBaru
            || $r->filled('password')
            || $aktifLama !== $aktifBaru;

        if ($kewenanganBerubah) {
            $user->invalidateSessions();
        }

        LogSistem::catat('UPDATE', 'User', "Update user: {$user->name}"
            . ($penugasanLama !== $penugasanBaru ? ' (penugasan organisasi: ' . implode(',', $penugasanBaru ?: ['-']) . ')' : ''));

        $hasil = $user->load('roles', 'kabKota', 'cabor', 'jenis', 'organisasiDitugaskan:id,nama');
        $hasil->setAttribute('penugasan_dilepas', $penugasanDilepas);

        return response()->json($hasil);
    }

    public function destroy(Request $r, User $user)
    {
        if ($r->user() && $r->user()->id === $user->id) {
            throw ValidationException::withMessages([
                'id' => ['Anda tidak dapat menghapus akun Anda sendiri.'],
            ]);
        }

        // Menghapus berarti akun kehilangan seluruh kewenangannya, jadi aturan
        // perlindungan SuperAdmin terakhir diperiksa dengan cara yang sama
        // seperti penonaktifan dan pencabutan role.
        $this->jagaSuperAdminTerakhir($user, [], false);

        LogSistem::catat('DELETE', 'User', "Menghapus user: {$user->name}");

        DB::transaction(function () use ($user) {
            $user->invalidateSessions();
            $user->delete();
        });

        return response()->json(['message' => 'Deleted']);
    }

    /**
     * Organisasi yang sah ditugaskan kepada role dan cakupan yang sedang
     * diisi pada formulir, untuk pencarian di User & Role.
     */
    public function kandidatOrganisasi(Request $r)
    {
        $this->normalkanMasukan($r);

        $r->validate([
            'role'        => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'kab_kota_id' => 'nullable|integer',
            'cabor_id'    => 'nullable|integer',
            'jenis_id'    => 'nullable|integer',
            'search'      => 'nullable|string|max:100',
        ]);

        $roles = [$r->input('role')];

        if (! PenugasanOrganisasi::rolePakaiPenugasan($roles)) {
            return response()->json(['pakai_penugasan' => false, 'data' => []]);
        }

        $q = PenugasanOrganisasi::kandidat($roles, [
            'kab_kota_id' => $r->input('kab_kota_id'),
            'cabor_id'    => $r->input('cabor_id'),
            'jenis_id'    => $r->input('jenis_id'),
        ])->with(['jenis:id,nama', 'kabKota:id,name', 'cabor:id,nama', 'skala:id,nama']);

        if ($r->filled('search')) {
            $q->where('organisasi.nama', 'like', '%' . $r->input('search') . '%');
        }

        return response()->json([
            'pakai_penugasan' => true,
            'data' => $q->orderBy('organisasi.nama')->limit(50)->get()->map(fn ($o) => [
                'id'       => $o->id,
                'nama'     => $o->nama,
                'bidang'   => $o->jenis->nama ?? null,
                'cabor'    => $o->cabor->nama ?? null,
                'kab_kota' => $o->kabKota->name ?? null,
                'skala'    => $o->skala->nama ?? null,
            ])->values(),
        ]);
    }

    // ── Aturan bersama ───────────────────────────────────────────────────

    /**
     * Menyinkronkan penugasan organisasi, mencatat siapa yang menetapkan.
     *
     * @param  array<int, int>  $organisasiIds
     */
    private function simpanPenugasan(User $user, array $organisasiIds): void
    {
        $data = [];
        foreach ($organisasiIds as $id) {
            $data[$id] = ['ditugaskan_oleh' => auth()->id()];
        }

        // Relasi dibaca tanpa TenancyScope: SuperAdmin memang tanpa batas,
        // dan sinkronisasi tidak boleh gagal melihat baris yang ada.
        $user->organisasiDitugaskan()->withoutGlobalScope('tenancy')->sync($data);
    }

    /**
     * Mengubah string kosong pada dimensi cakupan menjadi NULL sebelum
     * validasi, dan merapikan spasi pada teks pendek.
     */
    private function normalkanMasukan(Request $r): void
    {
        $ubah = [];

        foreach (self::FIELD_CAKUPAN as $field) {
            if ($r->has($field)) {
                $nilai = $r->input($field);
                $ubah[$field] = (is_string($nilai) && trim($nilai) === '') ? null : $nilai;
            }
        }

        foreach (['name', 'username', 'email', 'role'] as $field) {
            if ($r->has($field) && is_string($r->input($field))) {
                $nilai = trim($r->input($field));
                $ubah[$field] = ($field === 'email' && $nilai === '') ? null : $nilai;
            }
        }

        if ($ubah !== []) {
            $r->merge($ubah);
        }
    }

    /**
     * Menegakkan kebutuhan cakupan menurut role, lalu mengembalikan nilai yang
     * boleh disimpan.
     *
     * Dimensi bermode "semua" dikosongkan, bukan disimpan diam-diam:
     * menyimpan domain pada akun yang menurut kebijakan menaungi seluruh
     * bidang hanya akan menyesatkan pembaca daftar akun. Dimensi bermode
     * "tetap" selalu disimpan dengan nilai yang ditetapkan role.
     *
     * @param  array<int, string>  $roles
     * @param  array<string, mixed>  $diminta
     * @return array{kab_kota_id: ?int, cabor_id: ?int, jenis_id: ?int}
     */
    private function cakupanTervalidasi(array $roles, array $diminta): array
    {
        $kebutuhan = User::kebutuhanCakupan($roles);

        $peta = [
            'jenis_id'    => ['kunci' => 'jenis',    'label' => 'domain/bidang'],
            'kab_kota_id' => ['kunci' => 'kab_kota', 'label' => 'kabupaten/kota'],
            'cabor_id'    => ['kunci' => 'cabor',    'label' => 'cabang olahraga'],
        ];

        $galat = [];
        $hasil = [];

        foreach ($peta as $field => $info) {
            $status = $kebutuhan[$info['kunci']];
            $nilai = $diminta[$field] ?? null;
            $nilai = ($nilai === null || $nilai === '') ? null : (int) $nilai;

            // "Semua" adalah kewenangan role, bukan nilai yang disimpan: kolom
            // dikosongkan supaya tidak ada nilai sisa yang tampak membatasi.
            if ($status === AccessScope::MODE_SEMUA) {
                $hasil[$field] = null;
                continue;
            }

            // Nilai tetap ditentukan role. Nilai lain yang dikirim ditolak,
            // bukan ditimpa diam-diam, supaya kekeliruan formulir terlihat.
            if ($status === AccessScope::MODE_TETAP) {
                $tetap = $kebutuhan['nilai_tetap'][$info['kunci']];
                if ($nilai !== null && $nilai !== $tetap) {
                    $galat[$field] = ['Role ini selalu terikat pada ' . $info['label'] . ' yang ditetapkan kebijakan; nilai lain tidak dapat dipilih.'];
                }
                $hasil[$field] = $tetap;
                continue;
            }

            if ($status === 'wajib' && $nilai === null) {
                $galat[$field] = ['Role ini wajib terikat pada satu ' . $info['label'] . '. Silakan pilih nilainya.'];
            }

            $hasil[$field] = $nilai;
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        return $hasil;
    }

    /**
     * Melarang sebuah akun mengubah kewenangannya sendiri.
     *
     * Route ini memang hanya terbuka untuk SuperAdmin, sehingga eskalasi dari
     * luar sudah tertutup. Yang dijaga di sini adalah perubahan role dan status
     * aktif pada akun sendiri: mencabutnya berarti mengunci diri sendiri, dan
     * membiarkannya berarti satu akun dapat mengubah kewenangannya tanpa
     * pengawasan akun lain. Nama, email, dan password sendiri tetap boleh
     * diubah lewat halaman Pengaturan maupun di sini.
     *
     * @param  array<int, string>  $roleLama
     * @param  array<int, string>  $roleFinal
     */
    private function jagaKewenanganSendiri(Request $r, User $user, array $roleLama, array $roleFinal, bool $aktifBaru): void
    {
        $pelaku = $r->user();

        if (! $pelaku || $pelaku->id !== $user->id) {
            return;
        }

        $lama = $roleLama;
        $baru = $roleFinal;
        sort($lama);
        sort($baru);

        if ($lama !== $baru) {
            throw ValidationException::withMessages([
                'role' => ['Anda tidak dapat mengubah role akun Anda sendiri. Mintalah SuperAdmin lain melakukannya.'],
            ]);
        }

        if (! $aktifBaru) {
            throw ValidationException::withMessages([
                'is_active' => ['Anda tidak dapat menonaktifkan akun Anda sendiri.'],
            ]);
        }
    }

    /**
     * Melindungi SuperAdmin terakhir dari penghapusan, penonaktifan, dan
     * pencabutan role.
     *
     * @param  array<int, string>  $roleFinal
     */
    private function jagaSuperAdminTerakhir(User $user, array $roleFinal, bool $aktifBaru): void
    {
        if (! $user->hasRole(AccessScope::ROLE_SUPERADMIN)) {
            return;
        }

        $tetapSuperAdmin = in_array(AccessScope::ROLE_SUPERADMIN, $roleFinal, true) && $aktifBaru;

        if ($tetapSuperAdmin) {
            return;
        }

        $superAdminAktifLain = User::role(AccessScope::ROLE_SUPERADMIN)
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->exists();

        if ($superAdminAktifLain) {
            return;
        }

        throw ValidationException::withMessages([
            'role' => ['Akun ini adalah SuperAdmin aktif terakhir. Tetapkan SuperAdmin aktif lain terlebih dahulu sebelum menghapus, menonaktifkan, atau mengubah rolenya.'],
        ]);
    }

    /** @return array<string, string> */
    private function pesanValidasi(): array
    {
        return [
            'required'          => 'Kolom :attribute wajib diisi.',
            'username.regex'    => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan strip.',
            'username.unique'   => 'Username sudah dipakai akun lain. Akun yang sudah dihapus tetap menahan usernamenya, jadi pulihkan akun itu atau pilih username lain.',
            'email.unique'      => 'Email sudah dipakai akun lain.',
            'email.email'       => 'Format email tidak sah.',
            'role.exists'       => 'Role tersebut tidak terdaftar pada sistem.',
            'kab_kota_id.exists' => 'Kabupaten/kota yang dipilih tidak ditemukan.',
            'cabor_id.exists'   => 'Cabang olahraga yang dipilih tidak ditemukan.',
            'jenis_id.exists'   => 'Domain/bidang yang dipilih tidak ditemukan.',
        ];
    }

    /** @return array<string, string> */
    private function labelField(): array
    {
        return [
            'name'        => 'Nama Lengkap',
            'username'    => 'Username',
            'email'       => 'Email',
            'password'    => 'Password',
            'role'        => 'Role Akses',
            'kab_kota_id' => 'Kabupaten/Kota',
            'cabor_id'    => 'Cabang Olahraga',
            'jenis_id'    => 'Domain/Bidang',
        ];
    }
}
