<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Feature\Auth\Concerns\MocksTurnstile;

class MfaSecurityTest extends TestCase
{
    use MocksTurnstile;

    use RefreshDatabase;

    /**
     * Akun uji selalu diberi role.
     *
     * Akun tanpa role sama sekali kini ditahan CheckDomainBinding: tanpa role
     * tidak ada kebijakan yang menentukan cakupannya, dan membiarkannya lewat
     * berarti memberi seluruh data operasional kepada akun tanpa kewenangan.
     * Role di sini hanya prasyarat agar pengujian MFA menguji MFA, bukan RBAC.
     */
    protected function berikanRoleDasar(User $user): User
    {
        \Spatie\Permission\Models\Role::findOrCreate('Admin Dispora Provinsi', 'web');
        $user->assignRole('Admin Dispora Provinsi');

        return $user;
    }

    protected function createUserWithMfa($secret = null): User
    {
        if (!$secret) {
            $secret = app('pragmarx.google2fa')->generateSecretKey();
        }

        $user = $this->berikanRoleDasar(User::factory()->create());
        $user->forceFill(['google2fa_secret' => $secret])->save();
        $user->refresh();
        return $user;
    }

    protected function createUserWithoutMfa(): User
    {
        $user = $this->berikanRoleDasar(User::factory()->create());
        $user->refresh();
        return $user;
    }

    public function test_google2fa_secret_is_not_exposed_in_user_serialization()
    {
        $user = $this->createUserWithMfa();

        $array = $user->toArray();
        $this->assertArrayNotHasKey('google2fa_secret', $array, 'google2fa_secret is exposed in toArray()');

        $json = $user->toJson();
        $this->assertStringNotContainsString('google2fa_secret', $json, 'google2fa_secret is exposed in JSON serialization');
    }

    public function test_authenticated_user_without_mfa_setup_is_redirected_to_setup()
    {
        $user = $this->createUserWithoutMfa();

        $response = $this->actingAs($user)->get('/admin');

        $response->assertRedirect(route('admin.mfa.setup'));
    }

    public function test_valid_password_creates_pending_state_but_does_not_authenticate()
    {
        $user = $this->createUserWithMfa();

        $this->mockTurnstileSuccess();

        $response = $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);

