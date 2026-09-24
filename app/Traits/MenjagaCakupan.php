<?php

namespace App\Traits;

use App\Support\AccessScope;

/**
 * Penjagaan cakupan pada jalur tulis.
 *
 * TenancyScope menyaring apa yang boleh DIBACA. Trait ini menjaga apa yang
 * boleh DITULIS: nilai domain, wilayah, dan cabor yang dikirim lewat payload
 * atau URL harus berada dalam cakupan akun, sekalipun formulir tidak pernah
 * menawarkannya. Menyembunyikan pilihan di layar bukan penegakan aturan.
 */
trait MenjagaCakupan
{
    protected function cakupanAkun(): AccessScope
    {
        return AccessScope::untuk(auth()->user());
    }

    /**
     * Menolak nilai domain di luar cakupan akun.
     *
     * @param  string|null  $konteks  awalan pesan, misalnya "Baris 5"
     */
    protected function pastikanJenisDalamCakupan($jenisId, ?string $konteks = null): void
    {
        $scope = $this->cakupanAkun();

        if ($scope->jenisId() === null || $jenisId === null || $jenisId === '') {
            return;
        }

        if (! $scope->bolehJenis($jenisId)) {
            abort(403, $this->pesanCakupan('Domain/bidang tersebut berada di luar cakupan akun Anda.', $konteks));
        }
    }

    protected function pastikanWilayahDalamCakupan($kabKotaId, ?string $konteks = null): void
    {
        $scope = $this->cakupanAkun();

        if ($scope->kabKotaId() === null || $kabKotaId === null || $kabKotaId === '') {
            return;
        }

        if (! $scope->bolehKabKota($kabKotaId)) {
            abort(403, $this->pesanCakupan('Kabupaten/kota tersebut berada di luar cakupan akun Anda.', $konteks));
        }
    }

    protected function pastikanCaborDalamCakupan($caborId, ?string $konteks = null): void
    {
        $scope = $this->cakupanAkun();

        if ($scope->caborId() === null || $caborId === null || $caborId === '') {
            return;
        }

        if (! $scope->bolehCabor($caborId)) {
            abort(403, $this->pesanCakupan('Cabang olahraga tersebut berada di luar cakupan akun Anda.', $konteks));
        }
    }

    /**
     * Menerapkan cakupan akun pada data yang akan disimpan.
     *
     * Nilai yang dikirim diperiksa lebih dulu — bukan ditimpa diam-diam —
     * supaya manipulasi payload benar-benar ditolak, bukan sekadar diabaikan.
     * Bila field-nya tidak dikirim sama sekali, nilai cakupan akun dipakai
     * sebagai bawaan yang masuk akal.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $peta  field data => dimensi
     *                                       ('jenis'|'wilayah'|'cabor')
     * @return array<string, mixed>
     */
    protected function terapkanCakupan(array $data, array $peta): array
    {
        $scope = $this->cakupanAkun();

        foreach ($peta as $field => $dimensi) {
            $nilaiCakupan = match ($dimensi) {
                'jenis'   => $scope->jenisId(),
                'wilayah' => $scope->kabKotaId(),
                'cabor'   => $scope->caborId(),
            };

            if ($nilaiCakupan === null) {
                continue;
            }

            $dikirim = $data[$field] ?? null;

            if ($dikirim === null || $dikirim === '') {
                $data[$field] = $nilaiCakupan;
                continue;
            }

            match ($dimensi) {
                'jenis'   => $this->pastikanJenisDalamCakupan($dikirim),
                'wilayah' => $this->pastikanWilayahDalamCakupan($dikirim),
                'cabor'   => $this->pastikanCaborDalamCakupan($dikirim),
            };

            $data[$field] = (int) $dikirim;
        }

        return $data;
    }

