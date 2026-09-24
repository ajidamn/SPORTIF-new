<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Orang;
use App\Models\RiwayatEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Satu-satunya sumber kebijakan HAK atas Event operasional dan keikutsertaannya.
 *
 * Tiga pertanyaan dipisahkan dengan tegas:
 *
 *  1. Event mana yang TERLIHAT di modul operasional — TenancyScope (domain,
 *     wilayah, cabor) ditambah {@see terapkanVisibilitasOperasional()} untuk
 *     status persetujuan dan pembatalan.
 *  2. Event mana yang boleh DIKELOLA — {@see bolehKelola()}: pembuat event yang
 *     masih memegang cakupan atas event itu dan bukan role baca-saja, ditambah
 *     kewenangan khusus SuperAdmin yang sudah berlaku. Melihat tidak pernah
 *     berarti mengelola.
 *  3. Keikutsertaan (riwayat) mana yang boleh ditulis — {@see bolehKelolaRiwayat()}:
 *     hak kelola EVENT-nya dan kewenangan atas ORANG pesertanya sekaligus.
 *
 * Seluruh jalur tulis (manajemen event, halaman peserta, Riwayat Event pada
 * Data Orang, impor) memanggil kelas ini, sehingga tidak ada salinan aturan
 * yang dapat menyimpang.
 *
 * Kalender dan detail publik tidak memakai kelas ini: mereka memakai kebijakan
 * publikasi (`Event::terpublikasi()`) dan payload publik tersendiri.
 */
final class KewenanganEvent
{
    /** Role yang melihat seluruh event pending dalam cakupannya (untuk persetujuan). */
    public const LIHAT_SEMUA_PENDING = ['SuperAdmin', 'Admin Dispora Provinsi', 'Kepala Dinas Provinsi'];

    /**
     * Role yang memproses koreksi kontingen hasil aduan.
     *
     * Hak ini SEMPIT: hanya mengganti kontingen (`riwayat_event.kab_kota_id`)
     * pada keikutsertaan yang pesertanya terjangkau, tanpa hak mengubah field
     * lain maupun peserta, nomor, atau konfigurasi event.
     */
    public const KOREKSI_KONTINGEN = ['Admin Dispora Provinsi'];

    public const PESAN_BUKAN_PENGELOLA = 'Anda dapat melihat kegiatan ini, tetapi tidak berwenang mengelolanya. '
        . 'Pengelolaan event, peserta, nomor/kategori, dan hasil hanya dilakukan pembuat event atau SuperAdmin.';

    /**
     * Status persetujuan dan pembatalan pada daftar/detail operasional.
     *
     * Event dibatalkan disembunyikan dari selain pembuatnya, dan event yang
     * belum disetujui hanya terlihat oleh pembuatnya serta role penyetuju.
     * Aturan ini sebelumnya hanya ada di daftar, sehingga detail berdasarkan ID
     * masih membuka event pending milik akun lain.
     */
    public static function terapkanVisibilitasOperasional(Builder $query, ?User $user): void
    {
        if (! $user || $user->hasRole(AccessScope::ROLE_SUPERADMIN)) {
            return;
        }

        $query->where(function ($w) use ($user) {
            $w->where('events.status', '!=', 'dibatalkan')
              ->orWhereNull('events.status')
              ->orWhere('events.created_by', $user->id);
        });

        if (! $user->hasAnyRole(self::LIHAT_SEMUA_PENDING)) {
            $query->where(function ($w) use ($user) {
                $w->where('events.approval_status', 'approved')
                  ->orWhere('events.created_by', $user->id);
            });
        }
    }

    /**
     * Event terlihat oleh akun tertentu pada modul operasional.
     *
     * Cakupan akun yang diperiksa adalah milik `$user`, bukan akun yang sedang
     * masuk, sehingga aman dipakai untuk memeriksa akun lain.
     */
    public static function terlihat(?User $user, int $eventId): bool
    {
        if (! $user) {
            return false;
        }

        $q = Event::withoutGlobalScope('tenancy')->whereKey($eventId);
        Event::saringMenurutCakupan($q, AccessScope::untuk($user));
        self::terapkanVisibilitasOperasional($q, $user);

        return $q->exists();
    }

