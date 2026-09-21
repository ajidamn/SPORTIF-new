@extends('layouts.public')

@section('title', 'Data Prasarana')
@section('description', 'Peta dan daftar prasarana olahraga serta kepemudaan Provinsi Jawa Timur yang tercatat pada SPORTIF.')

@php
    $layanan  = app(\App\Services\PublicDomainService::class);
    $daftar   = $hasil['data'];
    $adaBaris = $hasil['ok'] && $daftar && $daftar->total() > 0;

    $parameter = array_filter(
        request()->only(['q', 'domain', 'kabkota', 'cabor', 'kategori', 'standar', 'pengelola']),
        fn ($v) => $v !== null && $v !== ''
    );

    $chip = [];
    if ($filter['q'])            $chip[] = ['kunci' => 'q',         'label' => 'Kata kunci', 'nilai' => $filter['q']];
    if ($filter['domain'])       $chip[] = ['kunci' => 'domain',    'label' => 'Bidang',     'nilai' => $filter['domain']['nama']];
    if ($filter['cabor_nama'])   $chip[] = ['kunci' => 'cabor',     'label' => 'Cabor',      'nilai' => $filter['cabor_nama']];
    if ($filter['kabkota_nama']) $chip[] = ['kunci' => 'kabkota',   'label' => 'Kab/Kota',   'nilai' => $filter['kabkota_nama']];
    if ($tambahan['kategori'])   $chip[] = ['kunci' => 'kategori',  'label' => 'Kategori',   'nilai' => $tambahan['kategori']];
    if ($tambahan['standar'])    $chip[] = ['kunci' => 'standar',   'label' => 'Standar',    'nilai' => $tambahan['standar']];
    if ($tambahan['pengelola'])  $chip[] = ['kunci' => 'pengelola', 'label' => 'Pengelola',  'nilai' => $tambahan['pengelola']];
@endphp

@section('content')

<x-public.kepala-halaman
    judul="Data Prasarana"
    remah="Prasarana"
    pengantar="Prasarana olahraga dan kepemudaan se-Jawa Timur beserta titik koordinatnya. Prasarana yang belum memiliki koordinat tetap tercantum pada daftar kartu di bawah peta.">
    @if ($hasil['ok'] && $hasil['total'] > 0)
        <div class="kepala-halaman__angka">
            <div>
                <b class="angka">{{ number_format($hasil['total'], 0, ',', '.') }}</b>
                <span>prasarana sesuai penyaring</span>
            </div>
            <div>
                <b class="angka">{{ number_format($hasil['berkoordinat'], 0, ',', '.') }}</b>
                <span>sudah memiliki titik koordinat</span>
            </div>
        </div>
    @endif
</x-public.kepala-halaman>

