<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ThrottleRequestsException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust reverse proxy (e.g. Cloudflare Tunnel / Nginx) so scheme, host,
        // and client IP headers (X-Forwarded-Proto/Host/For) are honored.
        $trustedProxies = env('TRUSTED_PROXIES', '127.0.0.1,::1');
        if ($trustedProxies !== '') {
            $middleware->trustProxies(
                at: $trustedProxies === '*'
                    ? '*'
                    : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))))
            );
        }

        $middleware->statefulApi(); // Sanctum stateful sessions
        $middleware->redirectGuestsTo('/admin/login'); // ISO 27001 — Redirect ke halaman login admin

        // ISO 27001 — Security Headers pada semua response
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Security: Single-Session Enforcement & MFA Check
        // Urutannya: MFA diselesaikan dulu, lalu penggantian password sementara
        // hasil reset SuperAdmin, baru kelengkapan email diperiksa.
        $middleware->web(append: [
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            \App\Http\Middleware\RequireMfa::class,
            \App\Http\Middleware\RequirePasswordChange::class,
            \App\Http\Middleware\RequireEmail::class,
        ]);

        // Middleware Aliases
        $middleware->alias([
            'role'     => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'readonly' => \App\Http\Middleware\CheckReadOnly::class,
            'log-sensitive' => \App\Http\Middleware\LogSensitiveAccess::class,
            'mfa'      => \App\Http\Middleware\RequireMfa::class,
            'email.wajib' => \App\Http\Middleware\RequireEmail::class,
            'password.wajib' => \App\Http\Middleware\RequirePasswordChange::class,
            'domain.binding' => \App\Http\Middleware\CheckDomainBinding::class,
            'konteks.publik' => \App\Http\Middleware\TandaiKonteksPublik::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'one_time_password',
            'recovery_code',
            'cf-turnstile-response',
        ]);

        // Penolakan role (middleware `role:...`) dijelaskan dengan bahasa yang
        // jelas, bukan pesan bawaan pustaka. Didaftarkan lebih dulu supaya
        // tidak tertelan penangan generik di bawah.
        $exceptions->render(function (\Spatie\Permission\Exceptions\UnauthorizedException $e, Request $request) {
            $pesan = 'Akses ditolak: role akun Anda tidak berwenang membuka halaman atau melakukan tindakan ini.';

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $pesan, 'code' => 'ROLE_TIDAK_BERWENANG'], 403);
            }

            if ($request->user()) {
                return response()->view('admin.tidak-berwenang', ['pesan' => $pesan], 403);
            }
        });

        // ISO 27001 — Jangan expose stack trace di API (production)
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Terlalu banyak permintaan. Coba lagi nanti.',
                ], 429);
            }
        });

        // Generic error for API in production
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*') && !config('app.debug')) {
                $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;
                return response()->json([
                    'message' => $status === 404
                        ? 'Resource tidak ditemukan.'
                        : ($status === 403 ? 'Akses ditolak.' : 'Terjadi kesalahan server.'),
                ], $status);
            }
        });
    })->create();
