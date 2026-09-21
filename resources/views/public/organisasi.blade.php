@extends('layouts.public')

@section('title', 'Data Organisasi')
@section('description', 'Daftar organisasi keolahragaan dan kepemudaan Provinsi Jawa Timur yang tercatat pada SPORTIF.')

@php
    $layanan  = app(\App\Services\PublicDomainService::class);

    // Label wilayah pada kartu. Murni penyajian: skala Provinsi ditulis
    // "Jawa Timur", organisasi kabupaten/kota tetap memakai wilayah aslinya.
    $wilayahOrganisasi = function ($org) {
        if (($org->skala->nama ?? null) === 'Provinsi') {
            return 'Jawa Timur';
        }
        return $org->kabKota->name ?? 'Kabupaten/kota belum dicatat';
    };
    $daftar   = $hasil['data'];
    $adaBaris = $hasil['ok'] && $daftar && $daftar->total() > 0;

    $parameter = array_filter(request()->only(['q', 'domain', 'kabkota', 'skala']), fn ($v) => $v !== null && $v !== '');

    $chip = [];
    if ($filter['q'])            $chip[] = ['kunci' => 'q',       'label' => 'Kata kunci', 'nilai' => $filter['q']];
    if ($filter['domain'])       $chip[] = ['kunci' => 'domain',  'label' => 'Bidang',     'nilai' => $filter['domain']['nama']];
    if ($filter['kabkota_nama']) $chip[] = ['kunci' => 'kabkota', 'label' => 'Kab/Kota',   'nilai' => $filter['kabkota_nama']];
    if ($skalaId && $skala->firstWhere('id', $skalaId)) {
        $chip[] = ['kunci' => 'skala', 'label' => 'Skala', 'nilai' => $skala->firstWhere('id', $skalaId)->nama];
    }
@endphp

@section('content')

<x-public.kepala-halaman
    judul="Data Organisasi"
    remah="Organisasi"
    pengantar="Organisasi keolahragaan dan kepemudaan yang berstatus aktif pada SPORTIF. Nama narahubung serta kontak organisasi tidak disajikan kepada publik.">
    @if ($adaBaris)
        <div class="kepala-halaman__angka">
            <div>
                <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b>
                <span>organisasi aktif sesuai penyaring</span>
            </div>
        </div>
    @endif
</x-public.kepala-halaman>

