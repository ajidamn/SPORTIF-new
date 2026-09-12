<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\User;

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

        if ($user && User::requiresCabor($user->roles) && empty($user->cabor_id)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => 'Account Domain Incomplete',
                    'code' => 'ACCOUNT_DOMAIN_INCOMPLETE',
                    'message' => 'Akun Anda belum dikonfigurasi dengan cabor spesifik.'
                ], 403);
            }

            return response()->view('admin.domain-incomplete', [], 403);
        }

        return $next($request);
    }
}
