<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Services\MfaAuthenticationService;
use App\Services\MfaRecoveryCodeService;

class MfaController extends Controller
{
    protected MfaAuthenticationService $authService;
    protected MfaRecoveryCodeService $recoveryService;

    public function __construct(MfaAuthenticationService $authService, MfaRecoveryCodeService $recoveryService)
    {
        $this->authService = $authService;
        $this->recoveryService = $recoveryService;
    }
    protected function resolvePendingUser(Request $request)
    {
        if (Auth::check()) {
            return Auth::user();
        }

        $pendingUserId = session('mfa_pending_user_id');
        $pendingAt = session('mfa_pending_at');
        $pendingVersion = session('mfa_pending_session_version');

        if (!$pendingUserId || !$pendingAt || now()->timestamp - $pendingAt > 300 || $pendingVersion === null) {
            $this->clearPendingState();
            return null;
        }

        $user = User::find($pendingUserId);
        if (!$user || !$user->is_active || (int)$user->auth_session_version !== (int)$pendingVersion) {
            $this->clearPendingState();
            return null;
        }

        return $user;
    }

    protected function clearPendingState()
    {
        session()->forget([
            'mfa_pending_user_id',
            'mfa_pending_at',
            'mfa_pending_remember',
            'mfa_intended_url',
            'mfa_setup_secret',
            'mfa_pending_session_version'
        ]);
    }

    public function setup(Request $request)
    {
        $user = $this->resolvePendingUser($request);
        if (!$user) {
            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['error' => 'Sesi tidak valid'], 401)
                : redirect()->route('admin.login')->withErrors(['login_id' => 'Sesi login tidak valid atau telah kedaluwarsa.']);
        }
        if ($user->google2fa_secret) {
            return redirect()->route('admin.dashboard');
        }

        $google2fa = app('pragmarx.google2fa');

        $secret = session('mfa_setup_secret', function () use ($google2fa) {
            $newSecret = $google2fa->generateSecretKey();
            session(['mfa_setup_secret' => $newSecret]);
            return $newSecret;
        });

        $qrCodeUrl = $google2fa->getQRCodeInline(
            config('app.name'),
            $user->email,
            $secret
        );

