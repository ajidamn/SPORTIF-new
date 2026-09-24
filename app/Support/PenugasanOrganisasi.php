<?php

namespace App\Support;

use App\Models\Organisasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Aturan penugasan organisasi kepada akun role organisasi.
 *
 * Penugasan hanya menentukan organisasi MANA yang boleh dikelola; ia tidak
 * pernah memperluas cakupan domain, wilayah, atau cabor akun. Karena itu
 * setiap organisasi yang ditugaskan harus terjangkau cakupan akun PENERIMA
 * (bukan cakupan SuperAdmin yang menugaskan) dan sesuai tingkat role-nya.
 */
final class PenugasanOrganisasi
{
    /** @param  array<int, string>  $roles */
    public static function rolePakaiPenugasan(array $roles): bool
    {
        return (bool) array_intersect($roles, KewenanganModul::ORGANISASI_TERTUGAS)
            && ! array_intersect($roles, KewenanganModul::KELOLA_ORGANISASI)
            && ! collect($roles)->contains(fn ($r) => str_starts_with($r, 'Kepala') || str_starts_with($r, 'Ketua'));
    }

    /**
     * Organisasi yang sah ditugaskan kepada akun dengan role dan cakupan ini.
     *
     * @param  array<int, string>  $roles
     * @param  array{jenis_id?: mixed, kab_kota_id?: mixed, cabor_id?: mixed}  $kolom
     */
    public static function kandidat(array $roles, array $kolom): Builder
    {
        $q = Organisasi::withoutGlobalScope('tenancy');

        if (! self::rolePakaiPenugasan($roles)) {
            return $q->whereRaw('1 = 0');
        }

        Organisasi::saringMenurutCakupan($q, AccessScope::dariKonfigurasi($roles, $kolom));

        $tingkatKab = (bool) array_intersect($roles, KewenanganModul::ORGANISASI_TINGKAT_KAB);
        $q->where(function ($w) use ($tingkatKab) {
            $w->whereNull('organisasi.skala_id')
              ->orWhereHas('skala', fn ($s) => $tingkatKab
                  ? $s->where('nama', 'Daerah')
                  : $s->where('nama', '!=', 'Daerah'));
        });

        return $q;
    }

    /**
     * Memastikan seluruh id sah untuk role dan cakupan penerima.
     *
     * @param  array<int, string>  $roles
     * @param  array<string, mixed>  $kolom
     * @param  array<int, mixed>  $ids
     * @return array<int, int>
     */
    public static function validasi(array $roles, array $kolom, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return [];
        }

        if (! self::rolePakaiPenugasan($roles)) {
            throw ValidationException::withMessages([
                'organisasi_ids' => ['Role ini tidak memakai penugasan organisasi. Penugasan hanya untuk role organisasi (misalnya Admin Pengprov atau Admin Inorga).'],
            ]);
        }

        $sah = self::kandidat($roles, $kolom)->whereIn('organisasi.id', $ids)->pluck('organisasi.id')
            ->map(fn ($id) => (int) $id)->all();

        $ditolak = array_values(array_diff($ids, $sah));

        if ($ditolak !== []) {
            $nama = Organisasi::withoutGlobalScope('tenancy')->whereIn('id', $ditolak)->pluck('nama')->all();
            throw ValidationException::withMessages([
                'organisasi_ids' => ['Organisasi berikut berada di luar domain, cabor, wilayah, atau tingkat akun ini sehingga tidak dapat ditugaskan: '
                    . (implode(', ', $nama) ?: 'id ' . implode(', ', $ditolak)) . '.'],
            ]);
        }

        return $ids;
    }
}
