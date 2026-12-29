<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileToken implements ValidationRule
{
    protected string $expectedAction;

    public function __construct(string $expectedAction)
    {
        $this->expectedAction = $expectedAction;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (empty($value) || !is_string($value)) {
            $fail('Verifikasi keamanan tidak valid. Silakan muat ulang halaman.');
            return;
        }

        $secret = config('services.turnstile.secret_key');
        $allowedHostnames = config('services.turnstile.allowed_hostnames');

        if (!$secret || empty($allowedHostnames)) {
            Log::error('Cloudflare Turnstile config is missing.');
            $fail('Sistem sedang dalam gangguan sementara (konfigurasi). Silakan coba lagi nanti.');
            return;
        }

        try {
            $response = Http::timeout(5)->asForm()->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => $secret,
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);

            if (!$response->successful()) {
                $fail('Verifikasi keamanan gagal menghubungi penyedia layanan.');
                return;
            }

            $data = $response->json();

            if (!is_array($data) || empty($data['success']) || $data['success'] !== true) {
                $fail('Verifikasi keamanan gagal. Silakan coba lagi.');
                return;
            }

            // Cloudflare's official dummy testing key returns hostname "example.com"
            // without an action field; allow it only in local dev (e.g. Quick Tunnel).
            $isLocalTestingKey = app()->environment('local')
                && $secret === '1x0000000000000000000000000000000AA'
                && !empty($data['metadata']['result_with_testing_key']);

            if (!$isLocalTestingKey) {
                if (empty($data['hostname']) || !in_array($data['hostname'], (array)$allowedHostnames, true)) {
                    $fail('Verifikasi keamanan gagal (asal tidak diizinkan).');
                    return;
                }

                if (empty($data['action']) || $data['action'] !== $this->expectedAction) {
                    $fail('Verifikasi keamanan gagal (tindakan tidak valid).');
                    return;
                }
            }
        } catch (\Exception $e) {
            Log::error('Turnstile verification error: ' . $e->getMessage());
            $fail('Sistem keamanan sedang mengalami kendala jaringan. Silakan coba lagi.');
        }
    }
}
