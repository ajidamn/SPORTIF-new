<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Feature\Auth\Concerns\MocksTurnstile;
use App\Models\User;
use App\Models\Ticket;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\LogSistem;

class AdminMfaResetTest extends TestCase
{
    use MocksTurnstile;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Clear rate limiter cache
        \Illuminate\Support\Facades\RateLimiter::clear('mfa-admin-reset');

        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'SuperAdmin', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin Instansi', 'guard_name' => 'web']);
    }

    protected function createSuperAdmin()
    {
        $admin = User::factory()->create([
            'username' => 'superadmin',
            'password' => Hash::make('password123'),
            'google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey(),
            'auth_session_version' => 1,
            'is_active' => true,
        ]);
        $admin->assignRole('SuperAdmin');
        return $admin;
    }

    protected function createUserWithMfa()
    {
        $user = User::factory()->create([
            'username' => 'targetuser_' . uniqid(),
            'password' => Hash::make('password123'),
            'google2fa_secret' => app('pragmarx.google2fa')->generateSecretKey(),
            'auth_session_version' => 1,
            'is_active' => true,
        ]);
        $user->assignRole('Admin Instansi');

        DB::table('mfa_recovery_codes')->insert([
            ['user_id' => $user->id, 'code_hash' => Hash::make('code1'), 'used_at' => null],
            ['user_id' => $user->id, 'code_hash' => Hash::make('code2'), 'used_at' => null],
        ]);

        return $user;
    }

    public function test_authorized_superadmin_can_reset_another_user_through_valid_ticket()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'password123',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        $response->assertSessionHas('success');

        $target->refresh();
        $this->assertNull($target->google2fa_secret);
        $this->assertEquals(2, $target->auth_session_version);
        $this->assertDatabaseMissing('mfa_recovery_codes', ['user_id' => $target->id]);

        $this->assertTrue($target->is_active);
        $this->assertTrue(Hash::check('password123', $target->password));
        $this->assertTrue($target->hasRole('Admin Instansi'));

        $this->assertDatabaseHas('log_sistem', [
            'action' => 'MFA_ADMIN_RESET',
        ]);

        \Illuminate\Support\Facades\Auth::logout();

        // Prove that a previously authenticated target session is rejected
        $targetSession = [
            'mfa_verified' => true,
            'mfa_verified_user_id' => $target->id,
            'mfa_verified_at' => now()->subMinutes(10),
            'auth_session_version' => 1,
        ];

        $rejectionResponse = $this->actingAs($target)->withSession($targetSession)->get('/admin');
        $rejectionResponse->assertRedirect(route('admin.login'));
        // $rejectionResponse->assertSessionHasErrors('login_id');
        $this->assertFalse(\Illuminate\Support\Facades\Auth::check());
    }

    public function test_guest_is_rejected()
    {
        $target = $this->createUserWithMfa();
        $response = $this->post(route('admin.users.mfa.reset', $target->id), []);
        $response->assertRedirect(route('admin.login'));
    }

    public function test_non_superadmin_is_rejected()
    {
        $user1 = $this->createUserWithMfa();
        $target = $this->createUserWithMfa();

        $response = $this->actingAs($user1)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user1->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $user1->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), []);

        $response->assertStatus(403);
    }

    public function test_mfa_unverified_actor_is_rejected()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $response = $this->actingAs($admin)->withSession([
            // mfa_verified is missing
        ])->post(route('admin.users.mfa.reset', $target->id), []);

        $response->assertRedirect(route('admin.mfa.challenge'));
    }

    public function test_stale_actor_session_is_rejected()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => 999, // stale version
        ])->post(route('admin.users.mfa.reset', $target->id), []);

        $response->assertRedirect(route('admin.login'));
    }

    public function test_self_reset_is_rejected()
    {
        $admin = $this->createSuperAdmin();

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $admin->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $admin->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'password123',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        $response->assertSessionHas('error', 'Anda tidak dapat mereset MFA untuk diri sendiri.');
        $admin->refresh();
        $this->assertNotNull($admin->google2fa_secret);
    }

    public function test_wrong_password_leaves_target_unchanged()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'wrongpassword',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        $response->assertSessionHasErrors('current_password');
        $target->refresh();
        $this->assertNotNull($target->google2fa_secret);
    }

    public function test_wrong_totp_leaves_target_unchanged()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'password123',
            'one_time_password' => '000000',
            'identity_verified' => '1',
        ]);

        $response->assertSessionHasErrors('one_time_password');
        $target->refresh();
        $this->assertNotNull($target->google2fa_secret);
    }

    public function test_missing_reason_leaves_target_unchanged()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'current_password' => 'password123',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        $response->assertSessionHasErrors('alasan');
        $target->refresh();
        $this->assertNotNull($target->google2fa_secret);
    }

    public function test_missing_review_confirmation_leaves_target_unchanged()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'password123',
            'one_time_password' => $otp,
        ]);

        $response->assertSessionHasErrors('identity_verified');
        $target->refresh();
        $this->assertNotNull($target->google2fa_secret);
    }

    public function test_request_target_tampering_cannot_reset_another_account()
    {
        $admin = $this->createSuperAdmin();
        $target1 = $this->createUserWithMfa();
        $target2 = $this->createUserWithMfa();

        // Ticket belongs to target1
        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target1->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        // Try to reset target2 using target1's ticket
        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target2->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'password123',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        $response->assertSessionHas('error');
        $target2->refresh();
        $this->assertNotNull($target2->google2fa_secret);
    }

    public function test_repeated_invalid_administrative_attempts_are_rate_limited()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->withSession([
                'mfa_verified' => true,
                'mfa_verified_user_id' => $admin->id,
                'mfa_verified_at' => now(),
                'auth_session_version' => $admin->auth_session_version,
            ])->post(route('admin.users.mfa.reset', $target->id), [
                'ticket_id' => $ticket->id,
                'alasan' => 'Lupa HP',
                'current_password' => 'wrongpassword',
                'one_time_password' => '000000',
                'identity_verified' => '1',
            ]);
        }

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'wrongpassword',
            'one_time_password' => '000000',
            'identity_verified' => '1',
        ]);

        $response->assertStatus(429); // Too many requests
    }

    public function test_pre_reset_pending_challenge_flows_are_rejected()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();
        $originalSecret = $target->google2fa_secret;

        // Pending session
        $pendingSession = [
            'mfa_pending_user_id' => $target->id,
            'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $target->auth_session_version,
            'mfa_setup_secret' => 'SECRET123'
        ];

        // Do reset
        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'password123',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        \Illuminate\Support\Facades\Auth::logout();

        // Attempt challenge with original pending session
        $challengeOtp = app('pragmarx.google2fa')->getCurrentOtp($originalSecret);
        $response = $this->withSession($pendingSession)
                         ->post(route('admin.mfa.challenge.verify'), [
                             'one_time_password' => $challengeOtp,
                         ]);

        $response->assertRedirect(route('admin.login')); // Rejected because version mismatch
        $this->assertNull(session('mfa_pending_user_id')); // Cleared
    }

    public function test_audit_failure_rolls_back_entire_transaction()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();

        $originalSecret = $target->google2fa_secret;
        $originalVersion = $target->auth_session_version;

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        // Kegagalan audit dipaksa lewat event model, bukan dengan menghapus
        // tabelnya. DDL seperti Schema::drop() memicu commit implisit pada
        // MySQL/MariaDB, sehingga transaksi sudah terlanjur tersimpan dan tes
        // ini dulu hanya dapat berjalan di sqlite. Yang diuji tetap sama:
        // penulisan audit yang gagal harus membatalkan seluruh transaksi.
        \App\Models\LogSistem::creating(function () {
            throw new \RuntimeException('Penulisan audit sengaja digagalkan oleh pengujian.');
        });

        $response = $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Lupa HP',
            'current_password' => 'password123',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('Terjadi kesalahan saat memproses reset MFA', session('error'));

        $target->refresh();
        $this->assertEquals($originalSecret, $target->google2fa_secret);
        $this->assertEquals($originalVersion, $target->auth_session_version);
        $this->assertDatabaseHas('mfa_recovery_codes', ['user_id' => $target->id]);
    }

    public function test_pre_reset_pending_enrollment_and_recovery_flows_are_rejected()
    {
        $admin = $this->createSuperAdmin();
        $target = $this->createUserWithMfa();
        $originalVersion = $target->auth_session_version;
        $newSecret = app('pragmarx.google2fa')->generateSecretKey();

        $pendingSession = [
            'mfa_pending_user_id' => $target->id,
            'mfa_pending_at' => now()->timestamp,
            'mfa_pending_session_version' => $originalVersion,
            'mfa_setup_secret' => $newSecret,
        ];

        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-TEST',
            'user_id' => $target->id,
            'judul' => 'Reset',
            'kategori' => 'Reset Password',
            'deskripsi' => 'Test',
            'status' => 'open',
        ]);

        $otp = app('pragmarx.google2fa')->getCurrentOtp($admin->google2fa_secret);

        $this->actingAs($admin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $admin->id,
            'auth_session_version' => $admin->auth_session_version,
        ])->post(route('admin.users.mfa.reset', $target->id), [
            'ticket_id' => $ticket->id,
            'alasan' => 'Reset MFA',
            'current_password' => 'password123',
            'one_time_password' => $otp,
            'identity_verified' => '1',
        ]);

        \Illuminate\Support\Facades\Auth::logout();

        // 1. Pending Enrollment
        $enrollmentOtp = app('pragmarx.google2fa')->getCurrentOtp($newSecret);
        $enrollResponse = $this->withSession($pendingSession)
             ->post(route('admin.mfa.verify'), ['one_time_password' => $enrollmentOtp]);

        $enrollResponse->assertRedirect(route('admin.login'));

        // 2. Pending Recovery
        $recoveryResponse = $this->withSession($pendingSession)
             ->post(route('admin.mfa.recovery.verify'), ['recovery_code' => 'TEST-CODE-1234']);

        $recoveryResponse->assertRedirect(route('admin.login'));
    }
}
