<?php

namespace App\Console\Commands;

use App\Models\LogSistem;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menyiapkan akun Admin Dispora Kab/Kota untuk pembukaan pendataan.
 *
 * Perintah ini HANYA dijalankan secara sadar oleh operator sistem. Ia tidak
 * dipanggil dari mana pun: bukan dari migrasi, bukan dari `routes/console.php`,
 * dan bukan dari skrip deploy. Mode bawaannya dry-run; perubahan baru terjadi
 * bila `--execute` diberikan.
 *
 * Yang direset pada akun sasaran:
 *   - `google2fa_secret` dikosongkan sehingga MFA wajib dipasang ulang.
 *   - Recovery code milik akun itu saja dihapus.
 *   - `email` dan `email_verified_at` dikosongkan.
 *   - `auth_session_version` dinaikkan sehingga sesi lama ditolak RequireMfa.
 *   - `remember_token` dikosongkan sehingga cookie "ingat saya" tidak berlaku.
 *   - Token Sanctum milik akun itu dihapus.
 *
 * Yang TIDAK disentuh: password, username, role, status aktif, wilayah, cabor,
 * dan seluruh akun di luar sasaran — khususnya SuperAdmin.
 */
class ResetAkunDisporaKabKota extends Command
{
    protected $signature = 'sportif:reset-akun-dispora
                            {--execute : Menjalankan perubahan. Tanpa opsi ini perintah hanya menampilkan rencana.}';

    protected $description = 'Menyiapkan akun Admin Dispora Kab/Kota untuk pendataan: reset MFA, recovery code, email, dan sesi. Bawaan: dry-run.';

    /** Nama role sasaran, persis seperti pada seeder. */
    public const ROLE_SASARAN = 'Admin Dispora Kab/Kota';

    /** Role yang membuat sebuah akun dikecualikan mutlak dari reset. */
    public const ROLE_DIKECUALIKAN = 'SuperAdmin';

    public function handle(): int
    {
        $eksekusi = (bool) $this->option('execute');

        $this->line('');
        $this->info('Persiapan akun ' . self::ROLE_SASARAN);
        $this->line($eksekusi
            ? '<fg=yellow>MODE: EKSEKUSI — perubahan akan disimpan.</>'
            : 'MODE: DRY-RUN — tidak ada perubahan yang disimpan. Tambahkan --execute untuk menjalankan.');
        $this->line('');

        $roleId = DB::table('roles')->where('name', self::ROLE_SASARAN)->value('id');
        if (!$roleId) {
            $this->error('Role "' . self::ROLE_SASARAN . '" tidak ditemukan. Perintah dihentikan.');
            return self::FAILURE;
        }

        $kandidat = $this->kumpulkanKandidat($roleId);

        if ($kandidat['sasaran']->isEmpty() && $kandidat['dikecualikan']->isEmpty()) {
            $this->warn('Tidak ada akun dengan role ' . self::ROLE_SASARAN . '. Tidak ada yang dikerjakan.');
            return self::SUCCESS;
        }

        $this->laporkanPengecualian($kandidat);

        $hambatan = $this->periksaHambatan($kandidat['sasaran']);
        if ($hambatan !== []) {
            $this->line('');
            $this->error('Pemeriksaan pra-eksekusi menemukan masalah. Perintah dihentikan tanpa mengubah apa pun.');
            foreach ($hambatan as $h) {
                $this->line('  <fg=red>•</> ' . $h);
            }
            $this->line('');
            $this->line('Perbaiki pemetaan akun lebih dulu, lalu jalankan ulang perintah ini.');
            return self::FAILURE;
        }

        $ids = $kandidat['sasaran']->pluck('id')->all();
        $ringkasan = $this->ringkasanPerubahan($ids);

        $this->tampilkanRencana($kandidat['sasaran']->count(), $ringkasan);

        if (!$eksekusi) {
            $this->line('');
            $this->info('Dry-run selesai. Tidak ada data yang diubah.');
            return self::SUCCESS;
        }

        $terdampak = $this->jalankanReset($ids);

        $this->line('');
        $this->info('Eksekusi selesai.');
        $this->table(
            ['Perubahan', 'Baris'],
            [
                ['Akun direset', $terdampak['akun']],
                ['Recovery code dihapus', $terdampak['recovery']],
                ['Token Sanctum dihapus', $terdampak['token']],
            ]
        );
        $this->line('');
        $this->line('Operator kini masuk dengan username dan password yang sama, lalu diminta');
        $this->line('memasang MFA baru. Tidak ada password yang diubah oleh perintah ini.');

        return self::SUCCESS;
    }

