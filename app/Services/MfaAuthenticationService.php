<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MfaAuthenticationService
{
    public function completeAuthentication(User $user, string $methodLabel, bool $remember = false, \Closure $transactionCallback = null, int $expectedPendingVersion = null): bool
    {
        if (!$user->is_active) {
            return false;
        }

        $success = DB::transaction(function () use ($user, $transactionCallback, $expectedPendingVersion) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();

            if (!$lockedUser) {
                return false;
            }

            if ($expectedPendingVersion !== null && (int)$lockedUser->auth_session_version !== $expectedPendingVersion) {
                return false;
            }

            if ($transactionCallback) {
                $result = $transactionCallback($lockedUser);
                if ($result === false) {
                    return false;
                }
            }

            $lockedUser->auth_session_version += 1;
            $lockedUser->save();
            $user->auth_session_version = $lockedUser->auth_session_version;

            return true;
        });

        if (!$success) {
            return false;
        }

        Auth::login($user, $remember);

        session()->forget([
            'mfa_pending_user_id',
            'mfa_pending_at',
            'mfa_pending_remember',
            'mfa_setup_secret'
        ]);

        session([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'mfa_verified_at' => now(),
            'auth_session_version' => $user->auth_session_version,
        ]);

        \App\Models\LogSistem::catat('LOGIN', 'Auth', "User berhasil login via MFA ({$methodLabel})");

        session()->regenerate();

        return true;
    }
}
