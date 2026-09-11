<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class MfaController extends Controller
{
    protected function resolvePendingUser(Request $request)
    {
        if (Auth::check()) {
            return Auth::user();
        }

        $pendingUserId = session('mfa_pending_user_id');
        $pendingAt = session('mfa_pending_at');

        if (!$pendingUserId || !$pendingAt || now()->timestamp - $pendingAt > 300) {
            $this->clearPendingState();
            return null;
        }

        $user = User::find($pendingUserId);
        if (!$user || !$user->is_active) {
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
            'mfa_setup_secret'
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
            DB::transaction(function () use ($user, $secret) {
                // Lock the user row for update to prevent race conditions on session version
                $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
                $lockedUser->google2fa_secret = $secret;
                $lockedUser->auth_session_version += 1;
                $lockedUser->save();

                // Update the local object so we have the new version
                $user->auth_session_version = $lockedUser->auth_session_version;
            });

            Auth::login($user, session('mfa_pending_remember', false));

            $this->clearPendingState();

            session([
                'mfa_verified' => true,
                'mfa_verified_user_id' => $user->id,
                'mfa_verified_at' => now(),
                'auth_session_version' => $user->auth_session_version,
            ]);

            \App\Models\LogSistem::catat('LOGIN', 'Auth', "User berhasil login dan setup MFA");

            $request->session()->regenerate();

            $intended = session()->pull('mfa_intended_url', route('admin.dashboard'));

            return redirect()->to($intended)->with('success', 'MFA Berhasil diaktifkan!');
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
            DB::transaction(function () use ($user) {
                // Lock the user row for update to prevent race conditions on session version
                $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
                $lockedUser->auth_session_version += 1;
                $lockedUser->save();

                // Update the local object so we have the new version
                $user->auth_session_version = $lockedUser->auth_session_version;
            });

            Auth::login($user, session('mfa_pending_remember', false));

            $this->clearPendingState();

            session([
                'mfa_verified' => true,
                'mfa_verified_user_id' => $user->id,
                'mfa_verified_at' => now(),
                'auth_session_version' => $user->auth_session_version,
            ]);

            \App\Models\LogSistem::catat('LOGIN', 'Auth', "User berhasil login via MFA");

            $request->session()->regenerate();

            $intended = session()->pull('mfa_intended_url', route('admin.dashboard'));

            return redirect()->to($intended)->with('success', 'Verifikasi berhasil!');
        }

        return back()->withErrors(['one_time_password' => 'Kode OTP salah. Silakan coba lagi.']);
    }
}
