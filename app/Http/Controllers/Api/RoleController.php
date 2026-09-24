<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\Permission\Models\Role;

/**
 * Daftar role beserta kewenangan yang BENAR-BENAR ditegakkan backend.
 *
 * Batas fitur yang disengaja: aplikasi ini tidak memakai permission granular.
 * Tabel `permissions` milik Spatie kosong dan tidak ada satu pun pemeriksaan
 * `can()` pada kode, sehingga daftar permission tidak dikirim sama sekali —
 * menampilkannya hanya akan menjanjikan pengaturan yang tidak ada penegaknya.
 *
 * Yang benar-benar menentukan kewenangan sebuah role ada tiga:
 *
 *  1. Middleware `role:...` pada route — dikumpulkan di sini langsung dari
 *     tabel route, bukan ditulis ulang sebagai daftar tetap.
 *  2. Middleware `readonly` — role berawalan "Kepala"/"Ketua" hanya boleh GET.
 *  3. Cakupan data (domain/wilayah/cabor) dari App\Support\AccessScope.
 *
 * Penambahan, penggantian nama, dan penghapusan role tidak disediakan: nama
 * role dipakai langsung oleh middleware route dan oleh daftar kebijakan
 * cakupan, sehingga mengubahnya lewat UI akan memutus keduanya secara diam-diam.
 */
class RoleController extends Controller
{
    public function index(Request $request)
    {
        // Jumlah pemakai dihitung langsung dari tabel pivot. withCount('users')
        // tidak dapat dipakai: relasi `users` milik Spatie menentukan modelnya
        // dari `guard_name` baris yang bersangkutan, sedangkan withCount
        // membangun relasi itu dari instance Role kosong tanpa guard.
        $jumlahPemakai = DB::table('model_has_roles')
            ->where('model_type', User::class)
            ->selectRaw('role_id, COUNT(*) as jumlah')
            ->groupBy('role_id')
            ->pluck('jumlah', 'role_id');

        $kewenangan = $this->kewenanganDariRoute();

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get();

        $data = $roles->map(fn (Role $role) => [
            'id'             => $role->id,
            'name'           => $role->name,
            'guard_name'     => $role->guard_name,
            'users_count'    => (int) ($jumlahPemakai[$role->id] ?? 0),
            'lintas_domain'  => $role->name === AccessScope::ROLE_SUPERADMIN
                                || in_array($role->name, AccessScope::roleLintasDomain(), true),
            'superadmin'     => $role->name === AccessScope::ROLE_SUPERADMIN,
            'hanya_baca'     => str_starts_with($role->name, 'Kepala') || str_starts_with($role->name, 'Ketua'),
            'cakupan'        => User::kebutuhanCakupan([$role->name]),
            // Role organisasi mengelola organisasi lewat penugasan eksplisit.
            'pakai_penugasan' => \App\Support\PenugasanOrganisasi::rolePakaiPenugasan([$role->name]),
            // Route yang hanya terbuka untuk role ini (dan role lain yang
            // disebut pada middleware yang sama).
            'kewenangan_khusus' => $kewenangan[$role->name] ?? [],
        ]);

        return response()->json([
            'data'     => $data,
            'catatan'  => [
                'permission_granular' => 'Tidak dipakai. Otorisasi ditegakkan lewat role pada route, '
                    . 'middleware readonly, dan cakupan data — bukan lewat permission per aksi.',
                'kelola_role' => 'Role tidak dapat ditambah, diubah nama, atau dihapus dari antarmuka. '
                    . 'Nama role dipakai langsung oleh middleware route dan daftar kebijakan cakupan.',
            ],
        ]);
    }

    /**
     * Route yang dijaga middleware `role:...`, dikelompokkan per nama role.
     *
     * Dibaca dari tabel route yang sedang aktif sehingga daftarnya tidak pernah
     * basi terhadap `routes/api.php` dan `routes/web.php`.
     *
     * @return array<string, array<int, string>>
     */
    private function kewenanganDariRoute(): array
    {
        $hasil = [];

        foreach (RouteFacade::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'role:')) {
                    continue;
                }

                $daftarRole = explode('|', substr($middleware, strlen('role:')));
                $metode = implode('|', array_diff($route->methods(), ['HEAD']));
                $label = $metode . ' /' . ltrim($route->uri(), '/');

                foreach ($daftarRole as $nama) {
                    $nama = trim($nama);
                    if ($nama === '') {
                        continue;
                    }
                    $hasil[$nama][] = $label;
                }
            }
        }

        foreach ($hasil as $nama => $daftar) {
            $daftar = array_values(array_unique($daftar));
            sort($daftar);
            $hasil[$nama] = $daftar;
        }

        return $hasil;
    }
}
