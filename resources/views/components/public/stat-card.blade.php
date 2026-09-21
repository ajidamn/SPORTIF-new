@props([
    'ikon'  => 'bi-bar-chart',
    'label' => '',
    'nilai' => 0,
    'jeda'  => 0,
])

@php
    $angka     = (int) $nilai;
    $terformat = number_format($angka, 0, ',', '.');
@endphp

<div class="kartu-statistik animasi-masuk" style="--jeda: {{ (int) $jeda }}ms">
    {{-- Watermark dekoratif, tidak dibacakan pembaca layar. --}}
    <i class="{{ 'bi ' . $ikon }} kartu-statistik__cap" aria-hidden="true"></i>

    <div class="kartu-statistik__ikon"><i class="{{ 'bi ' . $ikon }}" aria-hidden="true"></i></div>

    {{-- Nilai akhir dirender dari server sehingga tetap terlihat tanpa
         JavaScript. Saat animasi berjalan, hanya salinan visual yang berubah;
         pembaca layar membaca angka final sekali saja. --}}
    <div class="kartu-statistik__nilai" data-hitung="{{ $angka }}">
        <span class="sr-saja">{{ $terformat }}</span>
        <span class="nilai-tampil" aria-hidden="true">{{ $terformat }}</span>
    </div>

    <div class="kartu-statistik__label">{{ $label }}</div>
</div>
