<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Ticket;
use App\Models\LogSistem;

class AdminUserSecurityController extends Controller
{
    public function resetMfa(Request $request, User $user)
    {
        $request->validate([
            'current_password' => 'required|string',
            'one_time_password' => 'required|digits:6',
            'ticket_id' => 'required|exists:tickets,id',
            'alasan' => 'required|string|max:1000',
            'identity_verified' => 'required|accepted',
        ]);

        $actor = $request->user();

        if ($actor->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat mereset MFA untuk diri sendiri.');
        }

        // Validasi password SuperAdmin
        if (!Hash::check($request->current_password, $actor->password)) {
            return back()->withErrors(['current_password' => 'Password Anda saat ini salah.']);
        }

        // Validasi OTP SuperAdmin
        $google2fa = app('pragmarx.google2fa');
        try {
            $valid = $google2fa->verifyKey($actor->google2fa_secret, $request->one_time_password);
        } catch (\Exception $e) {
            $valid = false;
        }

        if (!$valid) {
            return back()->withErrors(['one_time_password' => 'Kode OTP salah. Silakan coba lagi.']);
        }

        // Resolusi Target dari Tiket (memastikan tiket memang milik user target)
        $ticket = Ticket::findOrFail($request->ticket_id);
        if ($ticket->user_id !== $user->id) {
            return back()->with('error', 'Tiket tidak sesuai dengan pengguna yang ditargetkan.');
        }

        try {
            DB::transaction(function () use ($user, $actor, $request) {
                $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
                $lockedTicket = Ticket::where('id', $request->ticket_id)->lockForUpdate()->first();

                if (!$lockedTicket || $lockedTicket->user_id !== $lockedUser->id) {
                    throw new \Exception('Tiket tidak sesuai dengan pengguna yang ditargetkan atau telah diubah.');
                }

                // 1. Clear TOTP Secret
                $lockedUser->google2fa_secret = null;

                // 2. Advance auth session version
                $lockedUser->auth_session_version += 1;
                $lockedUser->save();

                // 3. Invalidate Recovery Codes
                DB::table('mfa_recovery_codes')->where('user_id', $lockedUser->id)->delete();

                // 4. Audit Log
                LogSistem::catat('MFA_ADMIN_RESET', 'Security', "SuperAdmin {$actor->username} mereset MFA user {$lockedUser->username}. Tiket: {$lockedTicket->kode_tiket}. Alasan: {$request->alasan}");
            });

            return back()->with('success', "MFA untuk pengguna {$user->username} berhasil di-reset.");
        } catch (\Exception $e) {
            return back()->with('error', 'Terjadi kesalahan saat memproses reset MFA: ' . $e->getMessage());
        }
    }
}
