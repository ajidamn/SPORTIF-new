<?php

namespace Tests\Feature\Auth\Concerns;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Config;

trait MocksTurnstile
{
    /**
     * Mocks a successful Cloudflare Turnstile Siteverify endpoint response.
     *
     * @param string $action Expected action (default: 'login')
     * @param string $hostname Expected hostname (default: 'sportif.cloud')
     */
    protected function mockTurnstileSuccess(string $action = 'login', string $hostname = 'sportif.cloud')
    {
        Config::set('services.turnstile.site_key', '1x00000000000000000000AA');
        Config::set('services.turnstile.secret_key', '2x0000000000000000000000000000000AA');
        if (!config()->has('services.turnstile.allowed_hostnames')) {
            Config::set('services.turnstile.allowed_hostnames', 'sportif.cloud');
        }

        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => $hostname,
                'action' => $action
            ], 200)
        ]);
    }

    /**
     * Mocks a failed Cloudflare Turnstile Siteverify endpoint response.
     *
     * @param array $errorCodes
     */
    protected function mockTurnstileFailure(array $errorCodes = ['invalid-input-response'])
    {
        Config::set('services.turnstile.site_key', '1x00000000000000000000AA');
        Config::set('services.turnstile.secret_key', '2x0000000000000000000000000000000AA');
        if (!config()->has('services.turnstile.allowed_hostnames')) {
            Config::set('services.turnstile.allowed_hostnames', 'sportif.cloud');
        }

        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => $errorCodes
            ], 200)
        ]);
    }
}
