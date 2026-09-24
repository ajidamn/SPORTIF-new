<?php

namespace App\Http\Middleware;

use App\Support\KonteksPublik;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menandai bahwa permintaan ini melayani permukaan publik.
 *
 * Dipasang pada seluruh route publik (web maupun API). Penanda dilepas kembali
 * sesudah respons tersusun supaya keadaan tidak menetap antar-permintaan pada
 * server yang berumur panjang (Octane) maupun antar-tes dalam satu proses.
 */
class TandaiKonteksPublik
{
    public function handle(Request $request, Closure $next): Response
    {
        KonteksPublik::tandai();

        try {
            return $next($request);
        } finally {
            KonteksPublik::lepas();
        }
    }
}