    /**
     * Hak mengelola sebuah event: konfigurasi, cabor, peserta, nomor/kategori,
     * dan hasil/medali.
     */
    public static function bolehKelola(?User $user, Event $event): bool
    {
        if (! $user) {
            return false;
        }

        if (self::bolehKelolaSemua($user)) {
            return true;
        }

        if (! self::bolehKelolaMilikSendiri($user)) {
            return false;
        }

        if ($event->created_by === null || (int) $event->created_by !== (int) $user->id) {
            return false;
        }

        // Pembuat hanya tetap mengelola selama event masih dalam cakupannya:
        // perubahan wilayah, domain, atau cabor akun langsung berlaku.
        return self::terlihat($user, (int) $event->id);
    }

    /** Kewenangan khusus SuperAdmin: mengelola seluruh event. */
    public static function bolehKelolaSemua(User $user): bool
    {
        return ! KewenanganModul::hanyaBaca($user) && AccessScope::untuk($user)->superAdmin();
    }

    /**
     * Akun yang boleh mengelola event BUATANNYA SENDIRI: bukan role baca-saja
     * dan cakupan wajibnya lengkap. Event tetap harus terlihat oleh akun itu.
     */
    public static function bolehKelolaMilikSendiri(User $user): bool
    {
        return ! KewenanganModul::hanyaBaca($user) && AccessScope::untuk($user)->lengkap();
    }

    /** Orang terjangkau cakupan akun (termasuk yang sudah di-soft-delete). */
    public static function orangTerjangkau(?User $user, ?int $orangId): bool
    {
        if (! $user || $orangId === null) {
            return false;
        }

        $q = Orang::withoutGlobalScope('tenancy')->withTrashed()->whereKey($orangId);
        Orang::saringMenurutCakupan($q, AccessScope::untuk($user));

        return $q->exists();
    }

    /**
     * Hak menambah/mengubah/menghapus satu keikutsertaan: hak kelola event-nya
     * DAN kewenangan atas orang pesertanya. Hak mengedit profil orang tidak
     * pernah cukup sendirian.
     */
    public static function bolehKelolaRiwayat(?User $user, RiwayatEvent $riwayat): bool
    {
        $event = Event::withoutGlobalScope('tenancy')->withTrashed()->find($riwayat->event_id);

        return $event !== null
            && self::bolehKelola($user, $event)
            && self::orangTerjangkau($user, (int) $riwayat->orang_id);
    }

    /**
     * Hak memproses koreksi kontingen hasil aduan pada satu keikutsertaan.
     *
     * Tidak memeriksa isi payload; pemanggil wajib memastikan hanya kontingen
     * yang berubah.
     */
    public static function bolehKoreksiKontingen(?User $user, RiwayatEvent $riwayat): bool
    {
        if (! $user || KewenanganModul::hanyaBaca($user) || ! $user->hasAnyRole(self::KOREKSI_KONTINGEN)) {
            return false;
        }

        return AccessScope::untuk($user)->lengkap()
            && self::terlihat($user, (int) $riwayat->event_id)
            && self::orangTerjangkau($user, (int) $riwayat->orang_id);
    }

    /**
     * Event yang boleh dikelola akun yang sedang masuk, untuk pilihan dropdown.
     *
     * TenancyScope pada Event tetap berlaku (akun yang sedang masuk).
     */
    public static function queryDapatDikelola(User $user): Builder
    {
        $q = Event::query();

        if (self::bolehKelolaSemua($user)) {
            return $q;
        }

        if (! self::bolehKelolaMilikSendiri($user)) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where('events.created_by', $user->id);
    }
}
