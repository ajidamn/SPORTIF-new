<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MfaController extends Controller
{
    public function setup()
    {
        $user = Auth::user();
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
            $user = Auth::user();
            $user->google2fa_secret = $secret;
            $user->save();

            session()->forget('mfa_setup_secret');
            $request->session()->regenerate();

            return redirect()->route('admin.dashboard')->with('success', 'MFA Berhasil diaktifkan!');
        }

        return back()->withErrors(['one_time_password' => 'Kode OTP salah. Silakan coba lagi.']);
    }
}
