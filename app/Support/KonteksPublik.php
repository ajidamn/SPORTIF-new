<?php

namespace App\Support;

/**
 * Penanda bahwa permintaan berjalan sedang melayani halaman/endpoint publik.
 *
 * Halaman publik memiliki kebijakannya sendiri (hanya data terpublikasi, kolom
 * pribadi disaring) dan tidak boleh ikut disempitkan cakupan akun admin yang
 * kebetulan sedang masuk. Tanpa penanda ini, seorang Admin Kab/Kota yang
 * membuka beranda akan melihat "data publik" versi wilayahnya sendiri, dan
 * akun yang cakupannya belum lengkap akan melihat halaman publik kosong.
 */
final class KonteksPublik
{
    private static bool $aktif = false;

    public static function tandai(): void
    {
        self::$aktif = true;
    }

    public static function lepas(): void
    {
        self::$aktif = false;
    }

    public static function aktif(): bool
    {
        return self::$aktif;
    }
}
