<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Pemeriksaan read-only atas format nilai `users.google2fa_secret`.
 *
 * Dipakai sebelum `php artisan migrate` di lingkungan mana pun, supaya kondisi
 * satu server tidak diasumsikan sama dengan server lain. Perintah ini tidak
 * menulis apa pun dan tidak pernah mencetak nilai secret, hasil dekripsi, atau
 * potongannya — hanya jumlah dan id.
 *
 * Aturan klasifikasinya diambil langsung dari berkas migrasi
 * 2026_09_09_014051 supaya keduanya tidak pernah berbeda.
 */
class PeriksaSecretMfa extends Command
{
    protected $signature = 'sportif:periksa-secret-mfa';

    protected $description = 'Memeriksa (read-only) apakah seluruh secret MFA dapat didekripsi dengan key yang aktif.';

    private const BERKAS_MIGRASI = __DIR__
        . '/../../../database/migrations/2026_09_09_014051_invalidate_legacy_plaintext_google2fa_secrets.php';

    public function handle(): int
    {
        if (!is_file(self::BERKAS_MIGRASI)) {
            $this->error('Berkas migrasi klasifikasi tidak ditemukan.');
            return self::FAILURE;
        }

        $migrasi = require self::BERKAS_MIGRASI;
        $hasil = $migrasi->klasifikasiSemua();

        $this->line('');
        $this->info('Pemeriksaan secret MFA (read-only, tidak ada perubahan data)');
        $this->table(
            ['Klasifikasi', 'Jumlah'],
            [
                ['Terenkripsi dan terbuka dengan key aktif', count($hasil['terenkripsi'])],
                ['Teks terbuka warisan', count($hasil['teks_terbuka'])],
                ['Tidak dapat dipastikan', count($hasil['tak_pasti'])],
            ]
        );

        if ($hasil['tak_pasti'] !== []) {
            $this->line('');
            $this->error('Ada nilai yang tidak dapat dipastikan. Migrasi akan berhenti dan tidak menghapus apa pun.');
            $this->line('users.id: ' . implode(', ', array_slice($hasil['tak_pasti'], 0, 50)));
            $this->line('Periksa apakah APP_KEY (dan APP_PREVIOUS_KEYS) yang terpasang memang milik data ini.');
            return self::FAILURE;
        }

        if ($hasil['teks_terbuka'] !== []) {
            $this->line('');
            $this->warn(count($hasil['teks_terbuka']) . ' secret teks terbuka akan dibatalkan oleh migrasi.');
            $this->line('Akun terkait harus memasang MFA ulang sesudahnya.');
            return self::SUCCESS;
        }

        $this->line('');
        $this->info('Seluruh secret sudah terenkripsi. Migrasi akan menyentuh nol baris.');

        return self::SUCCESS;
    }
}
