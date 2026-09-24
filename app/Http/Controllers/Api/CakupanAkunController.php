<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AccessScope;
use Illuminate\Http\Request;

/**
 * Cakupan akun yang sedang masuk.
 *
 * Dipakai antarmuka untuk mengunci dropdown pada dimensi yang memang terkunci,
 * sehingga formulir tidak menawarkan nilai yang pasti ditolak backend. Ini
 * kenyamanan, bukan penegakan: backend tetap menolak nilai di luar cakupan
 * walau permintaannya dikirim tanpa melewati formulir.
 */
class CakupanAkunController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $scope = AccessScope::untuk($user);

        return response()->json([
            'roles'          => $user->getRoleNames()->values(),
            'superadmin'     => $scope->superAdmin(),
            'lintas_domain'  => $scope->lintasDomain(),
            // Role menaungi seluruh bidang (mungkin tetap dibatasi wilayah).
            'semua_bidang'   => $scope->superAdmin() || $scope->semuaBidang(),
            'mode'           => [
                'jenis'    => $scope->mode('jenis'),
                'kab_kota' => $scope->mode('kab_kota'),
                'cabor'    => $scope->mode('cabor'),
            ],
            'jenis_id'       => $scope->jenisId(),
            'kab_kota_id'    => $scope->kabKotaId(),
            'cabor_id'       => $scope->caborId(),
            'disabilitas_saja' => $scope->disabilitasSaja(),
            'lengkap'        => $scope->lengkap(),
            'kekurangan'     => $scope->kekurangan(),
        ]);
    }
}
