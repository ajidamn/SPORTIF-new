<?php

namespace App\Http\Controllers\Api;

use App\Exports\DataExport;
use App\Http\Controllers\Controller;
use App\Models\LogSistem;
use App\Support\AccessScope;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ExportController extends Controller
{
    /**
     * Jenis ekspor yang datanya bersumber dari model ber-TenancyScope, sehingga
     * isinya otomatis mengikuti cakupan akun.
     */
    private const TIPE_TERSCOPE = [
        'orang', 'prasarana', 'sarana', 'events', 'organisasi', 'sekolah', 'ekstrakurikuler',
    ];

    /**
     * Jenis ekspor yang isinya tidak mengenal cakupan wilayah/domain, sehingga
     * kewenangannya dibatasi role secara eksplisit.
     *
     * Tanpa daftar ini setiap akun yang dapat masuk — termasuk role read-only —
     * dapat mengunduh seluruh daftar akun, NIK operator, dan log sistem lewat
     * endpoint ekspor, walau route CRUD-nya sendiri hanya untuk SuperAdmin.
     */
    private const TIPE_TERBATAS = [
        'users'      => ['SuperAdmin'],
        'log-sistem' => ['SuperAdmin'],
        'operators'  => ['SuperAdmin', 'Admin Dispora Provinsi'],
    ];

    /**
     * Konten yang memang terbuka untuk seluruh akun yang dapat masuk —
     * kewenangan bacanya sama dengan endpoint daftarnya.
     */
    private const TIPE_KONTEN = ['informasi', 'pengumuman'];

    public function export(Request $request, string $type)
    {
        $valid = array_merge(self::TIPE_TERSCOPE, self::TIPE_KONTEN, array_keys(self::TIPE_TERBATAS));

        if (! in_array($type, $valid, true)) {
            return response()->json(['message' => 'Tipe export tidak valid'], 422);
        }

        $user = $request->user();

        if (isset(self::TIPE_TERBATAS[$type]) && ! $user?->hasAnyRole(self::TIPE_TERBATAS[$type])) {
            return response()->json([
                'message' => 'Akses ditolak: Anda tidak berwenang mengekspor data ini.',
            ], 403);
        }

        // Ekspor mengikuti cakupan yang sama dengan daftarnya, jadi akun yang
        // cakupan wajibnya belum lengkap tidak boleh menembusnya lewat ekspor.
        $scope = AccessScope::untuk($user);
        if (! $scope->lengkap()) {
            return response()->json([
                'message' => 'Cakupan akun Anda belum lengkap. ' . $scope->pesanKekurangan(),
                'code'    => 'ACCOUNT_DOMAIN_INCOMPLETE',
            ], 403);
        }

        LogSistem::catat('EXPORT', ucfirst(str_replace('-', ' ', $type)), "Export data {$type}");

        $filename = "export_{$type}_" . date('Y-m-d_His') . '.xlsx';

        return Excel::download(new DataExport($type, $request->all()), $filename);
    }
}