<section class="seksi seksi--putih">
    <div class="wadah">

        {{-- ── Penyaring ─────────────────────────────────── --}}
        <form action="{{ route('prasarana.public') }}" method="GET" class="panel-saring animasi-masuk"
              role="search" aria-label="Penyaring prasarana">
            <div class="panel-saring__judul">
                <i class="bi bi-funnel-fill" aria-hidden="true"></i> Cari dan saring
            </div>

            <div class="panel-saring__grid panel-saring__grid--lebar">
                <div class="medan medan--cari">
                    <label for="saringQ">Kata kunci</label>
                    <input type="search" id="saringQ" name="q" class="kendali"
                           value="{{ $filter['q'] }}" placeholder="Nama prasarana atau alamat…" autocomplete="off">
                    <i class="bi bi-search" aria-hidden="true"></i>
                </div>

                <div class="medan">
                    <label for="saringDomain">Bidang</label>
                    <select id="saringDomain" name="domain" class="kendali">
                        <option value="">Semua bidang</option>
                        @foreach ($layanan->daftar() as $d)
                            <option value="{{ $d['slug'] }}"
                                @selected(($filter['domain']['slug'] ?? null) === $d['slug'])>{{ $d['nama'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="medan">
                    <label for="saringKab">Kabupaten/kota</label>
                    <select id="saringKab" name="kabkota" class="kendali">
                        <option value="">Semua kabupaten/kota</option>
                        @foreach ($kabKota as $k)
                            <option value="{{ $k->id }}" @selected($filter['kabkota_id'] === $k->id)>{{ $k->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="medan">
                    <label for="saringCabor">Cabang olahraga</label>
                    <select id="saringCabor" name="cabor" class="kendali" @disabled($cabors->isEmpty())>
                        <option value="">{{ $cabors->isEmpty() ? 'Belum ada kaitan cabor' : 'Semua cabang olahraga' }}</option>
                        @foreach ($cabors as $c)
                            <option value="{{ $c->id }}" @selected($filter['cabor_id'] === $c->id)>{{ $c->nama }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="panel-saring__grid" style="margin-top:14px;">
                @foreach (['kategori' => 'Kategori', 'standar' => 'Standar', 'pengelola' => 'Pengelola'] as $kunci => $label)
                    <div class="medan">
                        <label for="saring{{ $kunci }}">{{ $label }}</label>
                        {{-- Pilihan dibangun dari nilai yang benar-benar ada pada data,
                             sehingga tidak ada pilihan yang pasti tidak menghasilkan apa pun. --}}
                        <select id="saring{{ $kunci }}" name="{{ $kunci }}" class="kendali"
                                @disabled($pilihan[$kunci]->isEmpty())>
                            <option value="">
                                {{ $pilihan[$kunci]->isEmpty() ? $label . ' belum dicatat' : 'Semua ' . strtolower($label) }}
                            </option>
                            @foreach ($pilihan[$kunci] as $nilai)
                                <option value="{{ $nilai }}" @selected($tambahan[$kunci] === $nilai)>{{ $nilai }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            <div class="panel-saring__aksi">
                <span class="teks-halus">Penyaring tercermin pada alamat halaman, sehingga dapat dibagikan.</span>
                @if ($parameter)
                    <a href="{{ route('prasarana.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang</a>
                @endif
                <button type="submit" class="tbl tbl--utama tbl--kecil">
                    <i class="bi bi-search" aria-hidden="true"></i> Terapkan
                </button>
            </div>

            @if ($chip)
                <div class="saring-aktif">
                    <span class="saring-aktif__label">Penyaring aktif:</span>
                    @foreach ($chip as $c)
                        <a class="chip-saring"
                           href="{{ route('prasarana.public', collect($parameter)->except($c['kunci'])->all()) }}"
                           aria-label="Hapus penyaring {{ $c['label'] }}">
                            {{ $c['label'] }}: <b>{{ $c['nilai'] }}</b>
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </form>

        {{-- ── Hasil ─────────────────────────────────────── --}}
        @if ($filter['tahan'])
            <div style="margin-top:28px;">
                <x-public.empty-state
                    judul="Daftar tidak ditampilkan"
                    :pesan="match ($filter['gagal']) {
                        \App\Services\PublicDomainService::GAGAL_DOMAIN_TIDAK_DIKENAL => 'Bidang yang diminta tidak dikenali, sehingga daftar tidak dapat disaring. Daftar sengaja tidak ditampilkan agar tidak terbaca sebagai seluruh data.',
                        \App\Services\PublicDomainService::GAGAL_CABOR_TIDAK_DIKENAL  => 'Cabang olahraga yang diminta tidak dikenali, sehingga daftar tidak dapat disaring.',
                        \App\Services\PublicDomainService::GAGAL_MASTER               => 'Data acuan bidang tidak dapat dibaca saat ini, sehingga penyaring tidak dapat diterapkan.',
                        default => 'Bidang ini belum memiliki data acuan pada sistem, sehingga penyaring tidak dapat diterapkan. Daftar sengaja tidak ditampilkan agar tidak terbaca sebagai seluruh data.',
                    }">
                    <a href="{{ route('prasarana.public') }}" class="tbl tbl--garis tbl--kecil">Lihat tanpa penyaring</a>
                </x-public.empty-state>
            </div>

        @elseif (!$hasil['ok'])
            <div style="margin-top:28px;">
                <x-public.empty-state
                    varian="gagal"
                    judul="Daftar gagal dimuat"
                    pesan="Data prasarana tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.">
                    <a href="{{ url()->full() }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
                </x-public.empty-state>
            </div>

        @elseif (!$adaBaris)
            <div style="margin-top:28px;">
                <x-public.empty-state
                    judul="Data belum tersedia"
                    pesan="Tidak ada prasarana yang cocok dengan penyaring ini. Coba longgarkan kata kunci atau pilihan bidangnya.">
                    @if ($parameter)
                        <a href="{{ route('prasarana.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang penyaring</a>
                    @endif
                </x-public.empty-state>
            </div>

        @else
            {{-- Peta --}}
            @if ($hasil['berkoordinat'] > 0)
                <div class="bar-hasil">
                    <span class="bar-hasil__jumlah">
                        <b class="angka">{{ number_format($hasil['berkoordinat'], 0, ',', '.') }}</b>
                        dari <b class="angka">{{ number_format($hasil['total'], 0, ',', '.') }}</b>
                        prasarana pada penyaring ini memiliki titik koordinat
                    </span>
                </div>

                <div id="petaPrasarana" class="peta"
                     data-titik='@json($hasil['titik'])'
                     role="application"
                     aria-label="Peta persebaran prasarana"></div>

                <p class="peta-gagal" id="petaGagal">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    Peta latar gagal dimuat. Daftar venue di bawah tetap dapat dibaca.
                </p>
            @else
                <div style="margin-top:28px;">
                    <x-public.empty-state
                        judul="Titik koordinat belum tersedia"
                        pesan="Tidak ada prasarana berkoordinat pada penyaring ini, sehingga peta belum dapat ditampilkan. Daftar venue di bawah tetap dapat dibuka." />
                </div>
            @endif

            {{-- Kartu venue --}}
            <div class="venue__kepala animasi-masuk">
                <h2>Daftar Venue</h2>
                <p class="teks-halus">
                    Menampilkan {{ number_format($daftar->firstItem(), 0, ',', '.') }}–{{ number_format($daftar->lastItem(), 0, ',', '.') }}
                    dari {{ number_format($daftar->total(), 0, ',', '.') }} prasarana.
                    Venue yang sudah berfoto ditampilkan lebih dulu, selanjutnya menurut nama.
                    Pilih kartu untuk melihat detailnya.
                </p>
            </div>

            <div class="grid grid--3 animasi-runtun">
                @foreach ($daftar as $i => $venue)
                    <x-public.kartu-venue :venue="$venue" :jeda="($i % 3) * 70" />
                @endforeach
            </div>

            {{ $daftar->links('public.paginasi') }}
        @endif
    </div>
</section>

@if ($adaBaris)
    <x-public.modal-venue />
@endif

@endsection

@push('styles')
@if ($hasil['ok'] && $hasil['berkoordinat'] > 0)
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="{{ asset('css/peta-venue.css') }}">
@endif
@endpush

@push('scripts')
@if ($hasil['ok'] && $hasil['berkoordinat'] > 0)
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="{{ asset('js/peta-venue.js') }}"></script>
<script>
(function () {
    'use strict';

    var wadah = document.getElementById('petaPrasarana');
    if (!wadah || typeof L === 'undefined' || typeof PetaVenue === 'undefined') return;

    var titik;
    try {
        titik = JSON.parse(wadah.dataset.titik);
    } catch (e) {
        wadah.innerHTML = '<div style="padding:24px;text-align:center;">Peta gagal dimuat.</div>';
        return;
    }

    var peta = L.map(wadah, { scrollWheelZoom: false }).setView([-7.5, 112.5], 7);

    // Ubin OpenStreetMap standar, host telanjang — sama dengan halaman bidang.
    var ubin = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">Kontributor OpenStreetMap</a>',
        maxZoom: 18
    });

    var gagalUbin = 0;
    ubin.on('tileerror', function () {
        gagalUbin += 1;
        if (gagalUbin < 3) return;
        var pesan = document.getElementById('petaGagal');
        if (pesan) pesan.classList.add('tampil');
    });
    ubin.addTo(peta);

    var penanda = titik
        .filter(function (t) {
            return typeof t.lat === 'number' && typeof t.lng === 'number' &&
                   isFinite(t.lat) && isFinite(t.lng);
        })
        .map(function (t) {
            return PetaVenue.buatMarker(peta, t, function (data) {
                // Modal venue yang sama dengan kartu di bawah peta.
                if (typeof window.bukaModalVenue === 'function') {
                    window.bukaModalVenue(data.id, data.nama);
                }
            });
        });

    PetaVenue.pasangPenandaTerpilih(peta);

    if (penanda.length) {
        var kelompok = L.featureGroup(penanda);
        peta.fitBounds(kelompok.getBounds().pad(0.15));
    }

    function segarkanUkuran() { peta.invalidateSize(); }
    requestAnimationFrame(segarkanUkuran);
    window.addEventListener('load', segarkanUkuran);
    window.addEventListener('resize', segarkanUkuran);
    if ('ResizeObserver' in window) new ResizeObserver(segarkanUkuran).observe(wadah);
})();
</script>
@endif

@if ($adaBaris)
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/modal-venue.js') }}"></script>
@endif
@endpush
