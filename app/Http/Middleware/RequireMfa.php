<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireMfa
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        if (session('mfa_verified') && session('mfa_verified_user_id') === $user->id && (int)session('auth_session_version') !== (int)$user->auth_session_version) {
            if (\Illuminate\Support\Facades\Auth::guard('web')->check()) {
                \Illuminate\Support\Facades\Auth::guard('web')->logout();
            } elseif (method_exists(\Illuminate\Support\Facades\Auth::guard(), 'logout')) {
                \Illuminate\Support\Facades\Auth::logout();
            }
            // Permintaan API yang tidak membawa sesi (token Sanctum murni)
            // tetap harus ditolak, bukan berakhir sebagai galat 500 karena
            // penyimpanan sesinya memang tidak ada.
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['error' => 'Session replaced', 'code' => 'SESSION_REPLACED'], 401);
            }
            return redirect()->route('admin.login')->withErrors(['login_id' => 'Sesi Anda telah berakhir karena login baru terdeteksi pada perangkat lain.']);
        }

        $allowedRoutes = [
            'admin.mfa.setup',
            'admin.mfa.verify',
            'admin.mfa.challenge',
            'admin.mfa.challenge.verify',
            'admin.logout',
        ];

        if ($request->route() && in_array($request->route()->getName(), $allowedRoutes)) {
            return $next($request);
        }

        if (!$user->google2fa_secret) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['error' => 'MFA setup required', 'code' => 'MFA_SETUP_REQUIRED'], 403);
            }
            return redirect()->route('admin.mfa.setup');
        }

        if (session('mfa_verified_user_id') && session('mfa_verified_user_id') !== $user->id) {
            session()->forget(['mfa_verified', 'mfa_verified_user_id', 'mfa_verified_at']);
        }

        if (!session('mfa_verified') || session('mfa_verified_user_id') !== $user->id) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['error' => 'MFA challenge required', 'code' => 'MFA_REQUIRED'], 403);
            }
            return redirect()->route('admin.mfa.challenge');
        }

        return $next($request);
    }
}
