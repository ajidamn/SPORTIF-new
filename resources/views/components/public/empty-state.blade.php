@props([
    'varian' => 'kosong',
    'judul'  => 'Data belum tersedia',
    'pesan'  => null,
    'ikon'   => null,
])

@php
    $gagal = $varian === 'gagal';
    $ikonAkhir = $ikon ?? ($gagal ? 'bi-exclamation-triangle' : 'bi-inbox');
@endphp

<div {{ $attributes->merge(['class' => 'keadaan' . ($gagal ? ' keadaan--gagal' : '')]) }}>
    <div class="keadaan__ikon"><i class="{{ 'bi ' . $ikonAkhir }}" aria-hidden="true"></i></div>
    <div class="keadaan__judul">{{ $judul }}</div>
    @if ($pesan)
        <p class="keadaan__pesan">{{ $pesan }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="keadaan__aksi">{{ $slot }}</div>
    @endif
</div>
