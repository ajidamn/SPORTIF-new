<?php

namespace App\Services;

use App\Models\User;
use App\Models\MfaRecoveryCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MfaRecoveryCodeService
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function generateForUser(User $user): array
    {
        $codes = [];
        while (count($codes) < 8) {
            $code = $this->generateSingleCode();
            if (!in_array($code, $codes)) {
                $codes[] = $code;
            }
        }

        DB::transaction(function () use ($user, $codes) {
            MfaRecoveryCode::where('user_id', $user->id)->delete();

            foreach ($codes as $code) {
                MfaRecoveryCode::create([
                    'user_id' => $user->id,
                    'code_hash' => Hash::make($code),
                ]);
            }
        });

        return $codes;
    }

    private function generateSingleCode(): string
    {
        return $this->randomSegment() . '-' . $this->randomSegment() . '-' . $this->randomSegment();
    }

    private function randomSegment(): string
    {
        $segment = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 4; $i++) {
            $segment .= self::ALPHABET[random_int(0, $max)];
        }
        return $segment;
    }

    public function normalizeCode(string $code): string
    {
        $normalized = strtoupper(str_replace(['-', ' '], '', $code));
        if (strlen($normalized) === 12) {
            return substr($normalized, 0, 4) . '-' . substr($normalized, 4, 4) . '-' . substr($normalized, 8, 4);
        }
        return $normalized;
    }

    public function verifyAndConsume(User $user, string $submittedCode): bool
    {
        $normalizedCode = $this->normalizeCode($submittedCode);

        // Verification relies on the caller wrapping this in a transaction if coordinating with login
        $candidates = MfaRecoveryCode::where('user_id', $user->id)
            ->whereNull('used_at')
            ->lockForUpdate()
            ->get();

        foreach ($candidates as $candidate) {
            if (Hash::check($normalizedCode, $candidate->code_hash)) {
                $candidate->used_at = now();
                $candidate->save();
                return true;
            }
        }

        return false;
    }
}