    /**
     * Memisahkan akun ber-role sasaran menjadi: sasaran reset, akun yang
     * dikecualikan karena juga SuperAdmin, dan akun yang sudah dihapus lunak.
     *
     * @return array{sasaran: \Illuminate\Support\Collection, dikecualikan: \Illuminate\Support\Collection, terhapus: \Illuminate\Support\Collection}
     */
    private function kumpulkanKandidat(int $roleId): array
    {
        $idBerRole = DB::table('model_has_roles')
            ->where('role_id', $roleId)
            ->where('model_type', User::class)
            ->pluck('model_id');

        $baris = DB::table('users')
            ->whereIn('id', $idBerRole)
            ->select('id', 'name', 'username', 'kab_kota_id', 'deleted_at')
            ->orderBy('id')
            ->get();

        $peranPerUser = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('model_has_roles.model_id', $baris->pluck('id'))
            ->where('model_has_roles.model_type', User::class)
            ->select('model_has_roles.model_id', 'roles.name')
            ->get()
            ->groupBy('model_id')
            ->map(fn ($g) => $g->pluck('name')->sort()->values()->all());

        $baris = $baris->map(function ($u) use ($peranPerUser) {
            $u->semua_role = $peranPerUser[$u->id] ?? [];
            return $u;
        });

        return [
            'terhapus'     => $baris->filter(fn ($u) => $u->deleted_at !== null)->values(),
            'dikecualikan' => $baris->filter(fn ($u) => $u->deleted_at === null
                && in_array(self::ROLE_DIKECUALIKAN, $u->semua_role, true))->values(),
            'sasaran'      => $baris->filter(fn ($u) => $u->deleted_at === null
                && !in_array(self::ROLE_DIKECUALIKAN, $u->semua_role, true))->values(),
        ];
    }

    private function laporkanPengecualian(array $kandidat): void
    {
        foreach ($kandidat['dikecualikan'] as $u) {
            $this->warn("Dikecualikan (juga " . self::ROLE_DIKECUALIKAN . "): {$u->name} [{$u->username}] — tidak disentuh.");
        }
        foreach ($kandidat['terhapus'] as $u) {
            $this->warn("Dilewati (akun sudah dihapus): {$u->name} [{$u->username}].");
        }
    }

    /**
     * Pemeriksaan pra-eksekusi. Mengembalikan daftar alasan penghentian; array
     * kosong berarti aman dilanjutkan.
     *
     * @return string[]
     */
    private function periksaHambatan(\Illuminate\Support\Collection $sasaran): array
    {
        $hambatan = [];

        foreach ($sasaran as $u) {
            $roleLain = array_values(array_diff($u->semua_role, [self::ROLE_SASARAN]));
            if ($roleLain !== []) {
                $hambatan[] = "Role tambahan pada {$u->name} [{$u->username}]: " . implode(', ', $roleLain)
                    . ' — tinjau dulu, reset bisa salah sasaran.';
            }
        }

        $tanpaWilayah = $sasaran->filter(fn ($u) => $u->kab_kota_id === null);
        foreach ($tanpaWilayah as $u) {
            $hambatan[] = "Tanpa wilayah: {$u->name} [{$u->username}] tidak memiliki kab_kota_id.";
        }

        $idWilayahDipakai = $sasaran->pluck('kab_kota_id')->filter()->unique();
        $idWilayahSah = DB::table('kab_kota')->whereIn('id', $idWilayahDipakai)->pluck('id')->all();
        foreach ($sasaran as $u) {
            if ($u->kab_kota_id !== null && !in_array($u->kab_kota_id, $idWilayahSah)) {
                $hambatan[] = "Wilayah tidak dikenal: {$u->name} [{$u->username}] menunjuk kab_kota_id {$u->kab_kota_id}.";
            }
        }

        $ganda = $sasaran->whereNotNull('kab_kota_id')->groupBy('kab_kota_id')->filter(fn ($g) => $g->count() > 1);
        foreach ($ganda as $wilayahId => $grup) {
            $daftar = $grup->pluck('username')->implode(', ');
            $hambatan[] = "Wilayah kab_kota_id {$wilayahId} dipakai {$grup->count()} akun: {$daftar} — laporkan, jangan direset membabi buta.";
        }

        return $hambatan;
    }

