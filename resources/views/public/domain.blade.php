@extends('layouts.public')

@section('title', $domain['nama'])
@section('description', $domain['pengantar'])

@php
    $layanan = app(\App\Services\PublicDomainService::class);
    $label   = $layanan->labelStatus($ringkas['status']);
@endphp

@section('content')

<section class="kepala-domain">
    <div class="kepala-domain__lapisan" aria-hidden="true">
        <span class="hero__bola hero__bola--kanan"></span>
        <span class="hero__kisi"></span>
    </div>

    <div class="wadah">
        <nav class="remah" aria-label="Remah roti">
            <a href="{{ route('landing') }}">Beranda</a>
            <span aria-hidden="true">/</span>
            <span>{{ $domain['nama'] }}</span>
        </nav>

        <div class="kepala-domain__baris">
            <span class="kepala-domain__ikon"
                  style="background: {{ $domain['aksen']['latar'] }}; color: {{ $domain['aksen']['ikon'] }};">
                <i class="{{ 'bi ' . $domain['ikon'] }}" aria-hidden="true"></i>
            </span>
            <div class="kepala-domain__teks">
                <h1>{{ $domain['nama'] }}</h1>
                <p>{{ $domain['pengantar'] }}</p>
                <div class="kepala-domain__chip">
                    <span class="chip {{ $label['kelas'] }}">{{ $label['teks'] }}</span>
                    @if (!empty($domain['dasar']))
                        <span class="chip chip-netral">{{ $domain['dasar'] }}</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>

@if ($ringkas['status'] === 'gagal')

    <section class="seksi seksi--putih">
        <div class="wadah">
            <x-public.empty-state
                varian="gagal"
                judul="Data bidang gagal dimuat"
                pesan="Sistem tidak dapat membaca data untuk bidang ini saat ini. Ini bukan berarti datanya kosong.">
                <a href="{{ $domain['url'] }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
            </x-public.empty-state>
        </div>
    </section>

@elseif ($ringkas['status'] === 'kosong')

    <section class="seksi seksi--putih">
        <div class="wadah">
            <x-public.empty-state
                judul="Data belum tersedia"
                pesan="Data publik untuk bidang ini belum tersedia. Halaman ini akan menampilkan data begitu tersedia.">
                <a href="{{ route('landing') }}#bidang" class="tbl tbl--garis tbl--kecil">
                    Lihat bidang yang sudah tersedia
                </a>
            </x-public.empty-state>
        </div>
    </section>

