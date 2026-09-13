<?php

namespace App\Traits;

use App\Models\RiwayatEvent;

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
