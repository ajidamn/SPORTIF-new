<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LogSistem;
use App\Models\Ticket;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Tindakan dukungan akun oleh SuperAdmin.
 *
 * Tiga jalur berbeda, sengaja tidak disatukan:
 *
 *  - {@see resetMfa()}       — jalur lama berbasis tiket aduan.
 *  - {@see resetMfaLangsung()} — tombol pada halaman User & Role.
 *  - {@see resetPassword()}  — tombol pada halaman User & Role.
 *
 * Aturan yang berlaku untuk ketiganya: wajib POST, dijaga CSRF oleh grup web,
 * otorisasi role diperiksa route DAN controller, SuperAdmin harus mengautentikasi
 * ulang dirinya (password + OTP), dan tidak ada rahasia apa pun yang masuk ke
 * audit log.
 */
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

    /**
     * Reset MFA dari halaman User & Role, tanpa tiket aduan.
     *
     * Yang dihapus: secret TOTP dan seluruh recovery code akun sasaran.
     * Yang TIDAK disentuh: password, email, role, cakupan, dan status aktif.
     * Login berikutnya otomatis diarahkan RequireMfa ke pemasangan MFA baru
     * karena `google2fa_secret` kosong.
     */
    public function resetMfaLangsung(Request $request, User $user)
    {
        $data = $this->validasiTindakan($request);
        $actor = $this->pastikanBerwenang($request, $user, $data);

        $hasil = DB::transaction(function () use ($user, $actor, $data) {
            $sasaran = $this->kunciSasaran($user->id, $data['konfirmasi_username']);

            // Sudah tanpa MFA berarti permintaan kedua dari klik ganda; tidak
            // ada yang perlu dikerjakan lagi dan tidak ada log baru.
            if ($sasaran->google2fa_secret === null) {
                return ['diubah' => false, 'username' => $sasaran->username];
            }

            DB::table('users')->where('id', $sasaran->id)->update([
                'google2fa_secret' => null,
                'updated_at'       => now(),
            ]);

            DB::table('mfa_recovery_codes')->where('user_id', $sasaran->id)->delete();

            $sasaran->refresh();
            // Sesi, cookie "ingat saya", dan token API lama dibatalkan supaya
            // perangkat yang sudah lolos MFA lama tidak tetap masuk.
            $sasaran->invalidateSessions();

            // Audit log tidak pernah memuat secret maupun recovery code.
            LogSistem::catat(
                'MFA_ADMIN_RESET',
                'Security',
                "SuperAdmin {$actor->username} mereset MFA akun {$sasaran->username} (ID {$sasaran->id}). Alasan: {$data['alasan']}"
            );

            return ['diubah' => true, 'username' => $sasaran->username];
        });

        $pesan = $hasil['diubah']
            ? "MFA akun {$hasil['username']} berhasil direset. Pemiliknya wajib memasang MFA baru pada login berikutnya."
            : "MFA akun {$hasil['username']} memang sudah dalam keadaan tereset. Tidak ada perubahan baru.";

        return $this->jawab($request, $pesan, ['diubah' => $hasil['diubah']]);
    }

    /**
     * Reset password dari halaman User & Role.
     *
     * Password sementara dibuat acak per akun — tidak ada password bawaan
     * bersama — dan hanya dikembalikan sekali pada respons tindakan ini. Ia
     * tidak pernah masuk audit log, URL, maupun respons daftar/detail user.
     * MFA sengaja tidak ikut direset: keduanya tindakan terpisah.
     */
    public function resetPassword(Request $request, User $user)
    {
        $data = $this->validasiTindakan($request);
        $actor = $this->pastikanBerwenang($request, $user, $data);

        $passwordSementara = $this->buatPasswordSementara();

        $username = DB::transaction(function () use ($user, $actor, $data, $passwordSementara) {
            $sasaran = $this->kunciSasaran($user->id, $data['konfirmasi_username']);

            DB::table('users')->where('id', $sasaran->id)->update([
                'password'             => Hash::make($passwordSementara),
                'must_change_password' => true,
                'password_changed_at'  => null,
                'updated_at'           => now(),
            ]);

            $sasaran->refresh();
            $sasaran->invalidateSessions();

            // Password lama tidak pernah dibaca, dan password baru tidak pernah
            // dicatat. Yang dicatat hanya fakta tindakannya.
            LogSistem::catat(
                'PASSWORD_ADMIN_RESET',
                'Security',
                "SuperAdmin {$actor->username} mereset password akun {$sasaran->username} (ID {$sasaran->id}). "
                . "MFA tidak diubah. Alasan: {$data['alasan']}"
            );

            return $sasaran->username;
        });

        return $this->jawab(
            $request,
            "Password akun {$username} berhasil direset. Sampaikan password sementara berikut melalui kanal tepercaya; "
            . 'pemiliknya wajib menggantinya sebelum dapat membuka fitur pendataan.',
            ['password_sementara' => $passwordSementara]
        );
    }

    // ── Aturan bersama ───────────────────────────────────────────────────

    /**
     * @return array{current_password: string, one_time_password: string, alasan: string, konfirmasi_username: string}
     */
    private function validasiTindakan(Request $request): array
    {
        return $request->validate([
            'current_password'    => 'required|string',
            'one_time_password'   => 'required|digits:6',
            'alasan'              => 'required|string|max:1000',
            // Klien wajib menyebut ulang username sasaran. Ini sekaligus
            // memastikan dialog konfirmasi benar-benar menampilkan akun yang
            // dimaksud, dan menolak permintaan yang menunjuk akun yang sudah
            // berubah sejak dialognya dibuka.
            'konfirmasi_username' => 'required|string',
        ], [
            'current_password.required'    => 'Password Anda wajib diisi untuk tindakan ini.',
            'one_time_password.required'   => 'Kode OTP Anda wajib diisi untuk tindakan ini.',
            'one_time_password.digits'     => 'Kode OTP terdiri dari 6 angka.',
            'alasan.required'              => 'Alasan tindakan wajib diisi untuk keperluan audit.',
            'konfirmasi_username.required' => 'Konfirmasi username akun sasaran wajib disertakan.',
        ]);
    }

    /**
     * Otorisasi dan autentikasi ulang pelaku.
     *
     * @param  array<string, string>  $data
     */
    private function pastikanBerwenang(Request $request, User $user, array $data): User
    {
        $actor = $request->user();

        // Route sudah dijaga `role:SuperAdmin`; pemeriksaan kedua di sini
        // supaya kewenangan tidak bergantung pada satu lapisan saja.
        if (! $actor || ! $actor->hasRole(AccessScope::ROLE_SUPERADMIN)) {
            abort(403, 'Hanya SuperAdmin yang dapat melakukan tindakan ini.');
        }

        if ($actor->id === $user->id) {
            throw ValidationException::withMessages([
                'konfirmasi_username' => ['Gunakan menu Pengaturan untuk mengubah keamanan akun Anda sendiri.'],
            ]);
        }

        if (! Hash::check($data['current_password'], $actor->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password Anda saat ini salah.'],
            ]);
        }

        try {
            $otpSah = app('pragmarx.google2fa')->verifyKey($actor->google2fa_secret, $data['one_time_password']);
        } catch (\Throwable $e) {
            $otpSah = false;
        }

        if (! $otpSah) {
            throw ValidationException::withMessages([
                'one_time_password' => ['Kode OTP salah. Silakan coba lagi.'],
            ]);
        }

        return $actor;
    }

    /**
     * Mengunci baris akun sasaran dan memastikan ia masih akun yang sama.
     *
     * Penguncian baris membuat dua klik beruntun berbaris, bukan berjalan
     * bersamaan. Pencocokan username menolak permintaan terhadap akun yang
     * sudah berganti identitas sejak dialog konfirmasi dibuka; akun yang sudah
     * dihapus tidak ditemukan sama sekali.
     */
    private function kunciSasaran(int $id, string $konfirmasiUsername): User
    {
        $sasaran = User::where('id', $id)->lockForUpdate()->first();

        if (! $sasaran) {
            throw ValidationException::withMessages([
                'konfirmasi_username' => ['Akun sasaran sudah tidak ada. Muat ulang daftar akun.'],
            ]);
        }

        if (! hash_equals($sasaran->username, $konfirmasiUsername)) {
            throw ValidationException::withMessages([
                'konfirmasi_username' => ['Akun sasaran sudah berubah sejak dialog ini dibuka. Muat ulang daftar akun lalu ulangi.'],
            ]);
        }

        return $sasaran;
    }

    /**
     * Password sementara acak yang memenuhi aturan kompleksitas aplikasi
     * (huruf besar, huruf kecil, angka, dan simbol dari himpunan yang sama
     * dengan validasi penggantian password).
     */
    private function buatPasswordSementara(): string
    {
        $besar  = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $kecil  = 'abcdefghijkmnopqrstuvwxyz';
        $angka  = '23456789';
        $simbol = '@$!%*#?&';

        $karakter = [
            $besar[random_int(0, strlen($besar) - 1)],
            $kecil[random_int(0, strlen($kecil) - 1)],
            $angka[random_int(0, strlen($angka) - 1)],
            $simbol[random_int(0, strlen($simbol) - 1)],
        ];

        $semua = $besar . $kecil . $angka . $simbol;
        for ($i = 0; $i < 12; $i++) {
            $karakter[] = $semua[random_int(0, strlen($semua) - 1)];
        }

        shuffle($karakter);

        return implode('', $karakter);
    }

    /**
     * @param  array<string, mixed>  $tambahan
     */
    private function jawab(Request $request, string $pesan, array $tambahan = [])
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge(['message' => $pesan], $tambahan));
        }

        return back()->with('success', $pesan);
    }
}