@else

    {{-- ── Akses data ──────────────────────────────────── --}}
    @if (count($ringkas['kartu']) > 0)
        <section class="seksi seksi--putih">
            <div class="wadah">
                <div class="seksi__kepala animasi-masuk">
                    <h2>Akses Data</h2>
                    <p>Setiap kartu membuka halaman daftar dengan penyaringan bidang yang sudah terpasang.</p>
                </div>

                <div class="grid grid--3 animasi-runtun">
                    @foreach ($ringkas['kartu'] as $i => $kartu)
                        <a href="{{ $kartu['url'] }}" class="kartu-akses animasi-masuk"
                           style="--aksen-ikon: {{ $kartu['warna'] ?? '#087F73' }};
                                  --aksen-latar: {{ $kartu['latar'] ?? '#EAF5F2' }};
                                  --jeda: {{ $i * 70 }}ms;">
                            {{-- Watermark dekoratif, tidak dibacakan pembaca layar. --}}
                            <i class="{{ 'bi ' . ($kartu['ikon'] ?? 'bi-collection') }} kartu-akses__cap" aria-hidden="true"></i>

                            <span class="kartu-akses__ikon">
                                <i class="{{ 'bi ' . ($kartu['ikon'] ?? 'bi-collection') }}" aria-hidden="true"></i>
                            </span>
                            <span class="kartu-akses__label">{{ $kartu['label'] }}</span>
                            <span class="kartu-akses__jumlah angka">
                                {{ number_format($kartu['jumlah'], 0, ',', '.') }} data
                            </span>
                            <span class="kartu-akses__aksi">Lihat data <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                        </a>
                    @endforeach
                </div>

                @if (!empty($ringkas['angka']['cabor']))
                    <p class="catatan-lingkup" style="margin-top:24px;">
                        <i class="bi bi-list-check" aria-hidden="true"></i>
                        <span>
                            Tercatat {{ number_format($ringkas['angka']['cabor'], 0, ',', '.') }} cabang olahraga
                            pada bidang ini. Halaman daftar cabang olahraga belum tersedia.
                        </span>
                    </p>
                @endif

                @foreach ($ringkas['catatan'] as $catatan)
                    <p class="catatan-lingkup" style="margin-top:12px;">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <span>{{ $catatan }}</span>
                    </p>
                @endforeach
            </div>
        </section>
    @else
        <section class="seksi seksi--putih">
            <div class="wadah">
                @if (!empty($ringkas['angka']['cabor']))
                    <p class="catatan-lingkup">
                        <i class="bi bi-list-check" aria-hidden="true"></i>
                        <span>
                            Tercatat {{ number_format($ringkas['angka']['cabor'], 0, ',', '.') }} cabang olahraga
                            pada bidang ini. Halaman daftar cabang olahraga belum tersedia.
                        </span>
                    </p>
                @endif

                @foreach ($ringkas['catatan'] as $catatan)
                    <p class="catatan-lingkup" style="margin-top:12px;">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <span>{{ $catatan }}</span>
                    </p>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ── Agenda bidang ───────────────────────────────── --}}
    @if ($agenda !== null)
        <section class="seksi seksi--tosca">
            <div class="wadah">
                <div class="seksi__kepala animasi-masuk">
                    <h2>Agenda Terdekat</h2>
                    <p>Kegiatan pada bidang ini yang sudah disetujui untuk dipublikasikan dan belum berlangsung.</p>
                </div>

                @if (!$agenda['ok'])
                    <x-public.empty-state
                        varian="gagal"
                        judul="Agenda gagal dimuat"
                        pesan="Data kegiatan tidak dapat dibaca saat ini." />
                @elseif ($agenda['item']->isEmpty())
                    <x-public.empty-state
                        judul="Data belum tersedia"
                        pesan="Belum ada kegiatan mendatang yang dipublikasikan pada bidang ini." />
                @else
                    @php
                        $bulanRingkas = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
                                         'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                    @endphp
                    <div class="agenda__daftar animasi-masuk" style="margin-top:0;">
                        @foreach ($agenda['item'] as $event)
                            <div class="agenda__item">
                                <div class="agenda__tanggal">
                                    @if ($event->tanggal_mulai)
                                        <b>{{ $event->tanggal_mulai->format('d') }}</b>
                                        <span>{{ $bulanRingkas[(int) $event->tanggal_mulai->format('n')] }}</span>
                                    @else
                                        <b>—</b><span>TBA</span>
                                    @endif
                                </div>
                                <div>
                                    <div class="agenda__judul">{{ $event->nama }}</div>
                                    <div class="agenda__meta">
                                        @if ($event->lokasi_kegiatan)
                                            <span><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ $event->lokasi_kegiatan }}</span>
                                        @endif
                                        @if ($event->skala)
                                            <span><i class="bi bi-diagram-3" aria-hidden="true"></i> {{ $event->skala->nama }}</span>
                                        @endif
                                        @if ($event->penyelenggara)
                                            <span><i class="bi bi-building" aria-hidden="true"></i> {{ $event->penyelenggara }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- ── Persebaran prasarana ────────────────────────── --}}
    @if ($titikPeta !== null && ($titikPeta['total'] > 0 || !$titikPeta['ok']))
        <section class="seksi seksi--putih">
            <div class="wadah">
                <div class="seksi__kepala animasi-masuk">
                    <h2>Persebaran Prasarana</h2>
                    @if ($titikPeta['ok'])
                        <p>
                            {{ number_format($titikPeta['berkoordinat'], 0, ',', '.') }} dari
                            {{ number_format($titikPeta['total'], 0, ',', '.') }} prasarana pada bidang ini
                            telah memiliki titik koordinat.
                        </p>
                    @endif
                </div>

                @if (!$titikPeta['ok'])
                    <x-public.empty-state
                        varian="gagal"
                        judul="Peta gagal dimuat"
                        pesan="Data koordinat prasarana tidak dapat dibaca saat ini." />
                @else
                    @if ($titikPeta['berkoordinat'] === 0)
                        <x-public.empty-state
                            judul="Titik koordinat belum tersedia"
                            pesan="Prasarana pada bidang ini belum memiliki titik koordinat, sehingga peta belum dapat ditampilkan. Daftar venue di bawah tetap dapat dibuka." />
                    @else
                        <div id="petaDomain" class="peta"
                             data-titik='@json($titikPeta['titik'])'
                             role="application"
                             aria-label="Peta persebaran prasarana {{ $domain['nama'] }}"></div>

                        <p class="peta-gagal" id="petaGagal">
                            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                            Peta latar gagal dimuat. Daftar venue di bawah tetap dapat dibaca.
                        </p>
                    @endif

                    {{-- Kartu venue. Venue tanpa koordinat ikut tampil di sini,
                         karena daftar ini tidak bergantung pada peta. --}}
                    @if (!empty($titikPeta['venue']))
                        <div class="venue__kepala animasi-masuk">
                            <h3>Daftar Venue</h3>
                            <p class="teks-halus">
                                Menampilkan {{ number_format(count($titikPeta['venue']), 0, ',', '.') }}
                                dari {{ number_format($titikPeta['total'], 0, ',', '.') }} prasarana pada bidang ini.
                                Venue yang sudah berfoto ditampilkan lebih dulu, selanjutnya menurut nama.
                                Pilih kartu untuk melihat detailnya.
                            </p>
                        </div>

                        <div class="grid grid--3 animasi-runtun">
                            @foreach ($titikPeta['venue'] as $i => $venue)
                                <x-public.kartu-venue :venue="$venue" :jeda="($i % 3) * 70" />
                            @endforeach
                        </div>
                    @endif

                    <div style="margin-top:24px;">
                        <a href="{{ route('prasarana.public', ['domain' => $domain['slug']]) }}" class="tbl tbl--garis tbl--kecil">
                            Buka peta dan daftar lengkap
                        </a>
                    </div>
                @endif
            </div>
        </section>
    @endif

