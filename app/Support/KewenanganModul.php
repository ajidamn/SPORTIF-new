<?php

namespace App\Support;

use App\Models\User;

/**
 * Hak TINDAKAN per modul, terpisah dari cakupan DATA.
 *
 * AccessScope menjawab "data mana yang terjangkau akun ini"; kelas ini
 * menjawab "tindakan apa yang boleh dilakukan akun ini pada modul tertentu".
 * Keduanya sengaja dipisah: cakupan lintas bidang tidak pernah berarti hak
 * mengelola, dan hak mengelola tetap tunduk pada cakupan data.
 *
 * Daftar di sini dipakai langsung sebagai middleware `role:...` pada route,
 * sehingga panel Daftar Role (yang membaca middleware route aktif) selalu
 * menampilkan kewenangan yang sama dengan yang ditegakkan.
 */
final class KewenanganModul
{
    /**
     * Role yang boleh MEMBUKA halaman pengelolaan Master.
     *
     * Membuka halaman tidak sama dengan boleh menulis: lihat KELOLA_MASTER.
     */
    public const BUKA_MASTER = [
        'SuperAdmin',
        'Admin Dispora Provinsi',
        'Admin Bidang Provinsi',
        'Kepala Dinas Provinsi',
    ];

    /** Role yang boleh menambah, mengubah, dan menghapus data Master. */
    public const KELOLA_MASTER = [
        'SuperAdmin',
        'Admin Dispora Provinsi',
    ];

    /**
     * Halaman yang termasuk pengelolaan Master.
     *
     * Endpoint GET referensinya (/api/v1/jenis, /peran, /cabor, /kab-kota,
     * /skala, /jenis-ekstrakurikuler) tetap terbuka bagi seluruh akun karena
     * dibutuhkan dropdown formulir; yang dibatasi adalah halaman pengelolaan
     * dan tindakan tulisnya.
     */
    public const HALAMAN_MASTER = [
        'master/jenis',
        'master/peran',
        'master/cabor',
        'master/kab-kota',
        'master/skala',
        'master/jenis-ekstrakurikuler',
    ];

    /** Role yang boleh membuat, mengubah, dan menghapus Data Prasarana. */
    public const KELOLA_PRASARANA = [
        'SuperAdmin',
        'Admin Dispora Provinsi',
        'Admin Bidang Provinsi',
        'Admin Dispora Kab/Kota',
        'Admin Koni Provinsi',
        'Admin Koni Kab/Kota',
        'Admin Kwarda',
        'Admin Kwarcab',
    ];

    /**
     * Role yang boleh mengelola SELURUH organisasi dalam cakupannya.
     *
     * Role organisasi di bawah (ORGANISASI_TERTUGAS) hanya mengelola
     * organisasi yang ditugaskan kepadanya.
     */
    public const KELOLA_ORGANISASI = [
        'SuperAdmin',
        'Admin Dispora Provinsi',
        'Admin Bidang Provinsi',
        'Admin Dispora Kab/Kota',
        'Admin Koni Provinsi',
        'Admin Koni Kab/Kota',
    ];

    /**
     * Role organisasi: boleh MEMBUAT organisasi dalam cakupannya (otomatis
     * ditugaskan kepada pembuatnya), dan hanya MENGUBAH/MENGHAPUS organisasi
     * yang ditugaskan kepadanya lewat tabel `organisasi_user`.
     *
     * Tidak ada role "Admin Pengcab" pada tabel roles; Ketua Pengcab Cabor dan
     * role Ketua/Kepala lain tetap baca-saja walau memiliki penugasan.
     */
    public const ORGANISASI_TERTUGAS = [
        'Admin Pengprov',
        'Admin Inorga Provinsi',
        'Admin Inorga Kab/Kota',
        'Admin Kormi Provinsi',
        'Admin NPCI Provinsi',
        'Admin Kwarda',
        'Admin Kwarcab',
        'Admin OKP',
    ];

    /**
     * Role organisasi tingkat kabupaten/kota. Organisasinya harus berskala
     * Daerah (atau skala belum diisi); role organisasi lain bertingkat
     * provinsi dan tidak menaungi organisasi berskala Daerah.
     */
    public const ORGANISASI_TINGKAT_KAB = [
        'Admin Inorga Kab/Kota',
        'Admin Kwarcab',
        'Admin OKP',
    ];

    /** Role yang boleh mengelola Data Operator. */
    public const KELOLA_OPERATOR = [
        'SuperAdmin',
        'Admin Dispora Provinsi',
    ];

