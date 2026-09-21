@extends('layouts.public')

@section('title', $item->judul)
@section('description', \Illuminate\Support\Str::limit(trim(strip_tags($item->isi)), 160))

@php
    $bulanId = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
@endphp

@section('content')

<section class="kepala-halaman">
    <div class="kepala-halaman__lapisan" aria-hidden="true">
        <span class="hero__bola hero__bola--kanan"></span>
        <span class="hero__kisi"></span>
    </div>

    <div class="wadah" style="text-align:center;">
        <nav class="remah" aria-label="Remah roti" style="text-align:left;">
            <a href="{{ route('landing') }}">Beranda</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('informasi.index') }}">Informasi</a>
            <span aria-hidden="true">/</span>
            <span>{{ \Illuminate\Support\Str::limit($item->judul, 48) }}</span>
        </nav>

        {{-- Judul artikel adalah h1 halaman; tidak ada judul lain di atasnya. --}}
        <h1 style="max-width:22ch; margin:18px auto 0;">{{ $item->judul }}</h1>

        <div class="artikel-meta">
            <span>
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                @if ($item->created_at)
                    {{ $item->created_at->format('d') }}
                    {{ $bulanId[(int) $item->created_at->format('n')] }}
                    {{ $item->created_at->format('Y') }}
                @else
                    Tanggal belum dicatat
                @endif
            </span>
            <span><i class="bi bi-building" aria-hidden="true"></i> Dispora Provinsi Jawa Timur</span>
            @if ($item->updated_at && $item->created_at && $item->updated_at->gt($item->created_at))
                <span><i class="bi bi-pencil" aria-hidden="true"></i>
                    Diperbarui {{ $item->updated_at->format('d/m/Y') }}</span>
            @endif
        </div>
    </div>
</section>

<section class="seksi seksi--putih">
    <div class="wadah">
        @if ($item->gambar)
            <figure class="artikel-sampul animasi-masuk" style="margin:0 auto 34px;">
                <img src="{{ asset('storage/' . $item->gambar) }}" alt="" decoding="async">
            </figure>
        @endif

        {{-- Isi artikel berasal dari editor admin, jadi dirender sebagai HTML.
             Lebar teks dibatasi 72ch supaya nyaman dibaca. --}}
        <div class="artikel-isi animasi-masuk">
            {!! $item->isi !!}
        </div>

        @if ($item->file_pendukung)
            <div class="ukur-baca" style="margin-top:32px; text-align:center;">
                <a href="{{ asset('storage/' . $item->file_pendukung) }}"
                   class="tbl tbl--garis" target="_blank" rel="noopener noreferrer">
                    <i class="bi bi-paperclip" aria-hidden="true"></i> Unduh berkas pendukung
                </a>
            </div>
        @endif

        <div style="text-align:center; margin-top:40px;">
            <a href="{{ route('informasi.index') }}" class="tbl tbl--utama">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke daftar informasi
            </a>
        </div>
    </div>
</section>

@if ($lainnya->isNotEmpty())
<section class="seksi seksi--tosca">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-newspaper" aria-hidden="true"></i> Publikasi</span>
            <h2>Informasi Lainnya</h2>
        </div>

        <div class="grid grid--3 animasi-runtun">
            @foreach ($lainnya as $i => $lain)
                <a href="{{ route('informasi.show', $lain->slug) }}"
                   class="kartu-artikel animasi-masuk" style="--jeda: {{ ($i % 3) * 70 }}ms">
                    <div class="kartu-artikel__gambar">
                        @if ($lain->gambar)
                            <img src="{{ asset('storage/' . $lain->gambar) }}" alt="" loading="lazy" decoding="async">
                        @else
                            <i class="bi bi-newspaper" aria-hidden="true"></i>
                        @endif
                    </div>
                    <div class="kartu-artikel__isi">
                        <span class="kartu-artikel__tanggal">
                            <i class="bi bi-calendar3" aria-hidden="true"></i>
                            @if ($lain->created_at)
                                {{ $lain->created_at->format('d') }}
                                {{ $bulanId[(int) $lain->created_at->format('n')] }}
                                {{ $lain->created_at->format('Y') }}
                            @endif
                        </span>
                        <span class="kartu-artikel__judul">{{ $lain->judul }}</span>
                        <span class="kartu-artikel__aksi">
                            Baca selengkapnya <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </span>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</section>
@endif

@endsection
