<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pemeriksaan read-only: cabor yang dipakai keikutsertaan (`riwayat_event`)
 * tetapi tidak tercatat pada daftar cabor event (`cabor_event`).
 *
 * Keadaan ini hanya muncul dari data historis (impor lama). Jalur tulis saat
 * ini menolaknya, dan penyimpanan daftar cabor event tidak lagi menganggap
 * cabor historis ini sebagai cabor yang "dikeluarkan". Perbaikannya dilakukan
 * pengelola event secara eksplisit lewat tab Cabor Event (cabor historis
 * ditampilkan dengan kotak centang) — perintah ini TIDAK menulis apa pun dan
 * tidak mencetak data pribadi, hanya id/nama event, nama cabor, dan jumlah.
 */
class PeriksaCaborEventHistoris extends Command
{
    protected $signature = 'sportif:periksa-cabor-event-historis';

    protected $description = 'Melaporkan (read-only) cabor yang dipakai peserta tetapi belum tercatat pada daftar cabor event.';

    public function handle(): int
    {
        $baris = DB::table('riwayat_event as r')
            ->join('events as e', 'e.id', '=', 'r.event_id')
            ->leftJoin('cabors as c', 'c.id', '=', 'r.cabor_id')
            ->whereNotNull('r.cabor_id')
            ->whereNull('e.deleted_at')
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('cabor_event as ce')
                  ->whereColumn('ce.event_id', 'r.event_id')
                  ->whereColumn('ce.cabor_id', 'r.cabor_id');
            })
            ->groupBy('r.event_id', 'e.nama', 'r.cabor_id', 'c.nama')
            ->orderBy('r.event_id')
            ->orderBy('c.nama')
            ->get(['r.event_id', 'e.nama as event', 'r.cabor_id', 'c.nama as cabor', DB::raw('COUNT(*) as jumlah')]);

        $this->line('');
        $this->info('Cabor keikutsertaan di luar daftar cabor event (read-only, tidak ada perubahan data)');

        if ($baris->isEmpty()) {
            $this->line('Tidak ditemukan ketidaksesuaian.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID Event', 'Event', 'ID Cabor', 'Cabor', 'Keikutsertaan'],
            $baris->map(fn ($b) => [$b->event_id, $b->event, $b->cabor_id, $b->cabor, $b->jumlah])->all()
        );

        $this->line(sprintf(
            '%d kombinasi event–cabor pada %d event. Tangani lewat tab Cabor Event (centang eksplisit) atau koreksi keikutsertaannya.',
            $baris->count(),
            $baris->pluck('event_id')->unique()->count()
        ));

        return self::SUCCESS;
    }
}