    /**
     * Pembatasan role untuk impor per tipe.
     *
     * Tipe yang tidak tercantum mengikuti middleware `readonly` dan cakupan
     * data saja, seperti route CRUD-nya.
     */
    public const IMPOR = [
        'prasarana'                    => self::KELOLA_PRASARANA,
        'organisasi'                   => self::KELOLA_ORGANISASI,
        'master-jenis-ekstrakurikuler' => self::KELOLA_MASTER,
        'operators'                    => self::KELOLA_OPERATOR,
    ];

    /** Middleware `role:...` untuk sebuah daftar role. */
    public static function middleware(array $roles): string
    {
        return 'role:' . implode('|', $roles);
    }

    /** @param  array<int, string>  $roles */
    public static function boleh(?User $user, array $roles): bool
    {
        return $user !== null && $user->hasAnyRole($roles);
    }

    /**
     * Role baca-saja pada data operasional (awalan Kepala/Ketua).
     *
     * Aturan ini sudah ditegakkan middleware `readonly`; fungsi ini hanya
     * memusatkan pemeriksaannya untuk tampilan.
     */
    public static function hanyaBaca(?User $user): bool
    {
        if (! $user) {
            return true;
        }

        return $user->getRoleNames()->contains(
            fn ($r) => str_starts_with($r, 'Kepala') || str_starts_with($r, 'Ketua')
        );
    }

    /**
     * Apakah halaman admin tertentu hanya boleh dibaca oleh akun ini.
     *
     * Dipakai route halaman untuk menyembunyikan tombol tulis; penolakan
     * sesungguhnya tetap pada route API.
     */
    public static function halamanHanyaBaca(?User $user, string $halaman): bool
    {
        if (self::hanyaBaca($user)) {
            return true;
        }

        if (in_array($halaman, self::HALAMAN_MASTER, true)) {
            return ! self::boleh($user, self::KELOLA_MASTER);
        }

        return match ($halaman) {
            'prasarana'  => ! self::boleh($user, self::KELOLA_PRASARANA),
            'organisasi' => ! self::bolehBuatOrganisasi($user),
            default      => false,
        };
    }

    // ── Organisasi ───────────────────────────────────────────────────────

    /** Mengelola seluruh organisasi dalam cakupan (bukan lewat penugasan). */
    public static function kelolaOrganisasiPenuh(?User $user): bool
    {
        return ! self::hanyaBaca($user) && self::boleh($user, self::KELOLA_ORGANISASI);
    }

    /** Role organisasi yang bekerja lewat penugasan. */
    public static function kelolaOrganisasiTertugas(?User $user): bool
    {
        return ! self::hanyaBaca($user)
            && ! self::kelolaOrganisasiPenuh($user)
            && self::boleh($user, self::ORGANISASI_TERTUGAS);
    }

    public static function bolehBuatOrganisasi(?User $user): bool
    {
        return self::kelolaOrganisasiPenuh($user) || self::kelolaOrganisasiTertugas($user);
    }

    /**
     * Hak mengubah/menghapus satu organisasi (termasuk logo, pengurus, dan
     * relasi cabornya).
     *
     * Selalu diperiksa ulang pada setiap permintaan, sehingga pencabutan
     * penugasan maupun perubahan cakupan langsung berlaku. Organisasi harus
     * tetap terjangkau cakupan akun (query melewati TenancyScope), dan untuk
     * role organisasi harus ditugaskan serta sesuai tingkatnya.
     */
    public static function bolehKelolaOrganisasi(?User $user, \App\Models\Organisasi $organisasi): bool
    {
        if (! $user || self::hanyaBaca($user)) {
            return false;
        }

        if (self::kelolaOrganisasiPenuh($user)) {
            return \App\Models\Organisasi::whereKey($organisasi->id)->exists();
        }

        if (! self::kelolaOrganisasiTertugas($user)) {
            return false;
        }

        return self::tingkatSesuai($user->getRoleNames()->all(), $organisasi->skala_id)
            && $user->organisasiDitugaskan()->whereKey($organisasi->id)->exists();
    }

    /**
     * Tingkat organisasi (skala) sesuai tingkat role organisasi akun.
     *
     * @param  array<int, string>  $roles
     */
    public static function tingkatSesuai(array $roles, $skalaId): bool
    {
        if (! array_intersect($roles, self::ORGANISASI_TERTUGAS)) {
            return true;
        }

        if ($skalaId === null || $skalaId === '') {
            return true;
        }

        $daerah = \App\Models\Skala::whereKey($skalaId)->value('nama') === 'Daerah';
        $tingkatKab = (bool) array_intersect($roles, self::ORGANISASI_TINGKAT_KAB);

        return $tingkatKab ? $daerah : ! $daerah;
    }
}
