@extends('layouts.public')

@section('title', 'Satu Data Kepemudaan dan Keolahragaan Integratif')
@section('description', 'Portal data kepemudaan dan keolahragaan Provinsi Jawa Timur — Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur.')

@php
    $layanan = app(\App\Services\PublicDomainService::class);
    $bulanId = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
@endphp

@section('content')

{{-- ── Hero ────────────────────────────────────────────── --}}
<section class="hero">
    <div class="hero__lapisan" aria-hidden="true">
        <span class="hero__bola hero__bola--kiri"></span>
        <span class="hero__bola hero__bola--kanan"></span>
        <span class="hero__kisi"></span>
        <img src="{{ asset('img/hero-sportif.svg') }}" alt="" class="hero__ilustrasi">
        {{-- Bidang gelap hanya di belakang teks, bukan seluruh hero. --}}
        <span class="hero__scrim"></span>
    </div>

    <div class="wadah hero__isi">
        <div class="deret-logo animasi-masuk">
            <img src="{{ asset('logo/1_gerbang-baru.png') }}" alt="Logo Gerbang Baru Jawa Timur" width="650" height="233">
            <img src="{{ asset('logo/2_jatim.png') }}" alt="Logo Provinsi Jawa Timur" width="2362" height="2362">
            <img src="{{ asset('logo/3_dispora.png') }}" alt="Logo Dinas Kepemudaan dan Olahraga" width="1063" height="1063">
            <img src="{{ asset('logo/4_sportif.png') }}" alt="Logo SPORTIF" width="1738" height="568">
        </div>

        <span class="hero__eyebrow animasi-masuk" style="--jeda: 80ms">
            <i class="bi bi-database-check" aria-hidden="true"></i>
            Dispora Provinsi Jawa Timur
        </span>

        <h1 class="animasi-masuk" style="--jeda: 150ms">Satu Data Kepemudaan dan Keolahragaan Integratif</h1>

        <p class="hero__deskripsi animasi-masuk" style="--jeda: 210ms">
            Portal data kepemudaan dan keolahragaan Provinsi Jawa Timur. Telusuri data insan,
            organisasi, dan prasarana dari satu pintu.
        </p>

        <form action="{{ route('landing') }}" method="GET" class="kotak-cari animasi-masuk" id="formCariBeranda"
              style="--jeda: 270ms"
              role="search" aria-label="Pencarian data">
            <label for="lingkupCari" class="lewati-konten">Lingkup pencarian</label>
            <select id="lingkupCari" name="lingkup">
                <option value="{{ route('orang.public') }}" data-petunjuk="Cari nama atau ID insan olahraga…">Insan Olahraga</option>
                <option value="{{ route('prasarana.public') }}" data-petunjuk="Cari nama prasarana…">Prasarana</option>
                <option value="{{ route('organisasi.public') }}" data-petunjuk="Cari nama organisasi…">Organisasi</option>
            </select>

            <label for="kataKunci" class="lewati-konten">Kata kunci</label>
            <input type="search" id="kataKunci" name="q" placeholder="Cari nama atau ID insan olahraga…" autocomplete="off">

            <button type="submit"><i class="bi bi-search" aria-hidden="true"></i> Cari</button>
        </form>

        <nav class="pintasan animasi-masuk" style="--jeda: 330ms" aria-label="Pintasan data">
            @foreach ($kartuDomain as $kartu)
                @foreach (array_slice($layanan->submenuAktif($kartu['domain']), 0, 2) as $item)
                    <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                @endforeach
            @endforeach
        </nav>
    </div>

    <svg class="hero__gelombang" viewBox="0 0 1440 110" preserveAspectRatio="none" aria-hidden="true" focusable="false">
        <path d="M0 62 C 220 110, 420 6, 720 40 C 1020 74, 1240 22, 1440 58 L1440 110 L0 110 Z" fill="#FFFFFF"/>
    </svg>
</section>

{{-- ── Ringkasan data ──────────────────────────────────── --}}
<section class="seksi--rapat seksi--putih">
    <div class="wadah tumpuk-statistik">
        @if ($ringkasan['ok'])
            <div class="grid grid--4">
                @foreach ($ringkasan['kartu'] as $i => $kartu)
                    <x-public.stat-card
                        :ikon="$kartu['ikon']"
                        :label="$kartu['label']"
                        :nilai="$kartu['nilai']"
                        :jeda="$i * 90" />
                @endforeach
            </div>

            <p class="catatan-lingkup animasi-masuk" style="--jeda: 380ms">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <span>
                    Angka di atas mencakup seluruh bidang. Sebagian besar data yang tercatat saat ini
                    berasal dari bidang Olahraga Prestasi. Kegiatan yang dihitung adalah kegiatan yang
                    sudah disetujui untuk dipublikasikan.
                </span>
            </p>
        @else
            <x-public.empty-state
                varian="gagal"
                judul="Ringkasan data gagal dimuat"
                pesan="Angka ringkasan tidak dapat dihitung saat ini. Silakan muat ulang halaman.">
                <a href="{{ route('landing') }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
            </x-public.empty-state>
        @endif
    </div>
