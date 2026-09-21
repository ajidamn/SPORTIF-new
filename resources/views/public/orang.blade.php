@extends('layouts.public')

@section('title', 'Data Insan Olahraga')
@section('description', 'Daftar insan kepemudaan dan keolahragaan Provinsi Jawa Timur yang tercatat pada SPORTIF.')

@php
    $layanan  = app(\App\Services\PublicDomainService::class);
    $daftar   = $hasil['data'];
    $adaBaris = $hasil['ok'] && $daftar && $daftar->total() > 0;

    // Chip penyaring aktif. Setiap chip menautkan URL yang sama tanpa satu
    // parameter, sehingga menekan "x" benar-benar melepas penyaring itu saja.
    $parameter = array_filter(request()->only(['q', 'domain', 'peran', 'kabkota', 'cabor']), fn ($v) => $v !== null && $v !== '');
    $chip = [];
    if ($filter['q'])            $chip[] = ['kunci' => 'q',       'label' => 'Kata kunci', 'nilai' => $filter['q']];
    if ($filter['domain'])       $chip[] = ['kunci' => 'domain',  'label' => 'Bidang',     'nilai' => $filter['domain']['nama']];
    if ($filter['peran_nama'])   $chip[] = ['kunci' => 'peran',   'label' => 'Peran',      'nilai' => $filter['peran_nama']];
    if ($filter['cabor_nama'])   $chip[] = ['kunci' => 'cabor',   'label' => 'Cabor',      'nilai' => $filter['cabor_nama']];
    if ($filter['kabkota_nama']) $chip[] = ['kunci' => 'kabkota', 'label' => 'Domisili',   'nilai' => $filter['kabkota_nama']];
@endphp

@section('content')

<x-public.kepala-halaman
    judul="Data Insan Olahraga"
    remah="Data Insan"
    pengantar="Insan kepemudaan dan keolahragaan yang tercatat pada SPORTIF. Identitas pribadi tidak ditampilkan: nomor induk kependudukan, alamat, dan kontak tidak disajikan kepada publik.">
    @if ($adaBaris)
        <div class="kepala-halaman__angka">
            <div>
                <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b>
                <span>orang sesuai penyaring</span>
            </div>
        </div>
    @endif
</x-public.kepala-halaman>