<section class="seksi seksi--putih">
    <div class="wadah">

        <form action="{{ route('organisasi.public') }}" method="GET" class="panel-saring animasi-masuk"
              role="search" aria-label="Penyaring organisasi">
            <div class="panel-saring__judul">
                <i class="bi bi-funnel-fill" aria-hidden="true"></i> Cari dan saring
            </div>

            <div class="panel-saring__grid panel-saring__grid--lebar">
                <div class="medan medan--cari">
                    <label for="saringQ">Kata kunci</label>
                    <input type="search" id="saringQ" name="q" class="kendali"
                           value="{{ $filter['q'] }}" placeholder="Nama organisasi…" autocomplete="off">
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
                    <label for="saringSkala">Skala</label>
                    <select id="saringSkala" name="skala" class="kendali" @disabled($skala->isEmpty())>
                        <option value="">Semua skala</option>
                        @foreach ($skala as $s)
                            <option value="{{ $s->id }}" @selected($skalaId === $s->id)>{{ $s->nama }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="panel-saring__aksi">
                <span class="teks-halus">Penyaring tercermin pada alamat halaman, sehingga dapat dibagikan.</span>
                @if ($parameter)
                    <a href="{{ route('organisasi.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang</a>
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
                           href="{{ route('organisasi.public', collect($parameter)->except($c['kunci'])->all()) }}"
                           aria-label="Hapus penyaring {{ $c['label'] }}">
                            {{ $c['label'] }}: <b>{{ $c['nilai'] }}</b>
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </form>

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
                    <a href="{{ route('organisasi.public') }}" class="tbl tbl--garis tbl--kecil">Lihat tanpa penyaring</a>
                </x-public.empty-state>
            </div>

        @elseif (!$hasil['ok'])
            <div style="margin-top:28px;">
                <x-public.empty-state
                    varian="gagal"
                    judul="Daftar gagal dimuat"
                    pesan="Data organisasi tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.">
                    <a href="{{ url()->full() }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
                </x-public.empty-state>
            </div>

        @elseif (!$adaBaris)
            <div style="margin-top:28px;">
                <x-public.empty-state
                    judul="Data belum tersedia"
                    pesan="Tidak ada organisasi aktif yang cocok dengan penyaring ini.">
                    @if ($parameter)
                        <a href="{{ route('organisasi.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang penyaring</a>
                    @endif
                </x-public.empty-state>
            </div>

        @else
            <div class="bar-hasil">
                <span class="bar-hasil__jumlah">
                    Menampilkan <b class="angka">{{ number_format($daftar->firstItem(), 0, ',', '.') }}–{{ number_format($daftar->lastItem(), 0, ',', '.') }}</b>
                    dari <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b> organisasi aktif
                </span>
                <span class="teks-halus">Urut menurut nama</span>
            </div>

            <div class="grid grid--3 animasi-runtun">
                @foreach ($daftar as $i => $org)
                    <button type="button" class="kartu-organisasi animasi-masuk pemicu-organisasi"
                            data-organisasi="{{ $org->id }}" data-nama="{{ $org->nama }}"
                            aria-haspopup="dialog" style="--jeda: {{ ($i % 3) * 70 }}ms">
                        <span class="area-logo" data-logo>
                            @if ($org->logo)
                                <img src="{{ asset('storage/' . $org->logo) }}"
                                     alt="Logo {{ $org->nama }}" loading="lazy" decoding="async">
                                <i class="bi bi-diagram-3-fill" aria-hidden="true" hidden></i>
                            @else
                                <i class="bi bi-diagram-3-fill" aria-hidden="true"></i>
                            @endif
                        </span>

                        <span class="kartu-organisasi__nama">{{ $org->nama }}</span>

                        <span class="kartu-organisasi__meta">
                            <span><i class="bi bi-geo-alt" aria-hidden="true"></i>
                                {{-- Aturan tampilan: organisasi berskala Provinsi menaungi seluruh
                                     Jawa Timur, jadi wilayahnya ditulis begitu alih-alih "belum
                                     dicatat". Data wilayah yang tersimpan tidak diubah. --}}
                                {{ $wilayahOrganisasi($org) }}</span>
                        </span>

                        <span class="kartu-organisasi__chip">
                            @if ($org->jenis)
                                <span class="chip chip-netral">{{ $org->jenis->nama }}</span>
                            @endif
                            @if ($org->skala)
                                <span class="chip chip-kosong">{{ $org->skala->nama }}</span>
                            @endif
                        </span>

                        <span class="kartu-organisasi__aksi">
                            Lihat Detail <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </span>
                    </button>
                @endforeach
            </div>

            {{ $daftar->links('public.paginasi') }}
        @endif
    </div>
</section>

@if ($adaBaris)
    <div class="modal fade" id="modalOrganisasi" tabindex="-1" aria-hidden="true" aria-labelledby="modalOrganisasiJudul">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    {{-- Logo dan nama menjadi kepala modal; keduanya diisi oleh JS
                         saat detail selesai dimuat. --}}
                    <div class="modal-kepala">
                        <span class="area-logo" data-logo id="modalOrganisasiLogo">
                            <i class="bi bi-diagram-3-fill" aria-hidden="true"></i>
                        </span>
                        <div class="modal-kepala__teks">
                            <h2 class="modal-title" id="modalOrganisasiJudul">Detail organisasi</h2>
                            <div class="modal-kepala__sub" id="modalOrganisasiSub"></div>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup dialog">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body" id="modalOrganisasiIsi" aria-live="polite"></div>
                <div class="modal-footer" id="modalOrganisasiKaki"></div>
            </div>
        </div>
    </div>
@endif

@endsection

@push('scripts')
@if ($adaBaris)
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    'use strict';

    var simpul = document.getElementById('modalOrganisasi');
    var isi    = document.getElementById('modalOrganisasiIsi');
    var kaki   = document.getElementById('modalOrganisasiKaki');
    var judul  = document.getElementById('modalOrganisasiJudul');
    var logoWadah = document.getElementById('modalOrganisasiLogo');
    var sub    = document.getElementById('modalOrganisasiSub');
    if (!simpul || !isi || typeof bootstrap === 'undefined') return;

    var modal = new bootstrap.Modal(simpul);
    var permintaanKe = 0;
    var batalkan = null;
    var pemicuTerakhir = null;

    function el(tag, kelas, teks) {
        var n = document.createElement(tag);
        if (kelas) n.className = kelas;
        if (teks != null) n.textContent = teks;
        return n;
    }

    function baris(label, nilai) {
        if (nilai == null || nilai === '') return null;
        var d = document.createElement('div');
        d.appendChild(el('dt', null, label));
        d.appendChild(el('dd', null, nilai));
        return d;
    }

    function keadaanMemuat(nama) {
        judul.textContent = nama || 'Detail organisasi';
        sub.innerHTML = '';
        logoWadah.innerHTML = '<i class="bi bi-diagram-3-fill" aria-hidden="true"></i>';
        kaki.innerHTML = '';
        isi.innerHTML = '';
        var w = el('div', 'detail-keadaan');
        w.appendChild(el('span', 'detail-pemuat'));
        w.appendChild(el('p', null, 'Memuat detail organisasi…'));
        isi.appendChild(w);
    }

    function keadaanGagal(id, nama) {
        kaki.innerHTML = '';
        isi.innerHTML =
            '<div class="keadaan keadaan--gagal keadaan--ramping">' +
            '<i class="bi bi-exclamation-triangle keadaan__ikon" aria-hidden="true"></i>' +
            '<div class="keadaan__judul">Detail gagal dimuat</div>' +
            '<p class="keadaan__pesan">Data organisasi tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.</p>' +
            '<div class="keadaan__aksi"><button type="button" class="tbl tbl--garis tbl--kecil" id="orgCobaLagi">Coba lagi</button></div>' +
            '</div>';
        var ulang = document.getElementById('orgCobaLagi');
        if (ulang) ulang.addEventListener('click', function () { muat(id, nama); });
    }

    // Teks dari basis data dipasang lewat textContent, bukan HTML mentah.
    // Kepala modal: logo (dengan ikon pengganti) + nama + baris ringkas.
    function gambarKepala(d) {
        judul.textContent = d.nama || 'Detail organisasi';

        logoWadah.innerHTML = '';
        var cadangan = document.createElement('i');
        cadangan.className = 'bi bi-diagram-3-fill';
        cadangan.setAttribute('aria-hidden', 'true');

        if (d.logo) {
            var img = document.createElement('img');
            img.src = d.logo;
            img.alt = 'Logo ' + (d.nama || 'organisasi');
            img.addEventListener('error', function () {
                img.hidden = true;
                cadangan.hidden = false;
            });
            cadangan.hidden = true;
            logoWadah.appendChild(img);
        }
        logoWadah.appendChild(cadangan);

        sub.innerHTML = '';
        [d.bidang, d.wilayah, d.skala].filter(Boolean).forEach(function (teks, i) {
            if (i) sub.appendChild(el('span', null, '·'));
            sub.appendChild(el('span', null, teks));
        });
    }

    function gambar(d) {
        gambarKepala(d);
        isi.innerHTML = '';

        // Informasi organisasi: dua kolom di desktop, satu di ponsel.
        var dl = el('dl', 'detail-daftar detail-daftar--dua');
        [
            baris('Bidang', d.bidang),
            baris('Wilayah', d.wilayah),
            baris('Skala', d.skala),
            baris('Status', d.status),
            baris('SK pendirian', d.sk_pendirian),
            baris('Tanggal SK', d.tgl_sk_pendirian),
            baris('Alamat', d.alamat)
        ].forEach(function (b) { if (b) dl.appendChild(b); });
        if (!dl.children.length) dl.appendChild(baris('Informasi', 'Belum tercatat.'));
        isi.appendChild(dl);

        var blok = el('section', 'detail-blok');
        blok.appendChild(el('h3', null, 'Pengurus'));
        if (d.pengurus && d.pengurus.length) {
            var ul = el('ul', 'venue-detail__fasilitas');
            d.pengurus.forEach(function (p) {
                [['Ketua', p.ketua], ['Sekretaris', p.sekretaris], ['Bendahara', p.bendahara]].forEach(function (pasangan) {
                    if (!pasangan[1]) return;
                    var li = document.createElement('li');
                    var ic = document.createElement('i');
                    ic.className = 'bi bi-person-badge';
                    ic.setAttribute('aria-hidden', 'true');
                    li.appendChild(ic);
                    var s = document.createElement('span');
                    s.appendChild(el('span', 'venue-detail__fasilitas-nama', pasangan[1]));
                    s.appendChild(el('span', 'teks-halus', pasangan[0] + (p.periode ? ' · ' + p.periode : '')));
                    li.appendChild(s);
                    ul.appendChild(li);
                });
            });
            if (ul.children.length) {
                blok.appendChild(ul);
            } else {
                blok.appendChild(el('p', 'teks-halus', 'Susunan pengurus belum dicatat.'));
            }
        } else {
            blok.appendChild(el('p', 'teks-halus', 'Susunan pengurus belum dicatat.'));
        }
        isi.appendChild(blok);

        kaki.innerHTML = '';
        var tutup = el('button', 'tbl tbl--garis tbl--kecil', 'Tutup');
        tutup.type = 'button';
        tutup.setAttribute('data-bs-dismiss', 'modal');
        kaki.appendChild(tutup);
    }

    function muat(id, nama) {
        var ke = ++permintaanKe;
        keadaanMemuat(nama);
        if (batalkan) batalkan.abort();
        batalkan = ('AbortController' in window) ? new AbortController() : null;

        fetch('/api/v1/public/organisasi/' + encodeURIComponent(id), {
            headers: { 'Accept': 'application/json' },
            signal: batalkan ? batalkan.signal : undefined
        })
            .then(function (r) { if (!r.ok) throw new Error('status ' + r.status); return r.json(); })
            .then(function (d) { if (ke === permintaanKe) gambar(d); })
            .catch(function (e) {
                if (e && e.name === 'AbortError') return;
                if (ke === permintaanKe) keadaanGagal(id, nama);
            });
    }

    Array.prototype.forEach.call(document.querySelectorAll('.pemicu-organisasi'), function (tombol) {
        tombol.addEventListener('click', function () {
            pemicuTerakhir = tombol;
            modal.show();
            muat(tombol.dataset.organisasi, tombol.dataset.nama);
        });
    });

    simpul.addEventListener('hidden.bs.modal', function () {
        if (batalkan) { batalkan.abort(); batalkan = null; }
        permintaanKe += 1;
        if (pemicuTerakhir) pemicuTerakhir.focus();
    });
})();
</script>
@endif
@endpush