</section>

{{-- ── Jelajahi data berdasarkan bidang ────────────────── --}}
<section class="seksi seksi--putih" id="bidang">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-grid-3x3-gap-fill" aria-hidden="true"></i> Tujuh Bidang</span>
            <h2>Jelajahi Data Berdasarkan Bidang</h2>
            <p>Pilih bidang untuk menemukan data yang Anda butuhkan.</p>
        </div>

        <div class="grid grid--4">
            @foreach ($kartuDomain as $i => $kartu)
                <x-public.domain-card
                    :domain="$kartu['domain']"
                    :status="$kartu['status']"
                    class="animasi-masuk"
                    style="--jeda: {{ $i * 70 }}ms" />
            @endforeach
        </div>
    </div>
</section>

{{-- ── Jumlah orang menurut peran ──────────────────────── --}}
<section class="seksi seksi--tosca">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-people-fill" aria-hidden="true"></i> Insan Terdata</span>
            <h2>Jumlah Orang Menurut Peran</h2>
            <p class="ukur-baca">
                Satu orang dapat memiliki lebih dari satu peran, sehingga angka antar peran
                tidak dapat dijumlahkan dan bukan merupakan persentase komposisi.
            </p>
        </div>

        @if (!$peran['ok'])
            <x-public.empty-state
                varian="gagal"
                judul="Rekap peran gagal dimuat"
                pesan="Data peran tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong." />
        @elseif (count($peran['baris']) === 0)
            <x-public.empty-state
                judul="Data belum tersedia"
                pesan="Belum ada data insan yang tercatat pada sistem." />
        @else
            <div class="grid grid--4">
                @foreach ($peran['baris'] as $i => $baris)
                    <div class="kartu-peran animasi-masuk"
                         style="--aksen-ikon: {{ $baris['warna'] }}; --aksen-latar: {{ $baris['latar'] }}; --jeda: {{ $i * 70 }}ms;">
                        <span class="kartu-peran__ikon"><i class="{{ 'bi ' . $baris['ikon'] }}" aria-hidden="true"></i></span>
                        <div class="kartu-peran__nilai">{{ number_format($baris['jumlah'], 0, ',', '.') }}</div>
                        <div class="kartu-peran__nama">{{ $baris['nama'] }}</div>
                        <div class="kartu-peran__satuan">orang berbeda</div>
                    </div>
                @endforeach
            </div>

            <p class="teks-halus" style="margin-top:18px; text-align:center;">
                Dihitung sebagai jumlah orang berbeda pada setiap peran.
            </p>
        @endif
    </div>
</section>

