<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Jenis;
use App\Models\LogSistem;
use App\Models\Pengumuman;
use App\Support\AccessScope;
use App\Support\KewenanganModul;
use App\Support\StatistikDasbor;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        if (KewenanganModul::hanyaBaca($user)) {
            return view('admin.dashboard-eksekutif', ['user' => $user]);
        }

        // Seluruh angka dasbor mengikuti AccessScope, sama dengan daftar dan
        // ekspor. Dasbor lama hanya membaca `kab_kota_id` mentah dari akun,
        // sehingga akun berdomain/bercabor melihat angka seluruh domain dan
        // jumlah baris status terhitung sebagai jumlah orang.
        $scope = AccessScope::untuk($user);
        $statistik = StatistikDasbor::untuk($scope, $request->query('bidang'));

        // Event dan organisasi di bawah memakai TenancyScope milik akun.
        $qEventTerbaru = Event::select('id', 'nama', 'status', 'created_at')->latest();
        if ($statistik->jenisEfektif() !== null) {
            $qEventTerbaru->where('jenis_id', $statistik->jenisEfektif());
        }

        return view('admin.dashboard', [
            'kartu'          => $statistik->kartu(),
            'kartuPelengkap' => $statistik->kartuPelengkap(),
            'tampilTopCabor' => $statistik->tampilkanTopCabor(),
            'topCabor'       => $statistik->topCabor(),
            'genderData'     => $statistik->gender(),
            'perJenis'       => $statistik->perBidang(),
            'perKabKota'     => $user->hasRole(AccessScope::ROLE_SUPERADMIN) ? $statistik->perKabKota() : [],
            'totalOrang'     => $statistik->totalOrang(),
            'bolehPilihBidang' => $statistik->bolehPilihBidang(),
            'bidangTerpilih' => $statistik->jenisEfektif(),
            'daftarBidang'   => $statistik->bolehPilihBidang() ? Jenis::orderBy('id')->get(['id', 'nama']) : collect(),
            'eventTerbaru'   => $qEventTerbaru->take(5)->get(),
            'logTerbaru'     => $user->hasRole(AccessScope::ROLE_SUPERADMIN)
                ? LogSistem::with('user:id,name')->latest()->take(8)->get()
                : collect(),
            'pengumuman'     => Pengumuman::aktif('admin')->take(5)->get(),
            'bolehKelolaPengumuman' => $user->hasAnyRole(['SuperAdmin', 'Admin Dispora Provinsi']),
        ]);
    }
}
