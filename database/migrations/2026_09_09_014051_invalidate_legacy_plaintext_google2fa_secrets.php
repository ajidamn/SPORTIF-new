<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Membatalkan secret MFA yang masih tersimpan sebagai teks terbuka (warisan
 * sebelum kolom `users.google2fa_secret` memakai cast `encrypted`).
 *
 * Versi pertama migrasi ini mengosongkan SELURUH baris tanpa memeriksa isinya.
 * Di lingkungan yang secret-nya sudah terenkripsi, itu mencabut MFA semua akun —
 * termasuk SuperAdmin — tanpa manfaat keamanan apa pun.
 *
 * Migrasi ini sekarang mengklasifikasikan tiap baris lebih dulu dan hanya
 * menyentuh yang benar-benar teks terbuka:
 *
 *   - `terenkripsi`   — berhasil didekripsi dengan APP_KEY (dan APP_PREVIOUS_KEYS
 *                       bila disetel). Dibiarkan apa adanya.
 *   - `teks_terbuka`  — bukan payload Crypt dan cocok dengan bentuk secret TOTP
 *                       base32 yang sah. Inilah satu-satunya yang dibatalkan.
 *   - `tak_pasti`     — selain keduanya, termasuk payload yang BENTUKNYA seperti
 *                       hasil Crypt tetapi GAGAL didekripsi dengan key yang
 *                       tersedia. Migrasi berhenti dan tidak menghapus apa pun.
 *
 * Bentuk base64/JSON saja tidak pernah dianggap bukti bahwa nilai itu sah;
 * pembuktiannya adalah dekripsi yang benar-benar berhasil. Nilai, hasil
 * dekripsi, maupun potongannya tidak pernah dicetak — laporan hanya berisi
 * jumlah dan id.
 *
 * Lingkungan yang sudah menjalankan versi lama tidak terpengaruh: catatan
 * migrasinya tetap ada sehingga badan baru ini tidak dijalankan ulang di sana.
 * Kondisi tiap lingkungan diperiksa sendiri-sendiri saat migrasi berjalan —
 * tidak ada yang diasumsikan dari lingkungan lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hasil = $this->klasifikasiSemua();

        if ($hasil['tak_pasti'] !== []) {
            $jumlah = count($hasil['tak_pasti']);
            $id = implode(', ', array_slice($hasil['tak_pasti'], 0, 20));
            $lanjutan = $jumlah > 20 ? ' …' : '';

            throw new RuntimeException(
                "Migrasi dihentikan: {$jumlah} nilai google2fa_secret tidak dapat dipastikan. "
                . "Nilai-nilai itu bukan secret TOTP teks terbuka, dan juga gagal didekripsi "
                . "dengan APP_KEY serta APP_PREVIOUS_KEYS yang sedang aktif. "
                . "Tidak ada satu baris pun yang dihapus. "
                . "Periksa apakah APP_KEY yang dipasang memang milik data ini sebelum mengulang. "
                . "users.id: {$id}{$lanjutan}"
            );
        }

        if ($hasil['teks_terbuka'] !== []) {
            DB::table('users')
                ->whereIn('id', $hasil['teks_terbuka'])
                ->update(['google2fa_secret' => null]);
        }

        // Verifikasi tujuan migrasi, bukan sekadar menganggapnya tercapai.
        $sesudah = $this->klasifikasiSemua();

        if ($sesudah['teks_terbuka'] !== [] || $sesudah['tak_pasti'] !== []) {
            throw new RuntimeException(
                'Migrasi selesai tetapi verifikasi gagal: masih ada '
                . count($sesudah['teks_terbuka']) . ' secret teks terbuka dan '
                . count($sesudah['tak_pasti']) . ' nilai tidak dapat dipastikan.'
            );
        }
    }

    public function down(): void
    {
        // Secret teks terbuka sengaja dimusnahkan dan tidak dapat dipulihkan.
    }

    /**
     * Mengelompokkan seluruh baris `google2fa_secret` yang terisi menurut
     * apakah nilainya benar-benar dapat didekripsi. Dipakai oleh migrasi ini
     * dan oleh perintah pemeriksaan read-only `sportif:periksa-secret-mfa`,
     * supaya keduanya memakai satu aturan yang sama.
     *
     * @return array{terenkripsi: int[], teks_terbuka: int[], tak_pasti: int[]}
     */
    public function klasifikasiSemua(): array
    {
        $hasil = ['terenkripsi' => [], 'teks_terbuka' => [], 'tak_pasti' => []];

        DB::table('users')
            ->whereNotNull('google2fa_secret')
            ->select('id', 'google2fa_secret')
            ->orderBy('id')
            ->chunk(500, function ($baris) use (&$hasil) {
                foreach ($baris as $u) {
                    $hasil[$this->klasifikasiSatu($u->google2fa_secret)][] = (int) $u->id;
                }
            });

        return $hasil;
    }

    /**
     * Mengembalikan salah satu dari: terenkripsi, teks_terbuka, tak_pasti.
     *
     * Urutannya disengaja: dekripsi dicoba lebih dulu, sehingga bentuk base64
     * atau JSON yang mirip payload tidak pernah lolos hanya karena bentuknya.
     */
    public function klasifikasiSatu(?string $nilai): string
    {
        if ($nilai === null || $nilai === '') {
            return 'tak_pasti';
        }

        try {
            $terbuka = Crypt::decryptString($nilai);

            // Payload yang terbuka tetapi isinya bukan secret TOTP yang masuk
            // akal tidak diperlakukan sebagai sah.
            return $this->bentukSecretTotp($terbuka) ? 'terenkripsi' : 'tak_pasti';
        } catch (\Throwable $e) {
            // Gagal didekripsi. Bisa berarti teks terbuka warisan, bisa juga
            // berarti key-nya keliru — dibedakan di bawah.
        }

        return $this->bentukSecretTotp($nilai) ? 'teks_terbuka' : 'tak_pasti';
    }

    /**
     * Secret Google Authenticator adalah base32 (A–Z, 2–7), panjang 16 karakter
     * ke atas. Pemeriksaan ini hanya dipakai untuk memutuskan apakah sebuah
     * nilai layak disebut secret TOTP, bukan untuk menilai keamanannya.
     */
    private function bentukSecretTotp(string $nilai): bool
    {
        return (bool) preg_match('/^[A-Z2-7]{16,128}=*$/', $nilai);
    }
};
