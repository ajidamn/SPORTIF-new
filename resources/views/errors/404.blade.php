@extends('layouts.public')

@section('title', 'Halaman tidak ditemukan')
@section('description', 'Halaman yang Anda cari tidak ada di portal SPORTIF.')

@section('content')

<section class="kepala-halaman">
    <div class="kepala-halaman__lapisan" aria-hidden="true">
        <span class="hero__bola hero__bola--kanan"></span>
        <span class="hero__kisi"></span>
    </div>

    <div class="wadah" style="text-align:center;">
        <p style="font-family: var(--font-judul); font-size: clamp(3.5rem, 2rem + 8vw, 7rem);
                  font-weight: 800; line-height: 1; color: #fff; margin-top: 26px;
                  font-variant-numeric: tabular-nums;">404</p>
        <h1 style="margin-top: 10px;">Halaman tidak ditemukan</h1>
        <p style="margin-left: auto; margin-right: auto;">
            Alamat yang Anda buka tidak ada di portal SPORTIF, atau halamannya sudah dipindahkan.
        </p>
    </div>
</section>

<section class="seksi seksi--putih">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-compass" aria-hidden="true"></i> Lanjutkan dari sini</span>
            <h2>Halaman yang Mungkin Anda Cari</h2>
        </div>

        <div class="grid grid--3 animasi-runtun">
            @php
                $tujuan = [
                    ['url' => route('landing'),            'ikon' => 'bi-house-door-fill', 'label' => 'Beranda',        'ringkas' => 'Ringkasan data kepemudaan dan keolahragaan Jawa Timur.'],
                    ['url' => route('orang.public'),       'ikon' => 'bi-people-fill',     'label' => 'Data Insan',     'ringkas' => 'Insan olahraga yang tercatat, lengkap dengan penyaringnya.'],
                    ['url' => route('prasarana.public'),   'ikon' => 'bi-building-fill',   'label' => 'Prasarana',      'ringkas' => 'Peta dan daftar prasarana olahraga se-Jawa Timur.'],
                    ['url' => route('organisasi.public'),  'ikon' => 'bi-diagram-3-fill',  'label' => 'Organisasi',     'ringkas' => 'Organisasi keolahragaan dan kepemudaan yang aktif.'],
                    ['url' => route('agenda.public'),      'ikon' => 'bi-calendar3',       'label' => 'Agenda',         'ringkas' => 'Kegiatan yang sudah disetujui untuk dipublikasikan.'],
                    ['url' => route('informasi.index'),    'ikon' => 'bi-newspaper',       'label' => 'Informasi',      'ringkas' => 'Publikasi resmi Dispora Provinsi Jawa Timur.'],
                ];
            @endphp

            @foreach ($tujuan as $i => $t)
                <a href="{{ $t['url'] }}" class="kartu-akses animasi-masuk" style="--jeda: {{ ($i % 3) * 70 }}ms">
                    <i class="{{ 'bi ' . $t['ikon'] }} kartu-akses__cap" aria-hidden="true"></i>
                    <span class="kartu-akses__ikon"><i class="{{ 'bi ' . $t['ikon'] }}" aria-hidden="true"></i></span>
                    <span class="kartu-akses__label">{{ $t['label'] }}</span>
                    <span class="teks-halus">{{ $t['ringkas'] }}</span>
                    <span class="kartu-akses__aksi">Buka halaman <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                </a>
            @endforeach
        </div>

        <div style="text-align:center; margin-top:34px;">
            <a href="{{ route('landing') }}" class="tbl tbl--utama">
                <i class="bi bi-house-door" aria-hidden="true"></i> Kembali ke beranda
            </a>
        </div>
    </div>
</section>

@endsection