    /**
     * Menghitung apa yang akan berubah. Hanya jumlah, tidak pernah nilai.
     *
     * @param  int[]  $ids
     * @return array<string, int>
     */
    private function ringkasanPerubahan(array $ids): array
    {
        return [
            'mfa_terpasang'    => DB::table('users')->whereIn('id', $ids)->whereNotNull('google2fa_secret')->count(),
            'email_terisi'     => DB::table('users')->whereIn('id', $ids)->whereNotNull('email')->count(),
            'email_terverifikasi' => DB::table('users')->whereIn('id', $ids)->whereNotNull('email_verified_at')->count(),
            'remember_aktif'   => DB::table('users')->whereIn('id', $ids)->whereNotNull('remember_token')->count(),
            'recovery_code'    => DB::table('mfa_recovery_codes')->whereIn('user_id', $ids)->count(),
            'token_sanctum'    => DB::table('personal_access_tokens')
                                    ->where('tokenable_type', User::class)
                                    ->whereIn('tokenable_id', $ids)->count(),
        ];
    }

    private function tampilkanRencana(int $jumlahSasaran, array $ringkasan): void
    {
        $this->line('');
        $this->line("Akun sasaran: <fg=cyan>{$jumlahSasaran}</>");
        $this->table(
            ['Yang akan dikerjakan', 'Baris terdampak'],
            [
                ['google2fa_secret dikosongkan', $ringkasan['mfa_terpasang']],
                ['recovery code dihapus', $ringkasan['recovery_code']],
                ['email dikosongkan', $ringkasan['email_terisi']],
                ['email_verified_at dikosongkan', $ringkasan['email_terverifikasi']],
                ['remember_token dikosongkan', $ringkasan['remember_aktif']],
                ['token Sanctum dihapus', $ringkasan['token_sanctum']],
                ['auth_session_version dinaikkan', $jumlahSasaran],
            ]
        );
        $this->line('Tidak berubah: password, username, role, status aktif, wilayah, cabor.');
    }

    /**
     * Satu transaksi untuk seluruh perubahan database.
     *
     * @param  int[]  $ids
     * @return array<string, int>
     */
    private function jalankanReset(array $ids): array
    {
        return DB::transaction(function () use ($ids) {
            $recovery = DB::table('mfa_recovery_codes')->whereIn('user_id', $ids)->delete();

            $token = DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $ids)
                ->delete();

            // Query builder dipakai langsung supaya cast `encrypted` tidak
            // mencoba mengenkripsi null, dan supaya auth_session_version naik
            // secara atomik tanpa membaca nilainya lebih dulu.
            $akun = DB::table('users')->whereIn('id', $ids)->update([
                'google2fa_secret'    => null,
                'email'               => null,
                'email_verified_at'   => null,
                'remember_token'      => null,
                'auth_session_version' => DB::raw('auth_session_version + 1'),
                'updated_at'          => now(),
            ]);

            LogSistem::catat(
                'RESET_AKUN',
                'Auth',
                'Persiapan pendataan: reset MFA, recovery code, email, dan sesi untuk '
                . count($ids) . ' akun ' . self::ROLE_SASARAN . '.'
            );

            return ['akun' => $akun, 'recovery' => $recovery, 'token' => $token];
        });
    }
}
