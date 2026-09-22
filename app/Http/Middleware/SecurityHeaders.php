<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ISO 27001 — Security Headers Middleware
 *
 * Menambahkan HTTP security headers pada semua response untuk mencegah:
 * - Clickjacking (X-Frame-Options)
 * - MIME type sniffing (X-Content-Type-Options)
 * - XSS attacks (X-XSS-Protection)
 * - Information leakage (Referrer-Policy)
 * - Unauthorised browser features (Permissions-Policy)
 * - Downgrade attacks (Strict-Transport-Security)
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        
        // R10: Content-Security-Policy to mitigate XSS
        $csp = "default-src 'self'; " .
               // js.pusher.com menyediakan klien Pusher yang dipakai Laravel Echo
               // untuk Reverb. Tanpa host ini skripnya diblokir CSP, `Pusher`
               // tidak pernah terdefinisi, dan `new Echo(...)` gagal sehingga
               // window.Echo tidak pernah terbentuk.
               "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://code.jquery.com https://cdn.datatables.net https://unpkg.com https://challenges.cloudflare.com https://js.pusher.com; " .
               "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdn.datatables.net https://unpkg.com; " .
               "font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net; " .
               // Ubin peta publik. Peta bidang memanggil host telanjang
               // https://tile.openstreetmap.org (kebijakan OSM kini menganjurkan itu
               // daripada sharding subdomain), dan pola "*.tile.openstreetmap.org"
               // TIDAK mencakup host tanpa subdomain — karena itu keduanya ditulis.
               // Halaman prasarana lama masih memakai {s}.tile.openstreetmap.org.
               "img-src 'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://*.basemaps.cartocdn.com; " .
               // Soket Reverb. Hostnya dibaca dari konfigurasi broadcasting agar
               // lokal (127.0.0.1) dan VPS memakai nilai masing-masing, bukan
               // wildcard. Tanpa entri ini koneksi ws/wss diblokir walau skrip
               // kliennya sudah termuat.
               "connect-src 'self' https://cdn.jsdelivr.net https://unpkg.com " . $this->asalReverb() . "; " .
               "frame-src 'self' https://challenges.cloudflare.com; " .
               "object-src 'none'; " .
               "base-uri 'self';";
        $response->headers->set('Content-Security-Policy', $csp);

        // HSTS — hanya aktif jika via HTTPS
        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Hapus header yang bisa mengekspos teknologi
        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');

        return $response;
    }

    /**
     * Asal soket Reverb untuk connect-src.
     *
     * Dibaca dari config (bukan env) supaya tetap benar ketika `config:cache`
     * aktif di VPS. Skema ws/wss ditulis eksplisit karena CSP memperlakukan
     * soket sebagai asal tersendiri, bukan turunan dari http/https.
     */
    private function asalReverb(): string
    {
        $opsi = config('broadcasting.connections.reverb.options', []);
        $host = $opsi['host'] ?? null;

        if (! $host) {
            return '';
        }

        $port = $opsi['port'] ?? null;
        $aman = ($opsi['scheme'] ?? 'http') === 'https';
        $otoritas = $host . ($port ? ':' . $port : '');

        return ($aman ? 'wss://' : 'ws://') . $otoritas
            . ' ' . ($aman ? 'https://' : 'http://') . $otoritas;
    }
}
