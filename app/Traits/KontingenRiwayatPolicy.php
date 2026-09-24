<?php

namespace App\Traits;

use App\Models\Event;
use App\Models\Orang;
use App\Models\RiwayatEvent;
use App\Models\User;

/**
 * Shared contingent policy for event history rows.
 *
 * `riwayat_event.kab_kota_id` records the contingent a participant represented
 * during the event, and the medal recap is attributed to it. Both the manual
 * endpoints and the Excel import go through these rules so the policy is
 * defined once.
 */
trait KontingenRiwayatPolicy
{
    /**
     * Apakah akun berjalan berwenang atas sebuah riwayat.
     *
     * Kewenangan mengikuti kewenangan atas pesertanya (Orang) yang dijaga
     * TenancyScope — bukan lokasi event. withTrashed menjaga perilaku lama
     * untuk peserta yang sudah di-soft-delete.
     */
    protected function riwayatDapatDiakses(RiwayatEvent $riwayatEvent): bool
    {
        return Orang::withTrashed()->whereKey($riwayatEvent->orang_id)->exists();
    }

    /**
     * Role eksekutif (prefix Kepala/Ketua) bersifat read-only pada data
     * operasional — aturan yang sama dengan middleware `readonly`.
     */
    protected function isRoleReadOnly(?User $user): bool
    {
        return $user && $user->getRoleNames()
            ->contains(fn ($r) => str_starts_with($r, 'Kepala') || str_starts_with($r, 'Ketua'));
    }

    /**
     * Hak MENGAJUKAN koreksi kontingen — sengaja dipisahkan dari hak
     * edit/hapus riwayat (`riwayatDapatDiakses`).
     *
     * Data medali lama dibuat sebelum kolom kontingen ada, sehingga tidak ada
     * seorang pun yang "memiliki" barisnya lewat kontingen. Untuk baris seperti
     * itu **Admin Dispora Kab/Kota** pada Event yang terjangkau boleh mengajukan
     * koreksi tanpa harus berdomisili sama dengan peserta — perluasan ini
     * sengaja dibatasi pada role tersebut, bukan seluruh akun non-read-only.
     * Begitu kontingen terisi, kebijakan lama berlaku lagi: hanya yang berwenang
     * atas pesertanya. Mengajukan tiket tidak memberi hak mengubah data apa pun.
     */
    protected function dapatMengajukanKoreksiKontingen(RiwayatEvent $riwayatEvent, ?User $user): bool
    {
        if (! $user || $this->isRoleReadOnly($user)) {
            return false;
        }

        $eventTerjangkau = Event::whereKey($riwayatEvent->event_id)->exists();

        if ($riwayatEvent->kab_kota_id === null) {
            if (! $user->hasRole('Admin Dispora Kab/Kota')) {
                return false;
            }

            // Data lama tanpa kontingen pada kegiatan multi-kontingen
            // (terpublikasi, skala di atas Daerah — misalnya POPDA/Porprov)
            // tetap boleh DIAJUKAN koreksinya oleh Admin Dispora Kab/Kota mana
            // pun, walau kegiatan itu tidak lagi tampil di daftar event
            // operasional akunnya (keputusan UAT 24 September 2026: skala tidak
            // otomatis membuka daftar operasional). Pengecualian ini hanya untuk
            // pengajuan tiket — yang terbaca hanya nama peserta dan nama
            // kegiatan, keduanya informasi publik kegiatan terpublikasi — dan
            // tidak memberi hak melihat detail event maupun mengubah data.
            return $eventTerjangkau || Event::withoutGlobalScope('tenancy')
                ->terpublikasi()
                ->whereKey($riwayatEvent->event_id)
                ->whereHas('skala', fn ($s) => $s->where('nama', '!=', 'Daerah'))
                ->exists();
        }

        // Akses Event tetap wajib dan selalu diperiksa ulang di backend.
        return $eventTerjangkau && $this->riwayatDapatDiakses($riwayatEvent);
    }

    /**
     * Contingent value to persist when creating a riwayat.
     *
     * A kab/kota account may only record its own contingent; an absent or empty
     * value becomes the account's own region as the documented default. Province
     * accounts (kab_kota_id null) may record any contingent.
     *
     * @param  string|null  $konteks  prefix for the rejection message, e.g. "Baris 5"
     * @return int|null
     */
    protected function resolveKontingenForCreate(array $item, ?string $konteks = null)
    {
        $wilayahAkun = auth()->user()?->kab_kota_id;
        $kontingen = $item['kab_kota_id'] ?? null;

        if (! $wilayahAkun) {
            return $kontingen;
        }

        if ($kontingen === null || $kontingen === '') {
            return $wilayahAkun;
        }

        if ((int) $kontingen !== (int) $wilayahAkun) {
            abort(403, $this->pesanKontingen(
                'Kontingen hanya boleh diisi wilayah akun Anda. Ajukan aduan koreksi kontingen kepada Admin Dispora Provinsi untuk wilayah lain.',
                $konteks
            ));
        }

        return (int) $kontingen;
    }

    /**
     * Contingent rules when updating a riwayat.
     *
     * A kab/kota account may only move a contingent to its own region, and only
     * when the stored value is not already another region's contingent —
     * historical records belonging to another contingent are corrected by an
     * Admin Dispora Provinsi through an aduan, never taken over here. Clearing
     * the contingent to NULL is refused. An absent field, or the stored value
     * sent again, is not a change of attribution.
     */
    protected function authorizeKontingenChange(RiwayatEvent $riwayatEvent, array $data, ?string $konteks = null): void
    {
        $wilayahAkun = auth()->user()?->kab_kota_id;

        if (! $wilayahAkun || ! array_key_exists('kab_kota_id', $data)) {
            return;
        }

        $tujuan = $data['kab_kota_id'];
        $lama = $riwayatEvent->kab_kota_id;

        if ($tujuan !== null && $lama !== null && (int) $tujuan === (int) $lama) {
            return;
        }

        if ($tujuan === null) {
            if ($lama === null) {
                return;
            }

            abort(403, $this->pesanKontingen(
                'Kontingen tidak dapat dikosongkan. Ajukan aduan koreksi kontingen kepada Admin Dispora Provinsi.',
                $konteks
            ));
        }

        if ($lama !== null && (int) $lama !== (int) $wilayahAkun) {
            abort(403, $this->pesanKontingen(
                'Riwayat ini tercatat untuk kontingen wilayah lain. Koreksi hanya dapat dilakukan Admin Dispora Provinsi melalui aduan.',
                $konteks
            ));
        }

        if ((int) $tujuan !== (int) $wilayahAkun) {
            abort(403, $this->pesanKontingen(
                'Kontingen hanya boleh diubah menjadi wilayah akun Anda. Ajukan aduan koreksi kontingen kepada Admin Dispora Provinsi untuk wilayah lain.',
                $konteks
            ));
        }
    }

    private function pesanKontingen(string $pesan, ?string $konteks): string
    {
        return $konteks ? "{$konteks}: {$pesan}" : $pesan;
    }
}