<section class="seksi seksi--putih">
    <div class="wadah">

        {{-- ── Penyaring ─────────────────────────────────── --}}
        <form action="{{ route('orang.public') }}" method="GET" class="panel-saring animasi-masuk"
              role="search" aria-label="Penyaring data insan">
            <div class="panel-saring__judul">
                <i class="bi bi-funnel-fill" aria-hidden="true"></i> Cari dan saring
            </div>

            <div class="panel-saring__grid panel-saring__grid--lebar">
                <div class="medan medan--cari">
                    <label for="saringQ">Kata kunci</label>
                    <input type="search" id="saringQ" name="q" class="kendali"
                           value="{{ $filter['q'] }}" placeholder="Nama atau ID SPORTIF…" autocomplete="off">
                    <i class="bi bi-search" aria-hidden="true"></i>
                </div>

                <div class="medan">
                    <label for="saringDomain">Bidang</label>
                    <select id="saringDomain" name="domain" class="kendali" data-muat-ulang>
                        <option value="">Semua bidang</option>
                        @foreach ($layanan->daftar() as $d)
                            <option value="{{ $d['slug'] }}"
                                @selected(($filter['domain']['slug'] ?? null) === $d['slug'])>{{ $d['nama'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="medan">
                    <label for="saringPeran">Peran</label>
                    <select id="saringPeran" name="peran" class="kendali" @disabled($peran->isEmpty())>
                        <option value="">{{ $peran->isEmpty() ? 'Pilih bidang dulu' : 'Semua peran' }}</option>
                        @foreach ($peran as $p)
                            <option value="{{ \App\Services\PublicDomainService::slugPeran($p->nama) }}"
                                @selected($filter['peran_nama'] === $p->nama)>{{ $p->nama }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="medan">
                    <label for="saringKab">Domisili</label>
                    <select id="saringKab" name="kabkota" class="kendali">
                        <option value="">Semua kabupaten/kota</option>
                        @foreach ($kabKota as $k)
                            <option value="{{ $k->id }}" @selected($filter['kabkota_id'] === $k->id)>{{ $k->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($cabors->isNotEmpty())
                <div class="panel-saring__grid" style="margin-top:14px;">
                    <div class="medan">
                        <label for="saringCabor">Cabang olahraga</label>
                        <select id="saringCabor" name="cabor" class="kendali">
                            <option value="">Semua cabang olahraga</option>
                            @foreach ($cabors as $c)
                                <option value="{{ $c->id }}" @selected($filter['cabor_id'] === $c->id)>{{ $c->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            <div class="panel-saring__aksi">
                <span class="teks-halus">Penyaring tercermin pada alamat halaman, sehingga dapat dibagikan.</span>
                @if ($parameter)
                    <a href="{{ route('orang.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang</a>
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
                           href="{{ route('orang.public', collect($parameter)->except($c['kunci'])->all()) }}"
                           aria-label="Hapus penyaring {{ $c['label'] }}">
                            {{ $c['label'] }}: <b>{{ $c['nilai'] }}</b>
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </form>

        {{-- ── Peringatan parameter ───────────────────────── --}}
        @if ($filter['peringatan'])
            <p class="catatan-lingkup" style="margin-top:20px;">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                <span>Peran yang diminta tidak tersedia pada bidang ini, sehingga penyaring peran tidak diterapkan.</span>
            </p>
        @endif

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
                    <a href="{{ route('orang.public') }}" class="tbl tbl--garis tbl--kecil">Lihat tanpa penyaring</a>
                </x-public.empty-state>
            </div>

        @elseif (!$hasil['ok'])
            <div style="margin-top:28px;">
                <x-public.empty-state
                    varian="gagal"
                    judul="Daftar gagal dimuat"
                    pesan="Data insan tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.">
                    <a href="{{ url()->full() }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
                </x-public.empty-state>
            </div>

        @elseif (!$adaBaris)
            <div style="margin-top:28px;">
                <x-public.empty-state
                    judul="Data belum tersedia"
                    pesan="Tidak ada insan yang cocok dengan penyaring ini. Coba longgarkan kata kunci atau pilihan bidangnya.">
                    @if ($parameter)
                        <a href="{{ route('orang.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang penyaring</a>
                    @endif
                </x-public.empty-state>
            </div>

        @else
            <div class="bar-hasil">
                <span class="bar-hasil__jumlah">
                    Menampilkan <b class="angka">{{ number_format($daftar->firstItem(), 0, ',', '.') }}–{{ number_format($daftar->lastItem(), 0, ',', '.') }}</b>
                    dari <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b> insan terdata
                </span>
                <span class="teks-halus">Urut menurut nama · pilih nama untuk melihat detail</span>
            </div>

            <div class="tabel-bungkus animasi-masuk">
                <div class="tabel-gulir">
                    <table class="tabel-publik">
                        <caption class="sr-saja">Daftar insan olahraga sesuai penyaring yang aktif</caption>
                        <thead>
                            <tr>
                                <th scope="col">Nama</th>
                                <th scope="col">ID SPORTIF</th>
                                <th scope="col">Jenis kelamin</th>
                                <th scope="col">Domisili</th>
                                <th scope="col">Peran</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daftar as $orang)
                                @php
                                    $peranOrang = $orang->statusList
                                        ->map(fn ($s) => $s->peran->nama ?? null)
                                        ->filter()->unique()->values();
                                @endphp
                                <tr>
                                    <td data-label="Nama">
                                        {{-- Nama adalah pemicu detail. <button> dipakai agar
                                             dapat dicapai keyboard dan punya keadaan fokus;
                                             gayanya menyerupai tautan tosca. --}}
                                        <button type="button" class="tautan-pemicu pemicu-orang"
                                                data-orang="{{ $orang->id }}" data-nama="{{ $orang->nama }}"
                                                aria-haspopup="dialog">{{ $orang->nama }}</button>
                                        @if ($orang->disabilitas)
                                            <span class="chip chip-netral" style="margin-left:8px;">Disabilitas</span>
                                        @endif
                                    </td>
                                    <td data-label="ID SPORTIF">
                                        <span class="tabel-publik__id">{{ $orang->sportif_id ?: '—' }}</span>
                                    </td>
                                    <td data-label="Jenis kelamin">
                                        {{ $orang->gender === 'L' ? 'Laki-laki' : ($orang->gender === 'P' ? 'Perempuan' : '—') }}
                                    </td>
                                    <td data-label="Domisili">{{ $orang->domisili->name ?? '—' }}</td>
                                    <td data-label="Peran">
                                        @forelse ($peranOrang as $namaPeran)
                                            <span class="chip chip-netral">{{ $namaPeran }}</span>
                                        @empty
                                            <span class="teks-halus">Belum dicatat</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $daftar->links('public.paginasi') }}
        @endif
    </div>
</section>

{{-- ── Modal detail insan ─────────────────────────────────── --}}
@if ($adaBaris)
    <div class="modal fade" id="modalOrang" tabindex="-1" aria-hidden="true" aria-labelledby="modalOrangJudul">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="modalOrangJudul">Detail insan</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup dialog">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="modal-body" id="modalOrangIsi" aria-live="polite"></div>
                <div class="modal-footer" id="modalOrangKaki"></div>
            </div>
        </div>
    </div>
@endif

@endsection

@push('scripts')
<script>
(function () {
    'use strict';

    // Mengganti pilihan bidang memuat ulang halaman supaya daftar peran dan
    // cabor ikut menyesuaikan; penyaring lain tetap terbawa.
    var pilihDomain = document.querySelector('[data-muat-ulang]');
    if (pilihDomain) {
        pilihDomain.addEventListener('change', function () {
            var form = pilihDomain.closest('form');
            if (!form) return;
            // Peran dan cabor milik bidang lama tidak berlaku lagi.
            ['saringPeran', 'saringCabor'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) el.value = '';
            });
            form.submit();
        });
    }
})();
</script>

@if ($adaBaris)
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    'use strict';

    var simpul = document.getElementById('modalOrang');
    var isi    = document.getElementById('modalOrangIsi');
    var kaki   = document.getElementById('modalOrangKaki');
    var judul  = document.getElementById('modalOrangJudul');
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
        judul.textContent = nama || 'Detail insan';
        kaki.innerHTML = '';
        isi.innerHTML = '';
        var w = el('div', 'detail-keadaan');
        w.appendChild(el('span', 'detail-pemuat'));
        w.appendChild(el('p', null, 'Memuat detail insan…'));
        isi.appendChild(w);
    }

    function keadaanGagal(id, nama) {
        kaki.innerHTML = '';
        isi.innerHTML =
            '<div class="keadaan keadaan--gagal keadaan--ramping">' +
            '<i class="bi bi-exclamation-triangle keadaan__ikon" aria-hidden="true"></i>' +
            '<div class="keadaan__judul">Detail gagal dimuat</div>' +
            '<p class="keadaan__pesan">Data insan tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.</p>' +
            '<div class="keadaan__aksi"><button type="button" class="tbl tbl--garis tbl--kecil" id="orangCobaLagi">Coba lagi</button></div>' +
            '</div>';
        var ulang = document.getElementById('orangCobaLagi');
        if (ulang) ulang.addEventListener('click', function () { muat(id, nama); });
    }

    // Seluruh teks dari basis data dipasang lewat textContent, bukan dirangkai
    // sebagai string HTML.
    function gambar(d) {
        judul.textContent = d.nama || 'Detail insan';
        isi.innerHTML = '';

        var dl = el('dl', 'detail-daftar');
        [
            baris('ID SPORTIF', d.sportif_id),
            baris('Jenis kelamin', d.gender === 'L' ? 'Laki-laki' : (d.gender === 'P' ? 'Perempuan' : null)),
            baris('Umur', d.umur ? d.umur + ' tahun' : null),
            baris('Domisili', d.domisili),
            baris('Disabilitas', d.disabilitas ? (d.jenis_disabilitas || 'Ya') : null)
        ].forEach(function (b) { if (b) dl.appendChild(b); });

        if (!dl.children.length) {
            dl.appendChild(baris('Informasi', 'Belum tercatat.'));
        }
        isi.appendChild(dl);

        // Peran
        var blokPeran = el('section', 'detail-blok');
        blokPeran.appendChild(el('h3', null, 'Peran terdata'));
        if (d.peran && d.peran.length) {
            var ul = el('ul', 'venue-detail__fasilitas');
            d.peran.forEach(function (p) {
                var li = document.createElement('li');
                var ic = document.createElement('i');
                ic.className = 'bi bi-person-badge';
                ic.setAttribute('aria-hidden', 'true');
                li.appendChild(ic);
                var s = document.createElement('span');
                s.appendChild(el('span', 'venue-detail__fasilitas-nama', p.peran || 'Peran belum dicatat'));
                var rinci = [p.bidang, p.cabor].filter(Boolean).join(' · ');
                if (rinci) s.appendChild(el('span', 'teks-halus', rinci));
                li.appendChild(s);
                ul.appendChild(li);
            });
            blokPeran.appendChild(ul);
        } else {
            blokPeran.appendChild(el('p', 'teks-halus', 'Belum ada peran yang tercatat untuk insan ini.'));
        }
        isi.appendChild(blokPeran);

        // Riwayat kegiatan
        var blokRiwayat = el('section', 'detail-blok');
        blokRiwayat.appendChild(el('h3', null, 'Riwayat kegiatan'));
        if (d.riwayat && d.riwayat.length) {
            var ur = el('ul', 'venue-detail__fasilitas');
            d.riwayat.forEach(function (r) {
                var li = document.createElement('li');
                var ic = document.createElement('i');
                ic.className = 'bi bi-calendar-event';
                ic.setAttribute('aria-hidden', 'true');
                li.appendChild(ic);
                var s = document.createElement('span');
                s.appendChild(el('span', 'venue-detail__fasilitas-nama', r.event || 'Kegiatan belum dicatat'));
                var rinci = [r.tahun, r.cabor, r.kategori].filter(Boolean).join(' · ');
                if (rinci) s.appendChild(el('span', 'teks-halus', rinci));
                var hasil = [r.prestasi, r.medali].filter(Boolean).join(' · ');
                if (hasil) s.appendChild(el('span', 'teks-halus', hasil));
                li.appendChild(s);
                ur.appendChild(li);
            });
            blokRiwayat.appendChild(ur);
        } else {
            blokRiwayat.appendChild(el('p', 'teks-halus', 'Belum ada riwayat kegiatan yang tercatat.'));
        }
        isi.appendChild(blokRiwayat);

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

        fetch('/api/v1/public/orang/' + encodeURIComponent(id), {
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

    Array.prototype.forEach.call(document.querySelectorAll('.pemicu-orang'), function (tombol) {
        tombol.addEventListener('click', function () {
            pemicuTerakhir = tombol;
            modal.show();
            muat(tombol.dataset.orang, tombol.dataset.nama);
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
