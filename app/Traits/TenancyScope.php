<?php

namespace App\Traits;

use App\Support\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Penyaring cakupan akun pada seluruh model operasional.
 *
 * Aturannya tidak lagi dibaca langsung dari kolom akun. Seluruh keputusan
 * berasal dari {@see \App\Support\AccessScope}, sehingga daftar, detail,
 * statistik, ekspor, dan dropdown memakai aturan yang sama persis.
 *
 * Dua perubahan penting dibanding versi sebelumnya:
 *
 *  1. Akun yang cakupan wajibnya belum lengkap tidak lagi memperoleh seluruh
 *     data. Query dikunci kosong; penjelasannya disampaikan middleware
 *     CheckDomainBinding.
 *  2. Role berkewenangan lintas domain memperoleh seluruh data menurut
 *     kebijakan, bukan karena kolom cakupannya kebetulan kosong.
 */
trait TenancyScope
{
    /**
     * Boot the tenancy scope trait for a model.
     *
     * @return void
     */
    protected static function bootTenancyScope()
    {
        static::addGlobalScope('tenancy', function (Builder $builder) {
            if (! auth()->check()) {
                return;
            }

            // Permukaan publik memakai kebijakan publiknya sendiri. Cakupan
            // akun admin yang kebetulan sedang masuk tidak boleh ikut
            // menyempitkan — apalagi mengosongkan — halaman publik.
            if (\App\Support\KonteksPublik::aktif()) {
                return;
            }

            static::saringMenurutCakupan($builder, AccessScope::untuk(auth()->user()));
        });
    }

    /**
     * Menerapkan sebuah cakupan pada query model ini.
     *
     * Dipakai global scope untuk akun yang sedang masuk, dan juga untuk
     * memeriksa cakupan akun LAIN — misalnya saat SuperAdmin menugaskan
     * organisasi kepada sebuah akun, organisasi itu harus terjangkau cakupan
     * akun penerima, bukan cakupan SuperAdmin.
     */
    public static function saringMenurutCakupan(Builder $builder, AccessScope $scope): void
    {
        if ($scope->superAdmin()) {
            return;
        }

        // Cakupan wajib yang belum lengkap berarti nol baris, bukan semua
        // baris. Tanpa ini sebuah akun bidang tanpa domain justru melihat
        // seluruh provinsi.
        if (! $scope->lengkap()) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $table = $builder->getModel()->getTable();

        if ($table === 'events') {
            static::terapkanCakupanEvent($builder, $scope);

            return;
        }

        static::terapkanCakupanUmum($builder, $scope, $table);
    }

    /**
     * Visibilitas event pada modul operasional.
     *
     * Melihat event tidak sama dengan berhak mengelolanya — hak kelola
     * diputuskan App\Support\KewenanganEvent. Di sini hanya ditentukan event
     * mana yang boleh muncul. Kalender umum tidak memakai aturan ini; ia
     * memakai kebijakan publikasi dan payload publiknya sendiri.
     */
    protected static function terapkanCakupanEvent(Builder $builder, AccessScope $scope): void
    {
        if ($scope->jenisId() !== null) {
            $builder->where('events.jenis_id', $scope->jenisId());
        }

        if ($scope->kabKotaId() !== null) {
            // Akun wilayah melihat event wilayahnya sendiri, ditambah event
            // yang benar-benar DIIKUTI wilayahnya: ada keikutsertaan dengan
            // kontingen wilayah itu atau peserta yang berdomisili di sana.
            //
            // Keputusan UAT 24 September 2026: skala Provinsi/Nasional tidak
            // lagi membuka event wilayah lain secara otomatis. Pengecualian
            // "skala != Daerah" yang dulu ada di sini membuat seluruh event
            // provinsi dari wilayah mana pun muncul di daftar akun Kab/Kota.
            // Subquery memakai query builder mentah supaya tidak bergantung
            // pada global scope model lain.
            $wilayah = $scope->kabKotaId();
            $builder->where(function ($q) use ($wilayah) {
                $q->where('events.kab_kota_id', $wilayah)
                  ->orWhereExists(function ($sub) use ($wilayah) {
                      $sub->selectRaw('1')
                          ->from('riwayat_event as rw_cakupan')
                          ->leftJoin('orang as og_cakupan', 'og_cakupan.id', '=', 'rw_cakupan.orang_id')
                          ->whereColumn('rw_cakupan.event_id', 'events.id')
                          ->where(function ($w) use ($wilayah) {
                              $w->where('rw_cakupan.kab_kota_id', $wilayah)
                                ->orWhere('og_cakupan.domisili_id', $wilayah);
                          });
                  });
            });
        }

        // Akun bercabor melihat event multi-cabor selama cabornya termasuk
        // daftar cabor event tersebut.
        if ($scope->caborId() !== null) {
            $builder->whereHas('cabors', function ($q) use ($scope) {
                $q->where('cabor_id', $scope->caborId());
            });
        }

        if ($scope->disabilitasSaja()) {
            $builder->where('events.disabilitas', true);
        }
    }

