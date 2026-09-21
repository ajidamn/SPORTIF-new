@extends('layouts.public')

@section('title', 'Agenda Kegiatan')
@section('description', 'Kegiatan kepemudaan dan keolahragaan Provinsi Jawa Timur yang sudah disetujui untuk dipublikasikan.')

@php
    $layanan  = app(\App\Services\PublicDomainService::class);
    $daftar   = $hasil['data'];
    $adaBaris = $hasil['ok'] && $daftar && $daftar->total() > 0;
    $bulanId  = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    $parameter = array_filter(request()->only(['q', 'domain', 'tahun', 'cabor']), fn ($v) => $v !== null && $v !== '');

    $chip = [];
    if ($filter['q'])          $chip[] = ['kunci' => 'q',      'label' => 'Kata kunci', 'nilai' => $filter['q']];
    if ($filter['domain'])     $chip[] = ['kunci' => 'domain', 'label' => 'Bidang',     'nilai' => $filter['domain']['nama']];
    if ($filter['cabor_nama']) $chip[] = ['kunci' => 'cabor',  'label' => 'Cabor',      'nilai' => $filter['cabor_nama']];
    if ($tahun)                $chip[] = ['kunci' => 'tahun',  'label' => 'Tahun',      'nilai' => $tahun];
@endphp

@section('content')

<x-public.kepala-halaman
    judul="Agenda Kegiatan"
    remah="Agenda"
    pengantar="Kegiatan yang sudah disetujui untuk dipublikasikan. Kegiatan yang telanjur dipublikasikan lalu dibatalkan tetap terdaftar dengan label Dibatalkan, tetapi tidak muncul pada agenda mendatang.">
    @if ($adaBaris)
        <div class="kepala-halaman__angka">
            <div>
                <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b>
                <span>kegiatan terpublikasi</span>
            </div>
        </div>
    @endif
</x-public.kepala-halaman>

<section class="seksi seksi--putih">
    <div class="wadah">

        <form action="{{ route('agenda.public') }}" method="GET" class="panel-saring animasi-masuk"
              role="search" aria-label="Penyaring agenda">
            <div class="panel-saring__judul">
                <i class="bi bi-funnel-fill" aria-hidden="true"></i> Cari dan saring
            </div>

            <div class="panel-saring__grid panel-saring__grid--lebar">
                <div class="medan medan--cari">
                    <label for="saringQ">Kata kunci</label>
                    <input type="search" id="saringQ" name="q" class="kendali"
                           value="{{ $filter['q'] }}" placeholder="Nama kegiatan atau lokasi…" autocomplete="off">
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
                    <label for="saringTahun">Tahun</label>
                    <select id="saringTahun" name="tahun" class="kendali" @disabled($daftarTahun->isEmpty())>
                        <option value="">Semua tahun</option>
                        @foreach ($daftarTahun as $th)
                            <option value="{{ $th }}" @selected($tahun === (int) $th)>{{ $th }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="medan" style="justify-content:flex-end;">
                    <button type="submit" class="tbl tbl--utama tbl--kecil" style="width:100%;">
                        <i class="bi bi-search" aria-hidden="true"></i> Terapkan
                    </button>
                </div>
            </div>

            <div class="panel-saring__aksi">
                <span class="teks-halus">Penyaring tercermin pada alamat halaman, sehingga dapat dibagikan.</span>
                @if ($parameter)
                    <a href="{{ route('agenda.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang</a>
                @endif
            </div>

            @if ($chip)
                <div class="saring-aktif">
                    <span class="saring-aktif__label">Penyaring aktif:</span>
                    @foreach ($chip as $c)
                        <a class="chip-saring"
                           href="{{ route('agenda.public', collect($parameter)->except($c['kunci'])->all()) }}"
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
                    pesan="Penyaring yang diminta tidak dikenali, sehingga daftar tidak dapat disaring. Daftar sengaja tidak ditampilkan agar tidak terbaca sebagai seluruh data.">
                    <a href="{{ route('agenda.public') }}" class="tbl tbl--garis tbl--kecil">Lihat tanpa penyaring</a>
                </x-public.empty-state>
            </div>
        @endif
    </div>
</section>

{{-- ── Agenda mendatang ───────────────────────────────────── --}}
@if (!$filter['tahan'])
<section class="seksi seksi--tosca">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-calendar-check" aria-hidden="true"></i> Mendatang</span>
            <h2>Agenda Mendatang</h2>
            <p class="ukur-baca">
                Kegiatan yang sudah disetujui dan belum berlangsung. Kegiatan yang dibatalkan
                tidak ditampilkan di sini.
            </p>
        </div>

        @if (!$mendatang['ok'])
            <x-public.empty-state
                varian="gagal"
                judul="Agenda gagal dimuat"
                pesan="Data kegiatan tidak dapat dibaca saat ini. Ini bukan berarti belum ada kegiatan." />
        @elseif ($mendatang['item']->isEmpty())
            <x-public.empty-state
                judul="Data belum tersedia"
                pesan="Belum ada kegiatan mendatang yang dipublikasikan pada penyaring ini." />
        @else
            <div class="agenda__daftar animasi-masuk" style="margin-top:0;">
                @foreach ($mendatang['item'] as $event)
                    <div class="agenda__item">
                        <div class="agenda__tanggal">
                            @if ($event->tanggal_mulai)
                                <b>{{ $event->tanggal_mulai->format('d') }}</b>
                                <span>{{ $bulanId[(int) $event->tanggal_mulai->format('n')] }}</span>
                            @else
                                <b>—</b><span>TBA</span>
                            @endif
                        </div>
                        <div>
                            <div class="agenda__judul">
                                <a href="{{ route('agenda.show', $event->id) }}" class="tautan-pemicu">{{ $event->nama }}</a>
                            </div>
                            <div class="agenda__meta">
                                @if ($event->lokasi_kegiatan)
                                    <span><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ $event->lokasi_kegiatan }}</span>
                                @endif
                                @if ($event->skala)
                                    <span><i class="bi bi-diagram-3" aria-hidden="true"></i> {{ $event->skala->nama }}</span>
                                @endif
                                @if ($event->jenis)
                                    <span><i class="bi bi-tag" aria-hidden="true"></i> {{ $event->jenis->nama }}</span>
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