@endif

{{-- ── Modal detail venue ──────────────────────────────── --}}
@if ($titikPeta !== null && $titikPeta['ok'] && !empty($titikPeta['venue']))
    <x-public.modal-venue />
@endif

@endsection

@push('styles')
@if ($titikPeta !== null && $titikPeta['ok'] && $titikPeta['berkoordinat'] > 0)
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="{{ asset('css/peta-venue.css') }}">
@endif
@endpush

@push('scripts')
@if ($titikPeta !== null && $titikPeta['ok'] && $titikPeta['berkoordinat'] > 0)
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="{{ asset('js/peta-venue.js') }}"></script>
<script>
(function () {
    'use strict';

    var wadah = document.getElementById('petaDomain');
    if (!wadah || typeof L === 'undefined') return;

    var titik;
    try {
        titik = JSON.parse(wadah.dataset.titik);
    } catch (e) {
        wadah.innerHTML = '<div style="padding:24px;text-align:center;color:#B3261E;">Peta gagal dimuat.</div>';
        return;
    }

    var peta = L.map(wadah, { scrollWheelZoom: false }).setView([-7.5, 112.5], 7);

    // Ubin OpenStreetMap standar: tanpa kunci API dan tanpa biaya untuk
    // penggunaan bervolume rendah seperti ini. Atribusi wajib dipertahankan.
    var ubin = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">Kontributor OpenStreetMap</a>',
        maxZoom: 18
    });

    var gagalUbin = 0;
    ubin.on('tileerror', function () {
        gagalUbin += 1;
        // Satu ubin gagal bisa jadi kebetulan; beberapa berarti ada masalah.
        if (gagalUbin < 3) return;
        var pesan = document.getElementById('petaGagal');
        if (pesan) pesan.classList.add('tampil');
    });

    ubin.addTo(peta);

    if (typeof PetaVenue === 'undefined') return;

    // Hanya koordinat yang benar-benar angka terhingga yang diberi marker.
    // Venue tanpa koordinat tetap ada pada petak kartu di bawah peta.
    var penanda = titik
        .filter(function (t) {
            return typeof t.lat === 'number' && typeof t.lng === 'number' &&
                   isFinite(t.lat) && isFinite(t.lng);
        })
        .map(function (t) {
            return PetaVenue.buatMarker(peta, t, function (data) {
                // Memakai kembali modal venue halaman ini, bukan modal kedua.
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

    // Ukuran kontainer baru pasti benar setelah tata letak selesai; tanpa ini
    // peta bisa tampil terpotong atau abu-abu.
    function segarkanUkuran() { peta.invalidateSize(); }

    requestAnimationFrame(segarkanUkuran);
    window.addEventListener('load', segarkanUkuran);
    window.addEventListener('resize', segarkanUkuran);

    if ('ResizeObserver' in window) {
        new ResizeObserver(segarkanUkuran).observe(wadah);
    }
})();
</script>
@endif

@if ($titikPeta !== null && $titikPeta['ok'] && !empty($titikPeta['venue']))
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/modal-venue.js') }}"></script>
@endif

@endpush
