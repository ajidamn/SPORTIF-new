<?php

namespace Tests\Feature\Concerns;

use App\Models\Cabor;
use App\Models\Jenis;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Peran;
use App\Models\User;

/**
 * Melengkapi data uji agar sesuai kebijakan cakupan yang berlaku.
 *
 * Sejak Admin Dispora Kab/Kota dan Admin Pengprov wajib terikat satu domain,
 * akun uji yang dibuat tanpa domain akan ditahan middleware — bukan karena
 * perilaku yang diuji berubah, melainkan karena fixture-nya tidak lagi
 * mencerminkan akun yang sah. Trait ini mengisi kekurangan itu tanpa melonggarkan
 * satu pun pembatasan: akun tetap terikat wilayah/cabornya, dan data orang tetap
 * hanya terlihat bila memang berada dalam domain akun.
 *
 * Pada basis data operasional setiap Orang memang memiliki sedikitnya satu
 * status, jadi melengkapi status pada fixture justru membuatnya lebih mirip
 * keadaan sebenarnya.
 */
trait MelengkapiCakupanUji
{
    /** Domain bawaan data uji. */
    protected function jenisUji(): Jenis
    {
        return Jenis::where('nama', 'Olahraga Prestasi')->firstOrFail();
    }

    /**
     * Menambahkan domain bawaan bila role menuntutnya dan tes tidak menyebutnya.
     *
     * Tes yang memang ingin menguji akun tak lengkap tetap dapat memaksakannya
     * dengan mengirim `jenis_id => null` secara eksplisit.
     *
     * @param  array<string, mixed>  $atribut
     * @return array<string, mixed>
     */
    protected function lengkapiCakupanAkun(string $role, array $atribut): array
    {
        if (User::requiresJenis($role) && ! array_key_exists('jenis_id', $atribut)) {
            $atribut['jenis_id'] = $this->jenisUji()->id;
        }

        return $atribut;
    }

    /**
     * Memberi seorang Orang satu baris status pada domain uji.
     *
     * Tanpa status, orang itu berada di luar domain mana pun dan tidak terlihat
     * oleh akun berdomain — keadaan yang tidak ada pada data sebenarnya.
     */
    protected function statusDomainUji(Orang $orang, ?int $caborId = null): OrangStatus
    {
        $jenis = $this->jenisUji();

        return OrangStatus::create([
            'orang_id'  => $orang->id,
            'jenis_id'  => $jenis->id,
            'peran_id'  => Peran::where('jenis_id', $jenis->id)->firstOrFail()->id,
            'cabor_id'  => $caborId ?? Cabor::where('tipe', 'olahraga_prestasi')->orderBy('id')->value('id'),
            'is_active' => true,
        ]);
    }
}
