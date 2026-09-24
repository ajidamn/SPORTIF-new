<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menahan akun yang password-nya baru saja direset SuperAdmin.
 *
 * Password sementara hanya boleh dipakai untuk satu hal: menggantinya. Selama
 * `must_change_password` masih menyala, seluruh fitur pendataan tertutup.
 *
 * Dipasang SESUDAH RequireMfa: MFA tetap wajib lebih dulu, karena mereset
 * password tidak pernah mereset MFA. Urutan lengkapnya menjadi
 * MFA → ganti password → kelengkapan email.
 */
class RequirePasswordChange
{
    /**
     * Route yang tetap terbuka supaya pemiliknya benar-benar bisa mengganti
     * password — tanpa daftar ini halaman penggantinya ikut dialihkan.
     */
    private const ROUTE_TERBUKA = [
        'admin.pengaturan',
        'admin.profile.password',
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

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        $nama = $request->route()?->getName();

        if ($nama !== null && in_array($nama, self::ROUTE_TERBUKA, true)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'error'   => 'Password change required',
                'code'    => 'PASSWORD_CHANGE_REQUIRED',
                'message' => 'Password Anda baru saja direset. Ganti password terlebih dahulu di halaman Pengaturan sebelum melakukan pendataan.',
            ], 403);
        }

        return redirect()->route('admin.pengaturan')
            ->with('warning', 'Password Anda baru saja direset. Ganti password terlebih dahulu sebelum melakukan pendataan.');
    }
}
