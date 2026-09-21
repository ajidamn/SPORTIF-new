<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mewajibkan Admin Dispora Kab/Kota mengisi email sebelum membuka fitur
 * pendataan.
 *
 * Dipasang SESUDAH RequireMfa, sehingga urutannya: MFA dulu, email berikutnya.
 * Selama MFA belum selesai, RequireMfa yang menahan permintaan, dan middleware
 * ini melewatkan seluruh route penyelesaian MFA supaya tidak saling mengunci.
 *
 * Tahap ini belum meminta verifikasi email lewat tautan; yang diwajibkan hanya
 * adanya alamat email yang tersimpan pada akun.
 */
class RequireEmail
{
    /** Role yang wajib mengisi email. */
    public const ROLE_WAJIB = 'Admin Dispora Kab/Kota';

    /** Role yang dikecualikan, sekalipun juga memegang role wajib di atas. */
    public const ROLE_DIKECUALIKAN = 'SuperAdmin';

    /**
     * Route yang tetap terbuka walau email masih kosong. Tanpa daftar ini
     * pengguna terkunci dalam pengalihan tanpa ujung: halaman pengisian email
     * sendiri ikut dialihkan.
     */
    private const ROUTE_TERBUKA = [
        'admin.pengaturan',           // halaman tempat email diisi
        'admin.logout',
        'admin.login',
        'admin.mfa.setup',
        'admin.mfa.verify',
        'admin.mfa.challenge',
        'admin.mfa.challenge.verify',
        'admin.mfa.cancel',
        'admin.mfa.recovery',
        'admin.mfa.recovery.verify',
        'admin.mfa.recovery.display',
        'admin.mfa.recovery.generate',
    ];

    /**
     * Endpoint penyimpanan email. Route ini tidak bernama, jadi dicocokkan
     * lewat path.
     */
    private const PATH_TERBUKA = [
        'api/v1/profile/email',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$this->wajibBerlaku($user)) {
            return $next($request);
        }

        if (!empty($user->email)) {
            return $next($request);
        }

        if ($this->terbuka($request)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'error'   => 'Email required',
                'code'    => 'EMAIL_REQUIRED',
                'message' => 'Lengkapi alamat email Anda di halaman Pengaturan sebelum melakukan pendataan.',
            ], 403);
        }

        return redirect()->route('admin.pengaturan')
            ->with('warning', 'Lengkapi alamat email Anda terlebih dahulu sebelum melakukan pendataan.');
    }

    /**
     * Kewajiban hanya berlaku untuk role sasaran, dan tidak pernah untuk
     * SuperAdmin — termasuk SuperAdmin yang kebetulan juga memegang role
     * Admin Dispora Kab/Kota.
     */
    private function wajibBerlaku($user): bool
    {
        if (!method_exists($user, 'hasRole')) {
            return false;
        }

        if ($user->hasRole(self::ROLE_DIKECUALIKAN)) {
            return false;
        }

        return $user->hasRole(self::ROLE_WAJIB);
    }

    private function terbuka(Request $request): bool
    {
        $nama = $request->route()?->getName();

        if ($nama !== null && in_array($nama, self::ROUTE_TERBUKA, true)) {
            return true;
        }

        foreach (self::PATH_TERBUKA as $path) {
            if ($request->is($path)) {
                return true;
            }
        }

        return false;
    }
}