        $response->assertRedirect('/admin/mfa/challenge');
        $response->assertSessionHas('mfa_pending_user_id', $user->id);
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check(), 'User should not be authenticated before MFA');
    }

    public function test_valid_totp_challenge_authenticates_and_clears_pending_state()
    {
        $user = $this->createUserWithMfa();
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        $postResponse = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
                'mfa_pending_session_version' => $user->auth_session_version,
            ])
             ->post('/admin/mfa/challenge', [
                 'one_time_password' => $validOtp
             ]);

        $postResponse->assertRedirect(route('admin.dashboard'));
        $postResponse->assertSessionHas('mfa_verified', true);
        $postResponse->assertSessionHas('mfa_verified_user_id', $user->id);
        $postResponse->assertSessionMissing('mfa_pending_user_id');
        $this->assertTrue(\Illuminate\Support\Facades\Auth::check(), 'User should be authenticated after valid MFA');

        $user->refresh();
        $this->actingAs($user)
             ->withSession(['mfa_verified' => true, 'mfa_verified_user_id' => $user->id, 'auth_session_version' => $user->auth_session_version])
             ->get('/admin')->assertOk();
    }

    public function test_mfa_verification_does_not_carry_over_to_a_new_session()
    {
        $user = $this->createUserWithMfa();

        // Simulate a previously verified session logging out
        $this->actingAs($user)
             ->withSession(['mfa_verified' => true, 'mfa_verified_user_id' => $user->id])
             ->post('/admin/logout');

        // Simulate a new session accessing dashboard
        $this->actingAs($user)->get('/admin')->assertRedirect('/admin/mfa/challenge');
    }

    public function test_invalid_totp_does_not_mark_session_as_verified()
    {
        $user = $this->createUserWithMfa();
        $invalidOtp = '000000';
        if ($invalidOtp === app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret)) {
            $invalidOtp = '111111';
        }

        $postResponse = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
            ])
             ->post('/admin/mfa/challenge', [
                 'one_time_password' => $invalidOtp
             ]);

        $postResponse->assertSessionMissing('mfa_verified');
        $postResponse->assertRedirect(); // should redirect back
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());

        // The user can still retry because pending session is kept intact
        $this->withSession([
            'mfa_pending_user_id' => $user->id,
            'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
        ])->get('/admin/mfa/challenge')->assertOk();
    }

    public function test_mfa_verification_endpoint_is_rate_limited()
    {
        $user = $this->createUserWithMfa();
        $invalidOtp = '000000';

        for ($i = 0; $i < 6; $i++) {
            $response = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
            ])->post('/admin/mfa/challenge', [
                'one_time_password' => $invalidOtp
            ]);
        }

        $response->assertStatus(429);
    }

    public function test_mfa_setup_verification_endpoint_is_rate_limited()
    {
        $user = $this->createUserWithoutMfa();

        $validSecretFormat = app('pragmarx.google2fa')->generateSecretKey();
        $invalidOtp = '000000';

        if ($invalidOtp === app('pragmarx.google2fa')->getCurrentOtp($validSecretFormat)) {
            $invalidOtp = '111111';
        }

        for ($i = 0; $i < 6; $i++) {
            $response = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
                'mfa_setup_secret' => $validSecretFormat
            ])->post(route('admin.mfa.verify'), [
                     'one_time_password' => $invalidOtp
                 ]);
        }

        $response->assertStatus(429);
    }

    public function test_browser_submitted_secret_cannot_override_session_secret()
    {
        $user = $this->createUserWithoutMfa();

        $serverSecret = app('pragmarx.google2fa')->generateSecretKey();
        $browserSecret = app('pragmarx.google2fa')->generateSecretKey();

        $validOtpForBrowserSecret = app('pragmarx.google2fa')->getCurrentOtp($browserSecret);

        $response = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
                'mfa_setup_secret' => $serverSecret
            ])
            ->post('/admin/mfa/verify', [
                'secret' => $browserSecret,
                'one_time_password' => $validOtpForBrowserSecret
            ]);

        $response->assertSessionHasErrors('one_time_password');

        $user->refresh();
        $this->assertNull($user->google2fa_secret);
    }

    public function test_successful_enrollment_uses_session_secret()
    {
        $user = $this->createUserWithoutMfa();

        $serverSecret = app('pragmarx.google2fa')->generateSecretKey();
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($serverSecret);

        $response = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
                'mfa_setup_secret' => $serverSecret
            ])
            ->post('/admin/mfa/verify', [
                'one_time_password' => $validOtp
            ]);

        $response->assertRedirect(route('admin.mfa.recovery.display'));

        $user->refresh();
        $this->assertEquals($serverSecret, $user->google2fa_secret);

        $rawUser = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotEquals($serverSecret, $rawUser->google2fa_secret);
    }

    public function test_pending_enrollment_secret_is_cleared_after_success()
    {
        $user = $this->createUserWithoutMfa();

        $serverSecret = app('pragmarx.google2fa')->generateSecretKey();
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($serverSecret);

        $response = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
                'mfa_setup_secret' => $serverSecret
            ])
            ->post('/admin/mfa/verify', [
                'one_time_password' => $validOtp
            ]);

        $response->assertSessionMissing('mfa_setup_secret');
    }

    public function test_failed_enrollment_preserves_pending_secret_for_retry()
    {
        $user = $this->createUserWithoutMfa();

        $serverSecret = app('pragmarx.google2fa')->generateSecretKey();

        $response = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
                'mfa_setup_secret' => $serverSecret
            ])
            ->post('/admin/mfa/verify', [
                'one_time_password' => '000000'
            ]);

        $response->assertSessionHas('mfa_setup_secret', $serverSecret);

        $user->refresh();
        $this->assertNull($user->google2fa_secret);
    }

    public function test_limiter_is_scoped_by_both_user_and_ip()
    {
        $user1 = $this->createUserWithoutMfa();
        $user2 = User::factory()->create();

        $serverSecret = app('pragmarx.google2fa')->generateSecretKey();

        // Use a unique limiter route for isolation or just hit the normal route.
        // It's the normal route we test here.
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '1.1.1.1'])
                ->withSession([
                    'mfa_pending_user_id' => $user1->id,
                    'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user1->auth_session_version,
                    'mfa_setup_secret' => $serverSecret
                ])
                ->post('/admin/mfa/verify', ['one_time_password' => '000000']);
        }

        // 6th attempt should be 429
        $response1 = $this->withServerVariables(['REMOTE_ADDR' => '1.1.1.1'])
            ->withSession([
                'mfa_pending_user_id' => $user1->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user1->auth_session_version,
                'mfa_setup_secret' => $serverSecret
            ])
            ->post('/admin/mfa/verify', ['one_time_password' => '000000']);
        $response1->assertStatus(429);

        // Different user, same IP should NOT be blocked
        $response2 = $this->withServerVariables(['REMOTE_ADDR' => '1.1.1.1'])
            ->withSession([
                'mfa_pending_user_id' => $user2->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user2->auth_session_version,
                'mfa_setup_secret' => $serverSecret
            ])
            ->post('/admin/mfa/verify', ['one_time_password' => '000000']);
        $response2->assertStatus(302); // redirect back with error

        // Same user, different IP should NOT be blocked
        $response3 = $this->withServerVariables(['REMOTE_ADDR' => '2.2.2.2'])
            ->withSession([
                'mfa_pending_user_id' => $user1->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user1->auth_session_version,
                'mfa_setup_secret' => $serverSecret
            ])
            ->post('/admin/mfa/verify', ['one_time_password' => '000000']);
        $response3->assertStatus(302);
    }

    public function test_mfa_secret_is_encrypted_at_rest()
    {
        $plaintextSecret = app('pragmarx.google2fa')->generateSecretKey();
        $user = $this->createUserWithMfa($plaintextSecret);

        $rawUser = DB::table('users')->where('id', $user->id)->first();

        $this->assertNotEquals($plaintextSecret, $rawUser->google2fa_secret, 'Raw database value still equals the plaintext MFA secret.');
        $this->assertEquals($plaintextSecret, $user->google2fa_secret, 'Eloquent model did not decrypt the secret properly.');
    }
    public function test_same_origin_mfa_verified_session_can_access_private_api()
    {
        $user = $this->createUserWithMfa();
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        $this->mockTurnstileSuccess();

        $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);

        $this->post('/admin/mfa/challenge', [
            'one_time_password' => $validOtp
        ]);

        $response = $this->withHeaders([
            'Referer' => config('app.url', 'http://localhost')
        ])->getJson('/api/v1/orang');

        $response->assertOk();
        $response->assertJsonMissing(['code' => 'MFA_REQUIRED']);
    }

    public function test_same_origin_password_only_session_cannot_access_private_api()
    {
        $user = $this->createUserWithMfa();

        $this->mockTurnstileSuccess();

        $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);

        $response = $this->withHeaders([
            'Referer' => config('app.url', 'http://localhost')
        ])->getJson('/api/v1/orang');

        $response->assertStatus(401);
        $response->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_public_api_does_not_require_stateful_authentication()
    {
        $response = $this->getJson('/api/v1/public/orang');

        $response->assertOk();
        $response->assertJsonMissing(['code' => 'MFA_REQUIRED']);
    }

    public function test_untrusted_origin_is_not_classified_as_stateful_by_sanctum()
    {
        $trustedRequest = \Illuminate\Http\Request::create('/api/v1/orang', 'GET');
        $trustedRequest->headers->set('referer', 'http://localhost/admin/orang');

        $untrustedRequest = \Illuminate\Http\Request::create('/api/v1/orang', 'GET');
        $untrustedRequest->headers->set('referer', 'http://untrusted-domain.com/admin/orang');

        $this->assertTrue(\Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::fromFrontend($trustedRequest));
        $this->assertFalse(\Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::fromFrontend($untrustedRequest));
    }

    public function test_session_version_mismatch_invalidates_session()
    {
        $user = $this->createUserWithMfa();

        // Simulate an older session version
        $oldVersion = $user->auth_session_version;
        $user->auth_session_version = $oldVersion + 1;
        $user->save();

        $response = $this->actingAs($user)
            ->withSession([
                'mfa_verified' => true,
                'mfa_verified_user_id' => $user->id,
                'auth_session_version' => $oldVersion
            ])
            ->get('/admin');

        $response->assertRedirect(route('admin.login'));
        $response->assertSessionHasErrors('login_id');
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());
    }

    public function test_mfa_cancel_clears_pending_state()
    {
        $user = $this->createUserWithMfa();

        $response = $this->withSession([
                'mfa_pending_user_id' => $user->id,
                'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
            ])
            ->post(route('admin.mfa.cancel'));

        $response->assertRedirect(route('admin.login'));
        $response->assertSessionMissing('mfa_pending_user_id');
    }

    public function test_pending_mfa_session_contains_no_sensitive_credentials()
    {
        $user = $this->createUserWithMfa();

        $this->mockTurnstileSuccess();

        $response = $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);

        $response->assertRedirect('/admin/mfa/challenge');

        $session = session()->all();
        $this->assertArrayNotHasKey('password', $session);
        $this->assertArrayNotHasKey('password_hash', $session);
        $this->assertArrayNotHasKey('one_time_password', $session);
        $this->assertArrayNotHasKey('secret', $session);
        $this->assertArrayNotHasKey('google2fa_secret', $session);
        $this->assertArrayNotHasKey('credentials', $session);

        // Ensure only pending keys and standard Laravel session keys exist
        $this->assertEquals($user->id, session('mfa_pending_user_id'));
        $this->assertNotNull(session('mfa_pending_at'));
    }

    public function test_expired_pending_mfa_session_is_rejected_and_cleared()
    {
        $user = $this->createUserWithMfa();

        // Exact boundary: 300 seconds (still valid)
        $this->withSession([
            'mfa_pending_user_id' => $user->id,
            'mfa_pending_at' => now()->subSeconds(300)->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
        ])->get('/admin/mfa/challenge')->assertOk();

        // Expired: 301 seconds
        $response = $this->withSession([
            'mfa_pending_user_id' => $user->id,
            'mfa_pending_at' => now()->subSeconds(301)->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
        ])->get('/admin/mfa/challenge');

        $response->assertRedirect('/admin/login');
        $response->assertSessionMissing('mfa_pending_user_id');
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());
    }

    public function test_inactive_pending_user_cannot_complete_mfa()
    {
        $user = $this->createUserWithMfa();
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        // Disable user before OTP submission
        $user->is_active = false;
        $user->save();

        $response = $this->withSession([
            'mfa_pending_user_id' => $user->id,
            'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
        ])->post('/admin/mfa/challenge', [
            'one_time_password' => $validOtp
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionMissing('mfa_pending_user_id');
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());

        $this->assertDatabaseMissing('log_sistem', [
            'user_id' => $user->id,
            'action' => 'LOGIN'
        ]);
    }

    public function test_request_cannot_override_pending_user_identity()
    {
        $userA = $this->createUserWithMfa();
        $userB = $this->createUserWithMfa();

        $validOtpForUserB = app('pragmarx.google2fa')->getCurrentOtp($userB->google2fa_secret);

        // Session belongs to user A, but request tries to supply user B's ID and OTP
        $response = $this->withSession([
            'mfa_pending_user_id' => $userA->id,
            'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $userA->auth_session_version,
        ])->post('/admin/mfa/challenge', [
            'id' => $userB->id,
            'user_id' => $userB->id,
            'username' => $userB->username,
            'email' => $userB->email,
            'one_time_password' => $validOtpForUserB
        ]);

        $response->assertRedirect(); // Should fail because OTP is invalid for user A
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());
        $response->assertSessionMissing('mfa_verified');
    }

    public function test_successful_first_time_enrollment_completes_authentication()
    {
        $user = $this->createUserWithoutMfa();
        $oldVersion = $user->auth_session_version;

        $this->mockTurnstileSuccess();

        $loginResponse = $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);
        $loginResponse->assertRedirect('/admin/mfa/setup');

        // Setup secret is generated server-side when hitting the setup page
        $setupResponse = $this->get('/admin/mfa/setup');
        $setupResponse->assertOk();
        $setupSecret = session('mfa_setup_secret');
        $this->assertNotNull($setupSecret);

        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($setupSecret);

        $verifyResponse = $this->post('/admin/mfa/verify', [
            'one_time_password' => $validOtp
        ]);

        $verifyResponse->assertRedirect(route('admin.mfa.recovery.display'));
        $this->assertTrue(\Illuminate\Support\Facades\Auth::check());
        $this->assertEquals($user->id, \Illuminate\Support\Facades\Auth::id());

        $user->refresh();
        $this->assertNotNull($user->google2fa_secret);

        // Ensure secret is encrypted
        $rawUser = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotEquals($setupSecret, $rawUser->google2fa_secret);

        // Pending state cleared, markers set
        $verifyResponse->assertSessionMissing('mfa_pending_user_id');
        $verifyResponse->assertSessionHas('mfa_verified', true);
        $verifyResponse->assertSessionHas('auth_session_version', $oldVersion + 1);
        $this->assertEquals($oldVersion + 1, $user->auth_session_version);

        // Test dashboard access
        $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version
        ])->get('/admin')->assertOk();

        // Ensure exact one LOGIN audit
        $this->assertDatabaseCount('log_sistem', 1);
        $this->assertDatabaseHas('log_sistem', [
            'user_id' => $user->id,
            'action' => 'LOGIN'
        ]);
    }

    public function test_password_only_attempt_does_not_invalidate_existing_verified_session()
    {
        $user = $this->createUserWithMfa();
        $originalVersion = $user->auth_session_version;

        // Session A is valid
        $sessionA = [
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $originalVersion
        ];

        // Session B (a new request with password only)
        $this->mockTurnstileSuccess();
        $responseB = $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);

        $responseB->assertRedirect('/admin/mfa/challenge');

        $user->refresh();
        $this->assertEquals($originalVersion, $user->auth_session_version);

        // Ensure Session A is still accepted (simulate a completely fresh request with Session A's cookie)
        \Illuminate\Support\Facades\Auth::logout();
        session()->flush();

        $responseA = $this->actingAs($user)->withSession($sessionA)->get('/admin');
        $responseA->assertOk();

        // No LOGIN recorded for session B yet
        $this->assertDatabaseCount('log_sistem', 0);
    }

    public function test_successful_mfa_in_new_session_replaces_previous_session()
    {
        $user = $this->createUserWithMfa();
        $originalVersion = $user->auth_session_version;

        // Session A is valid
        $sessionA = [
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $originalVersion
        ];

        // Session B (completes MFA)
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        // In Laravel tests, the session array is shared sequentially unless explicitly flushed.
        // We will simulate Session B directly completing MFA and getting authenticated.
        $responseB = $this->withSession([
            'mfa_pending_user_id' => $user->id,
            'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $user->auth_session_version,
        ])->post('/admin/mfa/challenge', [
            'one_time_password' => $validOtp
        ]);

        $responseB->assertRedirect(route('admin.dashboard'));
        $user->refresh();

        $this->assertEquals($originalVersion + 1, $user->auth_session_version);
        $newVersion = $user->auth_session_version;
        $responseB->assertSessionHas('auth_session_version', $newVersion);

        // Now simulate a request using Session A's old version state
        // We must manually log out the Auth facade to simulate a completely disjoint request cleanly
        // (because actingAs persists across requests in the test)
        \Illuminate\Support\Facades\Auth::logout();

        $responseA = $this->actingAs($user)->withSession($sessionA)->get('/admin');

        // Session A should be rejected
        $responseA->assertRedirect(route('admin.login'));
        $responseA->assertSessionHasErrors('login_id');
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());
    }

    public function test_stale_same_origin_session_returns_session_replaced()
    {
        $user = $this->createUserWithMfa();
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        $this->mockTurnstileSuccess();

        $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);

        $this->post('/admin/mfa/challenge', [
            'one_time_password' => $validOtp
        ]);

        $user->refresh();
        $user->auth_session_version += 1;
        $user->save();

        \Illuminate\Support\Facades\Auth::forgetUser();
        \Illuminate\Support\Facades\Auth::guard('web')->forgetUser();
        \Illuminate\Support\Facades\Auth::clearResolvedInstances();

        $response = $this->withHeaders([
            'Referer' => config('app.url', 'http://localhost')
        ])->getJson('/api/v1/orang');

        $response->assertStatus(401);
        $response->assertJson([
            'error' => 'Session replaced',
            'code' => 'SESSION_REPLACED'
        ]);
    }

    public function test_login_audit_is_recorded_exactly_once_after_successful_mfa()
    {
        $user = $this->createUserWithMfa();

        // 1. Password only
        $this->mockTurnstileSuccess();
        $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);
        $this->assertDatabaseCount('log_sistem', 0);

        // 2. Invalid OTP
        $invalidOtp = '000000';
        if ($invalidOtp === app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret)) {
            $invalidOtp = '111111';
        }
        $this->withSession([
            'mfa_pending_user_id' => $user->id,
            'mfa_pending_at' => now()->timestamp,
        ])->post('/admin/mfa/challenge', [
            'one_time_password' => $invalidOtp
        ]);
        $this->assertDatabaseCount('log_sistem', 0);

        // 3. Successful OTP
        $validOtp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);
        $this->withSession([
            'mfa_pending_user_id' => $user->id,
            'mfa_pending_at' => now()->timestamp,
        ])->post('/admin/mfa/challenge', [
            'one_time_password' => $validOtp
        ]);

        $this->assertDatabaseCount('log_sistem', 1);
        $log = DB::table('log_sistem')->first();
        $this->assertEquals($user->id, $log->user_id);
        $this->assertEquals('LOGIN', $log->action);

        // 4. Ensure no sensitive info in log
        $this->assertStringNotContainsString('password', json_encode($log->new_data) ?: '');
        $this->assertStringNotContainsString($user->google2fa_secret, json_encode($log->new_data) ?: '');
        $this->assertStringNotContainsString($validOtp, json_encode($log->new_data) ?: '');

        // 5. Revisiting dashboard does not record again
        $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version
        ])->get('/admin')->assertOk();

        $this->assertDatabaseCount('log_sistem', 1);
    }

    public function test_legacy_plaintext_secret_causes_decrypt_exception_on_login()
    {
        $user = \App\Models\User::factory()->create(['password' => bcrypt('password123')]);

        // 1. Simulate legacy plaintext secret using Query Builder (bypassing Eloquent mutators)
        \Illuminate\Support\Facades\DB::table('users')
            ->where('id', $user->id)
            ->update(['google2fa_secret' => 'JBSWY3DPEHPK3PXP']);

        // 2. We expect a DecryptException when Eloquent tries to read the encrypted cast
        $this->withoutExceptionHandling();
        $this->expectException(\Illuminate\Contracts\Encryption\DecryptException::class);

        $this->mockTurnstileSuccess();

        // 3. Attempt login
        $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);
    }

    public function test_empty_string_secret_causes_decrypt_exception_on_login()
    {
        $user = \App\Models\User::factory()->create(['password' => bcrypt('password123')]);

        // 1. Simulate broken empty string secret using Query Builder
        \Illuminate\Support\Facades\DB::table('users')
            ->where('id', $user->id)
            ->update(['google2fa_secret' => '']);

        // 2. We expect a DecryptException
        $this->withoutExceptionHandling();
        $this->expectException(\Illuminate\Contracts\Encryption\DecryptException::class);

        $this->mockTurnstileSuccess();

        // 3. Attempt login
        $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);
    }

    public function test_recovered_null_secret_requires_mfa_setup_and_maintains_security()
    {
        // 1. Create a recovered user with no secret and a specific auth_session_version
        $user = \App\Models\User::factory()->create([
            'password' => bcrypt('password123'),
            'google2fa_secret' => null,
            'auth_session_version' => 2,
        ]);

        $this->mockTurnstileSuccess();

        // 2. Login with correct password
        $response = $this->post(route('admin.login'), [
            'login_id' => $user->username,
            'password' => 'password123',
            'cf-turnstile-response' => 'TOKEN'
        ]);

        // 3. Should redirect to MFA setup (not challenge or dashboard)
        $response->assertRedirect(route('admin.mfa.setup'));

        // 4. Session should have mfa_pending_session_version matching user's incremented version
        $response->assertSessionHas('mfa_pending_session_version', 2);

        // 5. User is NOT fully authenticated yet
        $this->assertFalse(auth()->check());
    }
}
