<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Feature\Auth\Concerns\MocksTurnstile;
use App\Models\LogSistem;

class MfaRecoveryCodeSecurityTest extends TestCase
{
    use MocksTurnstile;

    use RefreshDatabase;

    protected function createUserWithMfa($secret = null): User
    {
        if (!$secret) {
            $secret = app('pragmarx.google2fa')->generateSecretKey();
        }

        $user = User::factory()->create();
        $user->forceFill(['google2fa_secret' => $secret])->save();
        return $user;
    }

    protected function createPendingMfaState(User $user)
    {
        $this->mockTurnstileSuccess();
        $this->post('/admin/login', [
            'login_id' => $user->username,
            'password' => 'password',
            'cf-turnstile-response' => 'VALID_TOKEN'
        ]);
    }

    public function test_initial_enrollment_generates_exactly_eight_unique_codes()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $secret = app('pragmarx.google2fa')->generateSecretKey();
        $this->withSession(['mfa_setup_secret' => $secret]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($secret);

        $response = $this->post('/admin/mfa/verify', [
            'one_time_password' => $otp
        ]);

        $response->assertSessionHas('recovery_codes');
        $codes = session('recovery_codes');

        $this->assertIsArray($codes);
        $this->assertCount(8, $codes);
        $this->assertEquals(8, count(array_unique($codes)), 'Codes must be unique');

        $dbCodesCount = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count();
        $this->assertEquals(8, $dbCodesCount);
    }

    public function test_displayed_codes_follow_intended_format()
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $secret = app('pragmarx.google2fa')->generateSecretKey();
        $this->withSession(['mfa_setup_secret' => $secret]);
        $otp = app('pragmarx.google2fa')->getCurrentOtp($secret);

        $response = $this->post('/admin/mfa/verify', ['one_time_password' => $otp]);
        $codes = session('recovery_codes') ?? [];