    /**
     * Cabor pada baris status orang.
     *
     * Berbeda dari {@see pastikanCaborDalamCakupan()}: di sini cabor kosong
     * ikut ditolak untuk akun bercabor. Status tanpa cabor berada di luar
     * cakupan akun cabor, dan membiarkannya lolos berarti akun Pengprov dapat
     * membuat atau menghapus status lintas cabor lewat nilai kosong.
     */
    protected function pastikanStatusBercaborSesuaiCakupan($caborId, ?string $konteks = null): void
    {
        $scope = $this->cakupanAkun();

        if ($scope->caborId() === null) {
            return;
        }

        if ($caborId === null || $caborId === '' || (int) $caborId !== $scope->caborId()) {
            abort(403, $this->pesanCakupan(
                'Status ini harus memakai cabang olahraga yang sama dengan cakupan akun Anda.',
                $konteks
            ));
        }
    }

    /**
     * Satu baris status orang: domain, cabor, peran, dan organisasinya.
     *
     * Domain dan cabor diperiksa pada baris yang sama (bukan digabung dari
     * baris lain). Peran harus milik domain baris itu, dan organisasi yang
     * ditautkan harus terjangkau akun — aturan `exists` biasa menembus
     * TenancyScope sehingga tidak cukup.
     *
     * @param  array<string, mixed>  $item
     */
    protected function pastikanItemStatusSah(array $item, ?string $konteks = null): void
    {
        $this->pastikanJenisDalamCakupan($item['jenis_id'] ?? null, $konteks);
        $this->pastikanStatusBercaborSesuaiCakupan($item['cabor_id'] ?? null, $konteks);

        $peranId = $item['peran_id'] ?? null;
        $jenisId = $item['jenis_id'] ?? null;
        if ($peranId && $jenisId
            && ! \App\Models\Peran::whereKey($peranId)->where('jenis_id', $jenisId)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'peran_id' => [$this->pesanCakupan('Peran yang dipilih bukan milik domain/bidang pada baris yang sama.', $konteks)],
            ]);
        }

        $organisasiId = $item['organisasi_id'] ?? null;
        if ($organisasiId && ! \App\Models\Organisasi::whereKey($organisasiId)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'organisasi_id' => [$this->pesanCakupan('Organisasi yang dipilih tidak ditemukan dalam cakupan akses Anda.', $konteks)],
            ]);
        }
    }

    /**
     * Daftar cabor sebuah kegiatan.
     *
     * Akun bercabor boleh membuat kegiatan multi-cabor selama daftar cabornya
     * memuat cabor akun; cabor lain pada daftar itu ditolak agar kegiatan tidak
     * dipakai sebagai jalan memasukkan cabor di luar cakupan.
     *
     * @param  array<int, mixed>  $caborIds
     */
    protected function pastikanCaborEventDalamCakupan($caborIds): void
    {
        $scope = $this->cakupanAkun();

        if ($scope->caborId() === null) {
            return;
        }

        foreach ((array) $caborIds as $caborId) {
            $this->pastikanCaborDalamCakupan($caborId);
        }
    }

    /**
     * Membatasi relasi status seorang Orang pada cakupan akun.
     *
     * Detail seseorang kerap memuat beberapa status lintas domain dan cabor.
     * Berwenang atas orangnya tidak berarti berwenang atas seluruh relasinya,
     * jadi baris status di luar cakupan tidak ikut dikirim.
     */
    protected function batasiStatusOrang($query)
    {
        $scope = $this->cakupanAkun();

        if ($scope->jenisId() !== null) {
            $query->where('jenis_id', $scope->jenisId());
        }

        if ($scope->caborId() !== null) {
            $query->where('cabor_id', $scope->caborId());
        }

        return $query;
    }

    /** Membatasi riwayat/keikutsertaan seorang Orang pada cakupan akun. */
    protected function batasiRiwayatOrang($query)
    {
        $scope = $this->cakupanAkun();

        if ($scope->caborId() !== null) {
            $query->where('cabor_id', $scope->caborId());
        }

        return $query;
    }

    private function pesanCakupan(string $pesan, ?string $konteks): string
    {
        return $konteks ? "{$konteks}: {$pesan}" : $pesan;
    }
}
