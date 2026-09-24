<?php

namespace App\Http\Middleware;

use App\Support\AccessScope;
use Closure;
use Illuminate\Http\Request;

/**
 * Menahan akun yang cakupan wajibnya belum lengkap.
 *
 * Daftar kewajiban dan penjelasannya berasal dari AccessScope, sehingga
 * middleware ini dan TenancyScope tidak pernah berbeda pendapat tentang akun
 * mana yang dianggap belum lengkap.
 */
class CheckDomainBinding
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();

        if (! $user) {
            return $next($request);
        }

        $scope = AccessScope::untuk($user);

        if ($scope->lengkap()) {
            return $next($request);
        }

        // Halaman akun pribadi tidak memuat data operasional. RequireEmail dan
        // RequirePasswordChange mengarahkan ke sini; tanpa pengecualian ini
        // akun yang cakupannya belum lengkap terjebak 403 dan tidak dapat
        // menyelesaikan kewajiban email/password-nya sendiri.
        $routeTerbuka = ['admin.pengaturan', 'admin.profile.password'];
        if (in_array($request->route()?->getName(), $routeTerbuka, true)
            || $request->is('api/v1/profile/email')) {
            return $next($request);
        }

        $kekurangan = $scope->kekurangan();

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'error'      => 'Account Domain Incomplete',
                'code'       => 'ACCOUNT_DOMAIN_INCOMPLETE',
                'message'    => 'Akun Anda belum dikonfigurasi dengan cabor atau wilayah spesifik.',
                'alasan'     => array_column($kekurangan, 'pesan'),
                'kekurangan' => $kekurangan,
            ], 403);
        }

        return response()->view('admin.domain-incomplete', [
            'kekurangan' => $kekurangan,
        ], 403);
    }
}