        if (empty($codes)) {
            $this->fail('Recovery codes not generated in session');
        }

        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code);
        }
    }

    public function test_raw_database_rows_never_equal_plaintext_codes()
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $secret = app('pragmarx.google2fa')->generateSecretKey();
        $this->withSession(['mfa_setup_secret' => $secret]);
        $otp = app('pragmarx.google2fa')->getCurrentOtp($secret);

        $this->post('/admin/mfa/verify', ['one_time_password' => $otp]);
        $codes = session('recovery_codes') ?? [];

        if (empty($codes)) {
            $this->fail('Recovery codes not generated in session');
        }

        $dbCodes = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->pluck('code_hash')->toArray();
        $this->assertNotEmpty($dbCodes);

        foreach ($codes as $plaintext) {
            $this->assertNotContains($plaintext, $dbCodes);
            $foundMatch = false;
            foreach ($dbCodes as $hash) {
                if (Hash::check($plaintext, $hash)) {
                    $foundMatch = true;
                    break;
                }
            }
            $this->assertTrue($foundMatch, "Hash for plaintext code not found in DB");
        }
    }

    public function test_user_json_serialization_never_exposes_code_hashes()
    {
        $user = $this->createUserWithMfa();

        // Assume user has codes generated in DB
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make('AAAA-BBBB-CCCC'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $json = $user->toJson();
        $this->assertStringNotContainsString('mfa_recovery_codes', $json);
        $this->assertStringNotContainsString('code_hash', $json);

        $array = $user->toArray();
        $this->assertArrayNotHasKey('recovery_codes', $array);
        $this->assertArrayNotHasKey('mfa_recovery_codes', $array);
    }

    public function test_plaintext_codes_are_displayed_only_once()
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $secret = app('pragmarx.google2fa')->generateSecretKey();
        $this->withSession(['mfa_setup_secret' => $secret]);
        $otp = app('pragmarx.google2fa')->getCurrentOtp($secret);

        $response = $this->post('/admin/mfa/verify', ['one_time_password' => $otp]);
        $response->assertSessionHas('recovery_codes');

        // Flush session logic to simulate next request
        $response2 = $this->get('/admin');
        $response2->assertSessionMissing('recovery_codes');
    }

    public function test_refreshing_display_page_cannot_reveal_codes_again()
    {
        $user = User::factory()->create();
        $user->refresh();
        $this->actingAs($user);
        $secret = app('pragmarx.google2fa')->generateSecretKey();
        $this->withSession(['mfa_setup_secret' => $secret]);
        $otp = app('pragmarx.google2fa')->getCurrentOtp($secret);

        $response = $this->post('/admin/mfa/verify', ['one_time_password' => $otp]);

        // Simulating the redirect target where the codes are flashed
        $redirectUrl = $response->headers->get('Location');
        if (!$redirectUrl) $this->fail('Did not redirect after MFA setup');

        $codes = session('recovery_codes');
        $user->refresh();
        $this->actingAs($user)->withSession(['mfa_verified' => true, 'mfa_verified_user_id' => $user->id, 'auth_session_version' => $user->auth_session_version]);

        $this->get($redirectUrl)->assertSee($codes[0]); // Check actual code

        // Refresh
        $this->get($redirectUrl)->assertDontSee($codes[0]);
    }

    public function test_recovery_cannot_begin_without_valid_password_first_pending_state()
    {
        $user = $this->createUserWithMfa();

        $response = $this->post('/admin/mfa/recovery', [
            'recovery_code' => 'AAAA-BBBB-CCCC'
        ]);

        $response->assertRedirect('/admin/login');
        $this->assertFalse(auth()->guard('web')->check());
    }

    public function test_valid_unused_recovery_code_completes_authentication()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);

        $response = $this->post('/admin/mfa/recovery', [
            'recovery_code' => $code
        ]);

        $response->assertRedirect('/admin');
        $this->assertTrue(auth()->guard('web')->check());
        $this->assertEquals($user->id, auth()->guard('web')->id());
    }

    public function test_successful_recovery_clears_pending_state()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);
        $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $this->assertNull(session('mfa_pending_user_id'));
    }

    public function test_successful_recovery_sets_normal_mfa_markers()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);
        $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $this->assertTrue(session('mfa_verified', false));
    }

    public function test_successful_recovery_advances_auth_session_version_exactly_once()
    {
        $user = $this->createUserWithMfa();
        $initialVersion = $user->auth_session_version;

        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);
        $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $user->refresh();
        $this->assertEquals($initialVersion + 1, $user->auth_session_version);
        $this->assertEquals($initialVersion + 1, session('auth_session_version'));
    }

    public function test_successful_recovery_records_sanitized_audit_event()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);
        $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $log = LogSistem::where('user_id', $user->id)->where('action', 'LOGIN')->latest()->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('recovery', strtolower($log->description));
        $this->assertStringNotContainsString($code, $log->description);
    }

    public function test_used_recovery_code_cannot_be_reused()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'used_at' => now(), // Already used
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);
        $response = $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $response->assertSessionHasErrors();
        $this->assertFalse(auth()->guard('web')->check());
    }

    public function test_invalid_recovery_code_cannot_authenticate()
    {
        $user = $this->createUserWithMfa();
        $this->createPendingMfaState($user);

        $response = $this->post('/admin/mfa/recovery', [
            'recovery_code' => 'INVALID-CODE'
        ]);

        $response->assertSessionHasErrors();
        $this->assertNull(session()->getOldInput('recovery_code'));
        $this->assertFalse(auth()->guard('web')->check());
    }

    public function test_invalid_recovery_code_does_not_create_login_audit()
    {
        $user = $this->createUserWithMfa();
        $this->createPendingMfaState($user);

        $initialLogCount = LogSistem::where('user_id', $user->id)->where('action', 'LOGIN')->count();

        $this->post('/admin/mfa/recovery', ['recovery_code' => 'INVALID-CODE']);

        $finalLogCount = LogSistem::where('user_id', $user->id)->where('action', 'LOGIN')->count();
        $this->assertEquals($initialLogCount, $finalLogCount);
    }

    public function test_expired_pending_state_cannot_use_recovery_code()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);

        // Expire the pending state
        session(['mfa_pending_at' => now()->subMinutes(10)->timestamp]);

        $response = $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $response->assertRedirect('/admin/login');
        $this->assertFalse(auth()->guard('web')->check());
    }

    public function test_request_parameters_cannot_replace_pending_user_identity()
    {
        $user = $this->createUserWithMfa();
        $attacker = $this->createUserWithMfa();

        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $attacker->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user); // Attacker logs in as victim

        $response = $this->post('/admin/mfa/recovery', [
            'recovery_code' => $code, // Attacker uses their own code
            'user_id' => $attacker->id // Try to trick the system
        ]);

        $response->assertSessionHasErrors();
        $this->assertFalse(auth()->guard('web')->check());
    }

    public function test_inactive_or_deleted_pending_user_cannot_recover_access()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);

        $user->is_active = 0; // Or whatever active column logic SPORTIF uses
        $user->save();

        $response = $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        // Could redirect to login or show error depending on logic
        $this->assertFalse(auth()->guard('web')->check());
    }

    public function test_repeated_invalid_recovery_attempts_receive_http_429()
    {
        $user = $this->createUserWithMfa();
        $this->createPendingMfaState($user);

        for ($i = 0; $i < 6; $i++) {
            $response = $this->post('/admin/mfa/recovery', ['recovery_code' => 'INVALID-CODE']);
        }

        $response->assertStatus(429);
    }

    public function test_limiter_is_scoped_by_pending_user_id_and_ip()
    {
        $user1 = $this->createUserWithMfa();
        $user2 = $this->createUserWithMfa();

        // User 1 exhausts their limit
        $this->createPendingMfaState($user1);
        for ($i = 0; $i < 6; $i++) {
            $this->post('/admin/mfa/recovery', ['recovery_code' => 'INVALID-CODE']);
        }
        $this->post('/admin/mfa/recovery', ['recovery_code' => 'INVALID-CODE'])->assertStatus(429);

        // User 2 from the same IP should still be able to try, OR if IP is shared, then User 2 from different IP
        // Actually, if it's user ID *plus* IP, another user from the same IP should NOT be blocked if user_id is part of the key.
        // But if they are just blocked by IP, then it fails the requirement.

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

        // Re-simulate pending state for user 2
        $this->createPendingMfaState($user2);
        $response = $this->post('/admin/mfa/recovery', ['recovery_code' => 'INVALID-CODE']);

        $response->assertStatus(302); // Not 429! Should just be a normal error redirect
    }

    public function test_sequential_reuse_of_recovery_code_is_rejected()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // SQLite cannot faithfully test row-level locking natively in tests like this.
        // We will assert the expected outcome logically, though a true concurrent HTTP test
        // would require PCNTL forks or MySQL with locking read.
        // We simulate consumption logic:
        $this->createPendingMfaState($user);

        // Request 1
        $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);
        $this->assertTrue(auth()->guard('web')->check());

        // Logout
        auth()->guard('web')->logout();
        session()->flush();

        // Request 2 (simulating a delayed concurrent request that bypasses check but fails update)
        $this->createPendingMfaState($user);
        $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $this->assertFalse(auth()->guard('web')->check());

        // Also assert that `used_at` is set
        $usedCount = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->whereNotNull('used_at')->count();
        $this->assertEquals(1, $usedCount);
    }

    public function test_generating_new_set_invalidates_all_old_unused_codes()
    {
        $user = $this->createUserWithMfa();
        DB::table('mfa_recovery_codes')->insert([
            ['user_id' => $user->id, 'code_hash' => Hash::make('AAAA'), 'used_at' => null, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $user->id, 'code_hash' => Hash::make('BBBB'), 'used_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        $this->post('/admin/mfa/recovery/generate', [
            'current_password' => 'password',
            'one_time_password' => $otp
        ]);

        $deletedOrUsedOldCodesCount = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count();
        $this->assertEquals(8, $deletedOrUsedOldCodesCount);
    }

    public function test_regeneration_requires_recent_password_confirmation()
    {
        $user = $this->createUserWithMfa();

        for ($i=0; $i<8; $i++) {
            DB::table('mfa_recovery_codes')->insert([
                'user_id' => $user->id,
                'code_hash' => Hash::make("CODE-$i"),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $originalCodes = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->get();
        $initialSessionVersion = $user->auth_session_version;
        $initialAuditCount = LogSistem::where('user_id', $user->id)->where('action', 'MFA_RECOVERY_CODES_REGENERATED')->count();

        $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        $response = $this->post('/admin/mfa/recovery/generate', [
            'current_password' => 'wrong-password',
            'one_time_password' => $otp
        ]);

        $response->assertSessionHasErrors(['current_password']);
        $this->assertNull(session()->getOldInput('current_password'));
        $this->assertNull(session()->getOldInput('one_time_password'));

        $user->refresh();
        $this->assertEquals($initialSessionVersion, $user->auth_session_version);
        $this->assertEquals($initialAuditCount, LogSistem::where('user_id', $user->id)->where('action', 'MFA_RECOVERY_CODES_REGENERATED')->count());

        $currentCodes = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->get();
        $this->assertEquals($originalCodes->pluck('id'), $currentCodes->pluck('id'));
        $this->assertEquals($originalCodes->pluck('code_hash'), $currentCodes->pluck('code_hash'));
        $this->assertEquals($originalCodes->pluck('used_at'), $currentCodes->pluck('used_at'));
    }

    public function test_regeneration_requires_fresh_valid_totp()
    {
        $user = $this->createUserWithMfa();

        for ($i=0; $i<8; $i++) {
            DB::table('mfa_recovery_codes')->insert([
                'user_id' => $user->id,
                'code_hash' => Hash::make("CODE-$i"),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $originalCodes = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->get();
        $initialSessionVersion = $user->auth_session_version;
        $initialAuditCount = LogSistem::where('user_id', $user->id)->where('action', 'MFA_RECOVERY_CODES_REGENERATED')->count();

        $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);

        $response = $this->post('/admin/mfa/recovery/generate', [
            'current_password' => 'password',
            'one_time_password' => '000000' // Invalid
        ]);

        $response->assertSessionHasErrors(['one_time_password']);
        $this->assertNull(session()->getOldInput('current_password'));
        $this->assertNull(session()->getOldInput('one_time_password'));

        $user->refresh();
        $this->assertEquals($initialSessionVersion, $user->auth_session_version);
        $this->assertEquals($initialAuditCount, LogSistem::where('user_id', $user->id)->where('action', 'MFA_RECOVERY_CODES_REGENERATED')->count());

        $currentCodes = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->get();
        $this->assertEquals($originalCodes->pluck('id'), $currentCodes->pluck('id'));
        $this->assertEquals($originalCodes->pluck('code_hash'), $currentCodes->pluck('code_hash'));
        $this->assertEquals($originalCodes->pluck('used_at'), $currentCodes->pluck('used_at'));
    }

    public function test_regeneration_displays_new_plaintext_codes_only_once()
    {
        $user = $this->createUserWithMfa();
        $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);

        $response = $this->post('/admin/mfa/recovery/generate', [
            'current_password' => 'password',
            'one_time_password' => $otp
        ]);

        $response->assertSessionHas('recovery_codes');

        // Simulate visiting the display page and it pulling from session
        $this->get('/admin/mfa/recovery/display')->assertOk();
        $this->get('/admin/mfa/recovery/display')->assertRedirect('/admin');
    }

    public function test_recovery_codes_and_hashes_are_absent_from_logsistem_payloads()
    {
        $user = $this->createUserWithMfa();
        $code = 'AAAA-BBBB-CCCC';
        DB::table('mfa_recovery_codes')->insert([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPendingMfaState($user);
        $this->post('/admin/mfa/recovery', ['recovery_code' => $code]);

        $logs = LogSistem::all();
        foreach ($logs as $log) {
            $this->assertStringNotContainsString($code, $log->description);
            $this->assertStringNotContainsString('code_hash', $log->description);
        }
    }

    public function test_existing_totp_login_remains_functional()
    {
        $user = $this->createUserWithMfa();
        $this->createPendingMfaState($user);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($user->google2fa_secret);
        $response = $this->post('/admin/mfa/challenge', [
            'one_time_password' => $otp
        ]);

        $response->assertRedirect('/admin');
        $this->assertTrue(auth()->guard('web')->check());
    }

    public function test_guest_with_fabricated_flash_data_cannot_view_codes()
    {
        $this->withSession([
            'recovery_codes' => ['AAAA'],
            'recovery_codes_generated' => true,
            'recovery_codes_user_id' => 999
        ]);

        $this->get('/admin/mfa/recovery/display')->assertRedirect('/admin/login');
    }

    public function test_authenticated_but_unverified_session_cannot_view_codes_or_regenerate()
    {
        $user = $this->createUserWithMfa();
        $this->actingAs($user)->withSession([
            'recovery_codes' => ['AAAA'],
            'recovery_codes_generated' => true,
            'recovery_codes_user_id' => $user->id
        ]);

        $this->get('/admin/mfa/recovery/display')->assertRedirect('/admin/mfa/challenge');
        $this->post('/admin/mfa/recovery/generate', [
            'current_password' => 'password',
            'one_time_password' => '123456'
        ])->assertRedirect('/admin/mfa/challenge');
    }

    public function test_stale_session_cannot_view_codes_or_regenerate()
    {
        $user = $this->createUserWithMfa();
        $this->actingAs($user)->withSession([
            'recovery_codes' => ['AAAA'],
            'recovery_codes_generated' => true,
            'recovery_codes_user_id' => $user->id,
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version - 1 // Stale!
        ]);

        $this->get('/admin/mfa/recovery/display')->assertRedirect('/admin/login');
        $this->post('/admin/mfa/recovery/generate', [
            'current_password' => 'password',
            'one_time_password' => '123456'
        ])->assertRedirect('/admin/login');
    }

    public function test_user_cannot_view_payload_generated_for_another_user()
    {
        $userA = $this->createUserWithMfa();
        $userB = $this->createUserWithMfa();

        $this->actingAs($userB)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $userB->id,
            'auth_session_version' => $userB->auth_session_version,
            'recovery_codes' => ['AAAA'],
            'recovery_codes_generated' => true,
            'recovery_codes_user_id' => $userA->id // Payload for User A
        ]);

        $this->get('/admin/mfa/recovery/display')->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/mfa/recovery/display')->assertSessionHas('error', 'Akses ditolak.');
    }

    public function test_valid_owner_sees_codes_once_and_payload_is_consumed_with_no_store_header()
    {
        $user = $this->createUserWithMfa();
        $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
            'recovery_codes' => ['AAAA-BBBB-CCCC'],
            'recovery_codes_generated' => true,
            'recovery_codes_user_id' => $user->id
        ]);

        $response = $this->get('/admin/mfa/recovery/display');
        $response->assertOk();
        $response->assertSee('AAAA-BBBB-CCCC');
        $response->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private');

        $this->get('/admin/mfa/recovery/display')->assertRedirect(route('admin.dashboard'));
    }
}
