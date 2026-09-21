@props([
    'venue' => [],   // id, nama, lokasi, kategori, pengelola, foto, cabor, sisaCabor
    'jeda'  => 0,
])

{{-- Satu tombol untuk seluruh kartu: menekan bagian mana pun, termasuk area
     "Lihat Detail", membuka modal venue yang sama. Tombol di dalam tombol tidak
     sah di HTML, jadi "Lihat Detail" dirender sebagai bagian dari tombol ini. --}}
<button type="button"
        class="kartu-venue animasi-masuk"
        data-venue="{{ $venue['id'] }}"
        data-nama="{{ $venue['nama'] }}"
        aria-haspopup="dialog"
        style="--jeda: {{ (int) $jeda }}ms">
    <span class="kartu-venue__gambar">
        @if (!empty($venue['foto']))
            <img src="{{ $venue['foto'] }}" alt="" loading="lazy" decoding="async">
        @else
            <i class="bi bi-building" aria-hidden="true"></i>
        @endif
    </span>

    <span class="kartu-venue__isi">
        <span class="kartu-venue__nama">{{ $venue['nama'] }}</span>

        <span class="kartu-venue__lokasi">
            <i class="bi bi-geo-alt" aria-hidden="true"></i>
            {{ $venue['lokasi'] ?? 'Kabupaten/kota belum dicatat' }}
        </span>

        @if (!empty($venue['kategori']) || !empty($venue['pengelola']))
            <span class="kartu-venue__chip">
                @if (!empty($venue['kategori']))
                    <span class="chip chip-netral">{{ $venue['kategori'] }}</span>
                @endif
                @if (!empty($venue['pengelola']))
                    <span class="chip chip-kosong">{{ $venue['pengelola'] }}</span>
                @endif
            </span>
        @endif

        @if (!empty($venue['cabor']))
            <span class="kartu-venue__cabor">
                <i class="bi bi-trophy" aria-hidden="true"></i>
                {{ implode(', ', $venue['cabor']) }}@if (($venue['sisaCabor'] ?? 0) > 0) +{{ $venue['sisaCabor'] }} lainnya @endif
            </span>
        @endif

        <span class="kartu-venue__aksi">
            Lihat Detail <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </span>
    </span>
</button>