{{-- ── Agenda kegiatan ─────────────────────────────────── --}}
<section class="seksi seksi--putih" id="agenda">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-calendar3" aria-hidden="true"></i> Jadwal</span>
            <h2>Agenda Kegiatan</h2>
            <p class="ukur-baca">
                Kegiatan yang sudah disetujui untuk dipublikasikan. Pilih tanggal pada kalender
                untuk melihat kegiatan pada tanggal tersebut.
            </p>
        </div>

        @if (!$kalender['ok'])
            <x-public.empty-state
                varian="gagal"
                judul="Agenda gagal dimuat"
                pesan="Data kegiatan tidak dapat dibaca saat ini. Ini bukan berarti belum ada kegiatan." />
        @else
            <div class="agenda" id="agendaWadah" data-event='@json($kalender['event'])'>
                <div class="kalender animasi-masuk" id="kalender">
                    <div class="kalender__kepala">
                        <button type="button" class="kalender__nav" id="kalenderSebelum" aria-label="Bulan sebelumnya">
                            <i class="bi bi-chevron-left" aria-hidden="true"></i>
                        </button>
                        <div class="kalender__judul" id="kalenderJudul" aria-live="polite">
                            {{ $bulanId[(int) now()->format('n')] }} {{ now()->format('Y') }}
                        </div>
                        <button type="button" class="kalender__nav" id="kalenderSesudah" aria-label="Bulan berikutnya">
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div class="kalender__pekan" aria-hidden="true">
                        <span>Min</span><span>Sen</span><span>Sel</span><span>Rab</span>
                        <span>Kam</span><span>Jum</span><span>Sab</span>
                    </div>

                    <div class="kalender__grid" id="kalenderGrid" role="grid" aria-label="Kalender kegiatan"></div>

                    <div class="kalender__kaki">
                        <span><i class="bi bi-circle-fill" aria-hidden="true"></i> Tanggal beragenda</span>
                        <button type="button" class="tbl tbl--garis tbl--kecil" id="kalenderReset">
                            Agenda mendatang
                        </button>
                    </div>
                </div>

                <div class="agenda__panel animasi-masuk" id="agendaPanel" style="--jeda: 90ms" aria-live="polite">
                    <div class="agenda__panel-judul" id="agendaPanelJudul">Agenda mendatang</div>
                    <div class="agenda__panel-sub" id="agendaPanelSub">
                        Kegiatan yang sudah disetujui dan belum berlangsung.
                    </div>

                    <div class="agenda__daftar" id="agendaDaftar">
                        @forelse (array_slice($kalender['mendatang'], 0, 4) as $item)
                            @php $tgl = \Illuminate\Support\Carbon::parse($item['mulai']); @endphp
                            <div class="agenda__item">
                                <div class="agenda__tanggal">
                                    <b>{{ $tgl->format('d') }}</b>
                                    <span>{{ mb_substr($bulanId[(int) $tgl->format('n')], 0, 3) }}</span>
                                </div>
                                <div>
                                    <div class="agenda__judul">{{ $item['nama'] }}</div>
                                    <div class="agenda__meta">
                                        @if ($item['lokasi'])
                                            <span><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ $item['lokasi'] }}</span>
                                        @endif
                                        @if ($item['skala'])
                                            <span><i class="bi bi-diagram-3" aria-hidden="true"></i> {{ $item['skala'] }}</span>
                                        @endif
                                        @if ($item['bidang'])
                                            <span><i class="bi bi-tag" aria-hidden="true"></i> {{ $item['bidang'] }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <x-public.empty-state
                                class="keadaan--ramping"
                                judul="Belum ada agenda mendatang"
                                pesan="Belum ada kegiatan mendatang yang dipublikasikan. Pilih tanggal pada kalender untuk melihat kegiatan yang sudah berlangsung." />
                        @endforelse
                    </div>
                </div>
            </div>
        @endif
    </div>
</section>

{{-- ── Informasi terbaru ───────────────────────────────── --}}
<section class="seksi seksi--tosca" id="informasi">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-newspaper" aria-hidden="true"></i> Publikasi</span>
            <h2>Informasi Terbaru</h2>
            <p class="ukur-baca">Publikasi resmi Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur.</p>
        </div>

        @if (!$informasi['ok'])
            <x-public.empty-state
                varian="gagal"
                judul="Informasi gagal dimuat"
                pesan="Daftar publikasi tidak dapat dibaca saat ini. Ini bukan berarti belum ada publikasi." />
        @elseif ($informasi['item']->isEmpty())
            <x-public.empty-state
                judul="Data belum tersedia"
                pesan="Belum ada informasi yang dipublikasikan." />
        @else
            <div class="grid animasi-runtun {{ $informasi['item']->count() === 1 ? 'artikel--tunggal' : 'grid--3' }}">
                @foreach ($informasi['item'] as $item)
                    <a href="{{ route('informasi.show', $item->slug) }}" class="kartu-artikel animasi-masuk">
                        <div class="kartu-artikel__gambar">
                            @if ($item->gambar)
                                <img src="{{ asset('storage/' . $item->gambar) }}" alt="" loading="lazy">
                            @else
                                <i class="bi bi-newspaper" aria-hidden="true"></i>
                            @endif
                        </div>
                        <div class="kartu-artikel__isi">
                            <span class="kartu-artikel__tanggal">
                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                {{ $item->created_at?->format('d') }}
                                {{ $item->created_at ? $bulanId[(int) $item->created_at->format('n')] : '' }}
                                {{ $item->created_at?->format('Y') }}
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

            <div class="animasi-masuk" style="text-align:center; margin-top:28px; --jeda: 220ms;">
                <a href="{{ route('informasi.index') }}" class="tbl tbl--garis">Lihat semua informasi</a>
            </div>
        @endif
    </div>
</section>

{{-- ── Tentang ─────────────────────────────────────────── --}}
<section class="seksi seksi--putih" id="tentang">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-info-circle-fill" aria-hidden="true"></i> Tentang</span>
            <h2>Tentang SPORTIF</h2>
            <p class="ukur-baca">
                SPORTIF adalah sistem informasi pengelolaan data kepemudaan dan keolahragaan
                Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur. Portal ini menyajikan data
                yang sudah terverifikasi kepada publik, apa adanya.
            </p>
        </div>

        <div class="grid grid--3 animasi-runtun">
            <div class="kartu-peran animasi-masuk" style="--aksen-ikon: #087F73; --aksen-latar: #EAF5F2;">
                <span class="kartu-peran__ikon"><i class="bi bi-database-fill" aria-hidden="true"></i></span>
                <h3>Satu pintu data</h3>
                <p class="teks-lembut" style="margin-top:8px;">
                    Data insan, organisasi, prasarana, dan kegiatan dikelola dalam satu sistem
                    dan disajikan kepada publik dari satu portal.
                </p>
            </div>
            <div class="kartu-peran animasi-masuk" style="--aksen-ikon: #2F4A9B; --aksen-latar: #E7EAF9;">
                <span class="kartu-peran__ikon"><i class="bi bi-shield-check" aria-hidden="true"></i></span>
                <h3>Data yang dijaga</h3>
                <p class="teks-lembut" style="margin-top:8px;">
                    Identitas pribadi tidak ditampilkan utuh kepada publik. Nomor induk kependudukan
                    disamarkan, dan data kontak tidak disajikan.
                </p>
            </div>
            <div class="kartu-peran animasi-masuk" style="--aksen-ikon: #8A5300; --aksen-latar: #FDF0DC;">
                <span class="kartu-peran__ikon"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
                <h3>Berkembang bertahap</h3>
                <p class="teks-lembut" style="margin-top:8px;">
                    Bidang yang belum memiliki data ditandai secara terbuka, dan akan menampilkan
                    data begitu tersedia.
                </p>
            </div>
        </div>
    </div>
</section>

@endsection

@push('scripts')
<script>
(function () {
    'use strict';

    // ── Pencarian hero ───────────────────────────────────────
    var form    = document.getElementById('formCariBeranda');
    var lingkup = document.getElementById('lingkupCari');
    var kunci   = document.getElementById('kataKunci');

    if (form && lingkup && kunci) {
        lingkup.addEventListener('change', function () {
            var opsi = lingkup.options[lingkup.selectedIndex];
            kunci.placeholder = opsi.getAttribute('data-petunjuk') || '';
        });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var tujuan = lingkup.value;
            var q = kunci.value.trim();
            window.location.href = q ? tujuan + '?q=' + encodeURIComponent(q) : tujuan;
        });
    }

    // ── Kalender agenda ──────────────────────────────────────
    var wadah = document.getElementById('agendaWadah');
    if (!wadah) return;

    var BULAN = ['Januari','Februari','Maret','April','Mei','Juni',
                 'Juli','Agustus','September','Oktober','November','Desember'];

    var daftarEvent = [];
    try {
        daftarEvent = JSON.parse(wadah.dataset.event) || [];
    } catch (e) {
        daftarEvent = [];
    }

    var grid       = document.getElementById('kalenderGrid');
    var judul      = document.getElementById('kalenderJudul');
    var panelJudul = document.getElementById('agendaPanelJudul');
    var panelSub   = document.getElementById('agendaPanelSub');
    var panelIsi   = document.getElementById('agendaDaftar');
    var bawaanIsi  = panelIsi ? panelIsi.innerHTML : '';

    if (!grid) return;

    // Peta tanggal (YYYY-MM-DD) → daftar event pada tanggal tersebut.
    var petaTanggal = {};
    daftarEvent.forEach(function (ev) {
        if (!ev.mulai) return;
        var mulai = new Date(ev.mulai + 'T00:00:00');
        var akhir = new Date((ev.selesai || ev.mulai) + 'T00:00:00');
        if (isNaN(mulai) || isNaN(akhir)) return;

        for (var d = new Date(mulai); d <= akhir; d.setDate(d.getDate() + 1)) {
            var kunciTgl = kunciTanggal(d);
            (petaTanggal[kunciTgl] = petaTanggal[kunciTgl] || []).push(ev);
        }
    });

    function kunciTanggal(d) {
        var b = String(d.getMonth() + 1).padStart(2, '0');
        var t = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + b + '-' + t;
    }

    function lolos(teks) {
        return String(teks == null ? '' : teks)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    var hariIni = new Date();
    var kunciHariIni = kunciTanggal(hariIni);
    var tampil = new Date(hariIni.getFullYear(), hariIni.getMonth(), 1);
    var terpilih = null;

    function gambar() {
        judul.textContent = BULAN[tampil.getMonth()] + ' ' + tampil.getFullYear();
        grid.innerHTML = '';

        var awal = new Date(tampil.getFullYear(), tampil.getMonth(), 1);
        var jumlahHari = new Date(tampil.getFullYear(), tampil.getMonth() + 1, 0).getDate();

        for (var i = 0; i < awal.getDay(); i++) {
            var kosong = document.createElement('span');
            kosong.className = 'kalender__sel kalender__sel--kosong';
            kosong.setAttribute('aria-hidden', 'true');
            grid.appendChild(kosong);
        }

        for (var tgl = 1; tgl <= jumlahHari; tgl++) {
            var tanggal = new Date(tampil.getFullYear(), tampil.getMonth(), tgl);
            var kunciTgl = kunciTanggal(tanggal);
            var ada = !!petaTanggal[kunciTgl];

            var sel = document.createElement(ada ? 'button' : 'span');
            sel.className = 'kalender__sel' + (ada ? ' kalender__sel--ada' : '');
            sel.textContent = tgl;

            if (kunciTgl === kunciHariIni) sel.classList.add('kalender__sel--hari-ini');
            if (kunciTgl === terpilih) sel.classList.add('kalender__sel--pilih');

            if (ada) {
                sel.type = 'button';
                sel.dataset.tanggal = kunciTgl;
                sel.setAttribute('aria-label',
                    tgl + ' ' + BULAN[tampil.getMonth()] + ' ' + tampil.getFullYear() +
                    ', ' + petaTanggal[kunciTgl].length + ' kegiatan');
                sel.addEventListener('click', function () {
                    terpilih = this.dataset.tanggal;
                    gambar();
                    tampilkanTanggal(terpilih);
                });
            }

            grid.appendChild(sel);
        }
    }

    function tampilkanTanggal(kunciTgl) {
        var isi = petaTanggal[kunciTgl] || [];
        var bagian = kunciTgl.split('-');
        var teksTanggal = parseInt(bagian[2], 10) + ' ' + BULAN[parseInt(bagian[1], 10) - 1] + ' ' + bagian[0];

        panelJudul.textContent = 'Kegiatan pada ' + teksTanggal;
        panelSub.textContent = isi.length + ' kegiatan tercatat pada tanggal ini.';

        if (!isi.length) {
            panelIsi.innerHTML =
                '<div class="keadaan keadaan--ramping">' +
                '<div class="keadaan__judul">Tidak ada kegiatan</div>' +
                '<p class="keadaan__pesan">Tidak ada kegiatan yang dipublikasikan pada tanggal ini.</p>' +
                '</div>';
            return;
        }

        panelIsi.innerHTML = isi.map(function (ev) {
            var mulai = new Date(ev.mulai + 'T00:00:00');
            var meta = [];
            if (ev.lokasi) meta.push('<span><i class="bi bi-geo-alt"></i> ' + lolos(ev.lokasi) + '</span>');
            if (ev.skala)  meta.push('<span><i class="bi bi-diagram-3"></i> ' + lolos(ev.skala) + '</span>');
            if (ev.bidang) meta.push('<span><i class="bi bi-tag"></i> ' + lolos(ev.bidang) + '</span>');

            return '<div class="agenda__item">' +
                   '<div class="agenda__tanggal"><b>' + String(mulai.getDate()).padStart(2, '0') + '</b>' +
                   '<span>' + BULAN[mulai.getMonth()].substring(0, 3) + '</span></div>' +
                   '<div><div class="agenda__judul">' + lolos(ev.nama) + '</div>' +
                   (ev.dibatalkan ? '<span class="chip chip-batal" style="margin-top:8px;">Dibatalkan</span>' : '') +
                   '<div class="agenda__meta">' + meta.join('') + '</div></div></div>';
        }).join('');
    }

    function kembaliKeMendatang() {
        terpilih = null;
        gambar();
        panelJudul.textContent = 'Agenda mendatang';
        panelSub.textContent = 'Kegiatan yang sudah disetujui dan belum berlangsung.';
        panelIsi.innerHTML = bawaanIsi;
    }

    document.getElementById('kalenderSebelum').addEventListener('click', function () {
        tampil = new Date(tampil.getFullYear(), tampil.getMonth() - 1, 1);
        gambar();
    });

    document.getElementById('kalenderSesudah').addEventListener('click', function () {
        tampil = new Date(tampil.getFullYear(), tampil.getMonth() + 1, 1);
        gambar();
    });

    document.getElementById('kalenderReset').addEventListener('click', kembaliKeMendatang);

    gambar();
})();
</script>
@endpush
