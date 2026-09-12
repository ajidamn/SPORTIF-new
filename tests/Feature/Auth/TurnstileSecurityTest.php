<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use App\Models\User;
use App\Models\LogSistem;
use Illuminate\Http\Client\Request;
use Tests\Feature\Auth\Concerns\MocksTurnstile;

class TurnstileSecurityTest extends TestCase
{
    use RefreshDatabase;
    use MocksTurnstile;

    protected function setUp(): void
    {
        parent::setUp();
        \Spatie\Permission\Models\Role::create(['name' => 'SuperAdmin']);
    }

    private function createUser()
    {
        return User::factory()->create([
            'is_active' => true,
            'password' => bcrypt('password123')
        ]);
    }

    public function test_missing_token_rejects_before_credential_or_ticket_processing()
    {
        $user = $this->createUser();
        Notification::fake();

        // 1. Login endpoint
        $response1 = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
        ]);
        $response1->assertSessionHasErrors('cf-turnstile-response');
        $this->assertNull(session('mfa_pending_user_id'));

        // 2. Forgot password endpoint
        $response2 = $this->post(route('admin.forgot-password'), [
            'username' => $user->username,
            'no_wa' => '08123456789',
            'deskripsi' => 'Lupa',
        ]);
        $response2->assertSessionHasErrors('cf-turnstile-response');
        $this->assertDatabaseMissing('tickets', ['user_id' => $user->id]);
        Notification::assertNothingSent();
    }

    public function test_valid_token_hostname_and_action_permits_login()
    {
        $user = $this->createUser();
        $this->mockTurnstileSuccess('login', 'sportif.cloud');

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'VALID_LOGIN_TOKEN'
        ]);

        $response->assertRedirect(route('admin.mfa.setup'));

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), 'siteverify') &&
                   $request['secret'] === '2x0000000000000000000000000000000AA' &&
                   $request['response'] === 'VALID_LOGIN_TOKEN';
        });
    }

    public function test_valid_token_hostname_and_action_permits_forgot_password()
    {
        $user = $this->createUser();
        Notification::fake();
        $this->mockTurnstileSuccess('forgot_password', 'sportif.cloud');

        $response = $this->post(route('admin.forgot-password'), [
            'username' => $user->username,
            'no_wa' => '08123456789',
            'deskripsi' => 'Need reset',
            'cf-turnstile-response' => 'VALID_FORGOT_TOKEN'
        ]);

        $response->assertSessionHas('forgot_success');

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), 'siteverify') &&
                   $request['secret'] === '2x0000000000000000000000000000000AA' &&
                   $request['response'] === 'VALID_FORGOT_TOKEN';
        });
    }

    public function test_wrong_hostname_and_action_fail_safely()
    {
        $user = $this->createUser();

        // 1. Wrong Hostname
        $this->mockTurnstileSuccess('login', 'attacker.com');
        $response1 = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);
        $response1->assertSessionHasErrors('cf-turnstile-response');

        // 2. Wrong Action
        $this->mockTurnstileSuccess('forgot_password', 'sportif.cloud'); // Mock for forgot password, but try login
        $response2 = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);
        $response2->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_multi_host_configuration_accepts_first_host()
    {
        $user = $this->createUser();
        $this->mockTurnstileSuccess('login', 'sportif.cloud');
        Config::set('services.turnstile.allowed_hostnames', ['sportif.cloud', 'localhost']);

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);
        $response->assertRedirect(route('admin.mfa.setup'));
    }

    public function test_multi_host_configuration_accepts_second_host()
    {
        $user = $this->createUser();
        $this->mockTurnstileSuccess('login', 'localhost');
        Config::set('services.turnstile.allowed_hostnames', ['sportif.cloud', 'localhost']);

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);
        $response->assertRedirect(route('admin.mfa.setup'));
    }

    public function test_multi_host_configuration_rejects_unlisted_host()
    {
        $user = $this->createUser();
        $this->mockTurnstileSuccess('login', 'attacker.com');
        Config::set('services.turnstile.allowed_hostnames', ['sportif.cloud', 'localhost']);

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);
        $response->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_provider_rejection_fails_safely()
    {
        $user = $this->createUser();
        $this->mockTurnstileFailure(['invalid-input-response']);

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'REJECTED_TOKEN'
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertStringContainsString('gagal', session('errors')->first('cf-turnstile-response'));
    }

    public function test_timeout_and_network_error_fails_safely()
    {
        $user = $this->createUser();

        Config::set('services.turnstile.secret_key', '2x0000000000000000000000000000000AA');
        Config::set('services.turnstile.allowed_hostnames', 'sportif.cloud');

        Http::fake([
            'challenges.cloudflare.com/*' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('Timeout');
            }
        ]);

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertStringContainsString('jaringan', session('errors')->first('cf-turnstile-response'));
    }

    public function test_malformed_json_response_fails_safely()
    {
        $user = $this->createUser();

        Config::set('services.turnstile.secret_key', '2x0000000000000000000000000000000AA');
        Config::set('services.turnstile.allowed_hostnames', 'sportif.cloud');

        Http::fake([
            'challenges.cloudflare.com/*' => Http::response('NOT JSON', 200)
        ]);

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertStringContainsString('gagal', session('errors')->first('cf-turnstile-response'));
    }

    public function test_missing_configuration_fails_safely()
    {
        $user = $this->createUser();
        Config::set('services.turnstile.secret_key', null); // Missing config

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertStringContainsString('konfigurasi', session('errors')->first('cf-turnstile-response'));
    }

    public function test_failed_verification_creates_no_state_ticket_or_notification()
    {
        $user = $this->createUser();
        Notification::fake();
        $this->mockTurnstileFailure();

        $response = $this->post(route('admin.forgot-password'), [
            'username' => $user->username,
            'no_wa' => '08123456789',
            'deskripsi' => 'Lupa password bang',
            'cf-turnstile-response' => 'INVALID_TOKEN'
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertDatabaseMissing('tickets', [
            'user_id' => $user->id,
        ]);
        Notification::assertNothingSent();
    }

    public function test_token_is_absent_from_old_input()
    {
        $user = $this->createUser();
        $this->mockTurnstileFailure(); // Fail validation

        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'wrongpassword',
            'cf-turnstile-response' => 'SECRET_TOKEN_STRING'
        ]);

        $response->assertSessionHasErrors();
        $this->assertFalse(session()->hasOldInput('cf-turnstile-response'));
        $this->assertEquals($user->username, session()->getOldInput('login_id')); // Login id should remain
    }

    public function test_token_is_absent_from_audit_payloads()
    {
        $user = $this->createUser();

        $payload = [
            'cf-turnstile-response' => 'DO_NOT_LOG_ME',
            'login_id' => 'admin',
        ];

        $sanitized = LogSistem::sanitizePayload($payload);

        $this->assertArrayHasKey('cf-turnstile-response', $sanitized);
        $this->assertEquals('*** MASKED ***', $sanitized['cf-turnstile-response']);
        $this->assertEquals('admin', $sanitized['login_id']);
    }
}