{{-- ── Seluruh kegiatan ───────────────────────────────────── --}}
@if (!$filter['tahan'])
<section class="seksi seksi--putih">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-calendar3" aria-hidden="true"></i> Seluruh kegiatan</span>
            <h2>Kegiatan Terpublikasi</h2>
        </div>

        @if (!$hasil['ok'])
            <x-public.empty-state
                varian="gagal"
                judul="Daftar gagal dimuat"
                pesan="Data kegiatan tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.">
                <a href="{{ url()->full() }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
            </x-public.empty-state>

        @elseif (!$adaBaris)
            <x-public.empty-state
                judul="Data belum tersedia"
                pesan="Tidak ada kegiatan terpublikasi yang cocok dengan penyaring ini.">
                @if ($parameter)
                    <a href="{{ route('agenda.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang penyaring</a>
                @endif
            </x-public.empty-state>

        @else
            <div class="bar-hasil">
                <span class="bar-hasil__jumlah">
                    Menampilkan <b class="angka">{{ number_format($daftar->firstItem(), 0, ',', '.') }}–{{ number_format($daftar->lastItem(), 0, ',', '.') }}</b>
                    dari <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b> kegiatan
                </span>
                <span class="teks-halus">Terbaru lebih dulu</span>
            </div>

            <div class="agenda__daftar animasi-runtun" style="margin-top:0;">
                @foreach ($daftar as $i => $event)
                    <div class="agenda__item animasi-masuk" style="--jeda: {{ min($i, 5) * 60 }}ms">
                        <div class="agenda__tanggal">
                            @if ($event->tanggal_mulai)
                                <b>{{ $event->tanggal_mulai->format('d') }}</b>
                                <span>{{ $bulanId[(int) $event->tanggal_mulai->format('n')] }}</span>
                            @else
                                <b>—</b><span>TBA</span>
                            @endif
                        </div>
                        <div>
                            {{-- Nama kegiatan membuka halaman detail publik. --}}
                            <div class="agenda__judul">
                                <a href="{{ route('agenda.show', $event->id) }}" class="tautan-pemicu">{{ $event->nama }}</a>
                            </div>

                            {{-- Kegiatan yang sudah dipublikasikan lalu dibatalkan tetap
                                 terdaftar, dan pembatalannya dinyatakan terbuka. --}}
                            @if ($event->status === 'dibatalkan')
                                <span class="chip chip-batal" style="margin-top:8px;">Dibatalkan</span>
                            @endif

                            <div class="agenda__meta">
                                @if ($event->tahun)
                                    <span><i class="bi bi-calendar3" aria-hidden="true"></i> {{ $event->tahun }}</span>
                                @endif
                                @if ($event->lokasi_kegiatan)
                                    <span><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ $event->lokasi_kegiatan }}</span>
                                @endif
                                @if ($event->skala)
                                    <span><i class="bi bi-diagram-3" aria-hidden="true"></i> {{ $event->skala->nama }}</span>
                                @endif
                                @if ($event->jenis)
                                    <span><i class="bi bi-tag" aria-hidden="true"></i> {{ $event->jenis->nama }}</span>
                                @endif
                                @if ($event->penyelenggara)
                                    <span><i class="bi bi-building" aria-hidden="true"></i> {{ $event->penyelenggara }}</span>
                                @endif
                            </div>

                            @if ($event->cabors->isNotEmpty())
                                <div class="kartu-venue__chip" style="margin-top:9px;">
                                    @foreach ($event->cabors->take(4) as $c)
                                        <span class="chip chip-netral">{{ $c->nama }}</span>
                                    @endforeach
                                    @if ($event->cabors->count() > 4)
                                        <span class="chip chip-kosong">+{{ $event->cabors->count() - 4 }} lainnya</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            {{ $daftar->links('public.paginasi') }}
        @endif
    </div>
</section>
@endif

@endsection