    protected static function terapkanCakupanUmum(Builder $builder, AccessScope $scope, string $table): void
    {
        if ($scope->kabKotaId() !== null) {
            if (Schema::hasColumn($table, 'kab_kota_id')) {
                $builder->where($table . '.kab_kota_id', $scope->kabKotaId());
            } elseif (Schema::hasColumn($table, 'lokasi_id')) {
                // Prasarana memakai lokasi_id.
                $builder->where($table . '.lokasi_id', $scope->kabKotaId());
            } elseif (Schema::hasColumn($table, 'domisili_id')) {
                // Orang memakai domisili_id.
                $builder->where($table . '.domisili_id', $scope->kabKotaId());
            }
        }

        if ($table === 'orang') {
            // Domain dan cabor harus cocok pada BARIS STATUS YANG SAMA. Sebuah
            // orang tidak boleh lolos hanya karena domainnya cocok di satu
            // status dan cabornya cocok di status lain.
            //
            // Orang tanpa status sama sekali TIDAK terlihat oleh akun berdomain
            // atau bercabor. Pengecualian "orang tanpa status terlihat dalam
            // wilayah" yang dulu ada di sini membuka orang buatan akun lain di
            // wilayah yang sama; kini orang baru disimpan bersama status
            // awalnya dalam satu transaksi (OrangController::store), sehingga
            // pengecualian itu tidak diperlukan. Orang tanpa status tetap
            // terlihat oleh akun yang memang tidak dibatasi domain maupun cabor.
            if ($scope->jenisId() !== null || $scope->caborId() !== null) {
                $builder->whereHas('statusList', function ($q) use ($scope) {
                    if ($scope->jenisId() !== null) {
                        $q->where('jenis_id', $scope->jenisId());
                    }
                    if ($scope->caborId() !== null) {
                        $q->where('cabor_id', $scope->caborId());
                    }
                });
            }
        } else {
            // Prasarana mencatat cabor lewat pivot `cabor_prasarana`, bukan
            // kolom. Akun bercabor hanya melihat prasarana yang terkait cabornya
            // — aturan yang sama dengan statistik dasbor.
            if ($table === 'prasarana' && $scope->caborId() !== null) {
                $builder->whereHas('cabors', fn ($q) => $q->where('cabors.id', $scope->caborId()));
            }

            if ($scope->jenisId() !== null && Schema::hasColumn($table, 'jenis_id')) {
                $builder->where($table . '.jenis_id', $scope->jenisId());
            }
            if ($scope->caborId() !== null && Schema::hasColumn($table, 'cabor_id')) {
                $builder->where($table . '.cabor_id', $scope->caborId());
            }
        }

        if ($scope->disabilitasSaja() && Schema::hasColumn($table, 'disabilitas')) {
            $builder->where($table . '.disabilitas', true);
        }
    }
}
