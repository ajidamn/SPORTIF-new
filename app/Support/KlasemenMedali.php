<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Menghitung perolehan medali kontingen berdasarkan nomor pertandingan.
 *
 * Pada nomor beregu/tim (mis. Voli Pantai, Sepak Bola, Basket, Estafet),
 * beberapa atlet dari kontingen yang sama tercatat meraih medali pada nomor
 * tersebut. Perolehan medali kontingen dihitung 1 per kombinasi unik
 * (event_id, cabor_id, kategori, kab_kota_id, medali) ketika kategori terisi.
 */
final class KlasemenMedali
{
    public static function kunciUnik(object $row): string
    {
        $kategori = strtolower(trim((string) ($row->kategori ?? '')));
        $kabKotaId = (int) ($row->kab_kota_id ?? 0);
        if ($kategori === '' || $kabKotaId === 0) {
            return 'row:' . ($row->id ?? spl_object_id($row));
        }

        return implode('|', [
            (int) ($row->event_id ?? 0),
            (int) ($row->cabor_id ?? 0),
            preg_replace('/\s+/', ' ', $kategori),
            $kabKotaId,
            strtolower(trim((string) ($row->medali ?? ''))),
        ]);
    }

    /**
     * Mengembalikan koleksi baris riwayat yang sudah dideduplikasi per nomor pertandingan.
     */
    public static function deduplikasi(iterable $rows): Collection
    {
        $unik = [];
        foreach ($rows as $row) {
            $medali = strtolower(trim((string) ($row->medali ?? '')));
            if (! in_array($medali, ['emas', 'perak', 'perunggu'], true)) {
                continue;
            }
            $kunci = self::kunciUnik($row);
            if (! isset($unik[$kunci])) {
                $unik[$kunci] = $row;
            }
        }

        return collect(array_values($unik));
    }

    /**
     * Menghitung rekap total emas, perak, perunggu setelah deduplikasi nomor pertandingan.
     *
     * @return array{emas: int, perak: int, perunggu: int}
     */
    public static function hitungRekap(iterable $rows): array
    {
        $rekap = ['emas' => 0, 'perak' => 0, 'perunggu' => 0];
        foreach (self::deduplikasi($rows) as $row) {
            $m = strtolower(trim((string) ($row->medali ?? '')));
            if (isset($rekap[$m])) {
                $rekap[$m]++;
            }
        }

        return $rekap;
    }
}
