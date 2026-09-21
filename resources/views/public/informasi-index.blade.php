@extends('layouts.public')

@section('title', 'Informasi')
@section('description', 'Publikasi resmi Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur.')

@php
    $bulanId = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $kunci   = trim((string) request('q', ''));
@endphp

@section('content')

<x-public.kepala-halaman
    judul="Informasi"
    pengantar="Publikasi resmi Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur. Hanya artikel yang sudah diterbitkan yang ditampilkan.">
    @if ($informasi->total() > 0)
        <div class="kepala-halaman__angka">
            <div>
                <b class="angka">{{ number_format($informasi->total(), 0, ',', '.') }}</b>
                <span>artikel terbit</span>
            </div>
        </div>
    @endif
</x-public.kepala-halaman>

<section class="seksi seksi--putih">
    <div class="wadah">

        <form action="{{ route('informasi.index') }}" method="GET" class="panel-saring animasi-masuk"
              role="search" aria-label="Pencarian informasi">
            <div class="panel-saring__judul">
                <i class="bi bi-search" aria-hidden="true"></i> Cari publikasi
            </div>
            <div class="panel-saring__grid">
                <div class="medan medan--cari" style="grid-column: 1 / -1;">
                    <label for="cariInformasi">Kata kunci</label>
                    <input type="search" id="cariInformasi" name="q" class="kendali"
                           value="{{ $kunci }}" placeholder="Judul artikel…" autocomplete="off">
                    <i class="bi bi-search" aria-hidden="true"></i>
                </div>
            </div>
            <div class="panel-saring__aksi">
                <span class="teks-halus">Pencarian dilakukan atas judul artikel.</span>
                @if ($kunci !== '')
                    <a href="{{ route('informasi.index') }}" class="tbl tbl--garis tbl--kecil">Atur ulang</a>
                @endif
                <button type="submit" class="tbl tbl--utama tbl--kecil">
                    <i class="bi bi-search" aria-hidden="true"></i> Cari
                </button>
            </div>
        </form>

        @if ($informasi->isEmpty())
            <div style="margin-top:28px;">
                <x-public.empty-state
                    judul="Data belum tersedia"
                    :pesan="$kunci !== ''
                        ? 'Tidak ada artikel yang cocok dengan kata kunci ini.'
                        : 'Belum ada informasi yang dipublikasikan.'">
                    @if ($kunci !== '')
                        <a href="{{ route('informasi.index') }}" class="tbl tbl--garis tbl--kecil">Lihat semua informasi</a>
                    @endif
                </x-public.empty-state>
            </div>
        @else
            <div class="bar-hasil">
                <span class="bar-hasil__jumlah">
                    Menampilkan <b class="angka">{{ number_format($informasi->firstItem(), 0, ',', '.') }}–{{ number_format($informasi->lastItem(), 0, ',', '.') }}</b>
                    dari <b class="angka">{{ number_format($informasi->total(), 0, ',', '.') }}</b> artikel
                </span>
                <span class="teks-halus">Terbaru lebih dulu</span>
            </div>

            <div class="grid grid--3 animasi-runtun">
                @foreach ($informasi as $i => $item)
                    <a href="{{ route('informasi.show', $item->slug) }}"
                       class="kartu-artikel animasi-masuk" style="--jeda: {{ ($i % 3) * 70 }}ms">
                        <div class="kartu-artikel__gambar">
                            @if ($item->gambar)
                                <img src="{{ asset('storage/' . $item->gambar) }}" alt="" loading="lazy" decoding="async">
                            @else
                                <i class="bi bi-newspaper" aria-hidden="true"></i>
                            @endif
                        </div>
                        <div class="kartu-artikel__isi">
                            <span class="kartu-artikel__tanggal">
                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                @if ($item->created_at)
                                    {{ $item->created_at->format('d') }}
                                    {{ $bulanId[(int) $item->created_at->format('n')] }}
                                    {{ $item->created_at->format('Y') }}
                                @else
                                    Tanggal belum dicatat
                                @endif
                            </span>
                            <span class="kartu-artikel__judul">{{ $item->judul }}</span>
                            <span class="kartu-artikel__ringkas">
                                {{ \Illuminate\Support\Str::limit(trim(strip_tags($item->isi)), 160) }}
                            </span>
                            <span class="kartu-artikel__aksi">
                                Baca selengkapnya <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>

            {{ $informasi->links('public.paginasi') }}
        @endif
    </div>
</section>

@endsection