        return view('admin.auth.mfa_setup', compact('qrCodeUrl'));
    }

    public function verifySetup(Request $request)
    {
        $request->validate([
            'one_time_password' => 'required|digits:6',
        ]);

        $user = $this->resolvePendingUser($request);
        if (!$user) {
            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['error' => 'Sesi tidak valid'], 401)
                : redirect()->route('admin.login')->withErrors(['login_id' => 'Sesi login tidak valid atau telah kedaluwarsa.']);
        }

        $secret = session('mfa_setup_secret');

        if (!$secret) {
            return back()->withErrors(['one_time_password' => 'Sesi setup tidak valid. Silakan ulangi.']);
        }

        $google2fa = app('pragmarx.google2fa');
        $valid = false;

        try {
            $valid = $google2fa->verifyKey($secret, $request->one_time_password);
        } catch (\Exception $e) {
            $valid = false;
        }

        if ($valid) {
            $success = $this->authService->completeAuthentication($user, 'setup', session('mfa_pending_remember', false), function ($lockedUser) use ($secret) {
                $lockedUser->google2fa_secret = $secret;
                $lockedUser->save();
            }, session('mfa_pending_session_version'));

            if (!$success) {
                return back()->withErrors(['one_time_password' => 'Sesi tidak valid atau telah diganti. Silakan login kembali.']);
            }

            $codes = $this->recoveryService->generateForUser($user);
            session()->flash('recovery_codes', $codes);
            session()->flash('recovery_codes_generated', true);
            session()->flash('recovery_codes_user_id', $user->id);

            return redirect()->route('admin.mfa.recovery.display');
        }

        return back()->withErrors(['one_time_password' => 'Kode OTP salah. Silakan coba lagi.']);
    }

    public function challenge(Request $request)
    {
        $user = $this->resolvePendingUser($request);
        if (!$user) {
            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['error' => 'Sesi tidak valid'], 401)
                : redirect()->route('admin.login')->withErrors(['login_id' => 'Sesi login tidak valid atau telah kedaluwarsa.']);
        }

        if (!$user->google2fa_secret) {
            return redirect()->route('admin.mfa.setup');
        }

        if (session('mfa_verified') && session('mfa_verified_user_id') === $user->id) {
            $intended = session()->pull('mfa_intended_url', route('admin.dashboard'));
            return redirect()->to($intended);
        }

        return view('admin.auth.mfa_challenge');
    }

    public function verifyChallenge(Request $request)
    {
        $request->validate([
            'one_time_password' => 'required|digits:6',
        ]);

        $user = $this->resolvePendingUser($request);
        if (!$user || !$user->google2fa_secret) {
            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['error' => 'Sesi tidak valid'], 401)
                : redirect()->route('admin.login')->withErrors(['login_id' => 'Sesi login tidak valid atau telah kedaluwarsa.']);
        }

        $google2fa = app('pragmarx.google2fa');
        $valid = false;

        try {
            $valid = $google2fa->verifyKey($user->google2fa_secret, $request->one_time_password);
        } catch (\Exception $e) {
            $valid = false;
        }

        if ($valid) {
            $success = $this->authService->completeAuthentication($user, 'totp', session('mfa_pending_remember', false), null, session('mfa_pending_session_version'));
            if (!$success) {
                return back()->withErrors(['one_time_password' => 'Sesi tidak valid atau telah diganti. Silakan login kembali.']);
            }
            $intended = session()->pull('mfa_intended_url', route('admin.dashboard'));
            return redirect()->to($intended)->with('success', 'Verifikasi berhasil!');
        }

        return back()->withErrors(['one_time_password' => 'Kode OTP salah. Silakan coba lagi.']);
    }

    public function recoveryDisplay(Request $request)
    {
        if (!session('recovery_codes_generated') || !session()->has('recovery_codes')) {
            return redirect()->route('admin.dashboard')->with('warning', 'Kode pemulihan tidak tersedia atau sudah ditampilkan sebelumnya.');
        }

        if (session('recovery_codes_user_id') !== Auth::id()) {
            return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak.');
        }

        $codes = session()->pull('recovery_codes');
        session()->forget(['recovery_codes_generated', 'recovery_codes_user_id']);

        return response()->view('admin.auth.mfa_recovery_display', compact('codes'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function recovery(Request $request)
    {
        $user = $this->resolvePendingUser($request);
        if (!$user) {
            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['error' => 'Sesi tidak valid'], 401)
                : redirect()->route('admin.login')->withErrors(['login_id' => 'Sesi login tidak valid atau telah kedaluwarsa.']);
        }

        return view('admin.auth.mfa_recovery');
    }

    public function verifyRecovery(Request $request)
    {
        $request->validate([
            'recovery_code' => 'required|string',
        ]);

        $user = $this->resolvePendingUser($request);
        if (!$user) {
            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['error' => 'Sesi tidak valid'], 401)
                : redirect()->route('admin.login')->withErrors(['login_id' => 'Sesi login tidak valid atau telah kedaluwarsa.']);
        }

        $success = $this->authService->completeAuthentication($user, 'recovery', session('mfa_pending_remember', false), function ($lockedUser) use ($request) {
            return $this->recoveryService->verifyAndConsume($lockedUser, $request->recovery_code);
        }, session('mfa_pending_session_version'));

        if ($success) {
            $intended = session()->pull('mfa_intended_url', route('admin.dashboard'));
            return redirect()->to($intended)->with('success', 'Login dengan kode pemulihan berhasil!');
        }

        return back()->withErrors(['recovery_code' => 'Kode pemulihan tidak valid atau sudah digunakan.']);
    }

    public function generateRecoveryCodes(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'one_time_password' => 'required|digits:6',
        ]);

        $user = Auth::user();

        if (!\Illuminate\Support\Facades\Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini salah.']);
        }

        $google2fa = app('pragmarx.google2fa');
        try {
            $valid = $google2fa->verifyKey($user->google2fa_secret, $request->one_time_password);
        } catch (\Exception $e) {
            $valid = false;
        }

        if (!$valid) {
            return back()->withErrors(['one_time_password' => 'Kode OTP salah. Silakan coba lagi.']);
        }

        $codes = $this->recoveryService->generateForUser($user);
        session()->flash('recovery_codes', $codes);
        session()->flash('recovery_codes_generated', true);
        session()->flash('recovery_codes_user_id', $user->id);

        \App\Models\LogSistem::catat('MFA_RECOVERY_CODES_REGENERATED', 'Auth', "User {$user->username} meregenerasi kode pemulihan MFA.");

        return redirect()->route('admin.mfa.recovery.display');
    }
}
