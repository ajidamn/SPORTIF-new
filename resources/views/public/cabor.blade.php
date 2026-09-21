@extends('layouts.public')

@section('title', 'Cabang Olahraga')
@section('description', 'Daftar cabang olahraga yang tercatat pada SPORTIF Provinsi Jawa Timur.')

@php
    $layanan  = app(\App\Services\PublicDomainService::class);
    $daftar   = $hasil['data'];
    $adaBaris = $hasil['ok'] && $daftar && $daftar->total() > 0;

    $parameter = array_filter(request()->only(['q', 'domain']), fn ($v) => $v !== null && $v !== '');

    $chip = [];
    if ($filter['q'])      $chip[] = ['kunci' => 'q',      'label' => 'Kata kunci', 'nilai' => $filter['q']];
    if ($filter['domain']) $chip[] = ['kunci' => 'domain', 'label' => 'Bidang',     'nilai' => $filter['domain']['nama']];

    // Hanya bidang yang benar-benar punya pemetaan tipe cabor yang ditawarkan;
    // bidang lain akan menahan hasil, bukan menampilkan seluruh cabor.
    $bidangCabor = collect($layanan->daftar())->filter(fn ($d) => !empty($d['cabor_tipe']));
@endphp

@section('content')

<x-public.kepala-halaman
    judul="Cabang Olahraga"
    remah="Cabang Olahraga"
    pengantar="Cabang olahraga yang tercatat pada SPORTIF beserta jumlah insan dan prasarana yang terkait dengannya.">
    @if ($adaBaris)
        <div class="kepala-halaman__angka">
            <div>
                <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b>
                <span>cabang olahraga{{ $filter['domain'] ? ' pada bidang ini' : '' }}</span>
            </div>
        </div>
    @endif
</x-public.kepala-halaman>

<section class="seksi seksi--putih">
    <div class="wadah">

        <form action="{{ route('cabor.public') }}" method="GET" class="panel-saring animasi-masuk"
              role="search" aria-label="Penyaring cabang olahraga">
            <div class="panel-saring__judul">
                <i class="bi bi-funnel-fill" aria-hidden="true"></i> Cari dan saring
            </div>

            <div class="panel-saring__grid">
                <div class="medan medan--cari" style="grid-column: span 2;">
                    <label for="saringQ">Kata kunci</label>
                    <input type="search" id="saringQ" name="q" class="kendali"
                           value="{{ $filter['q'] }}" placeholder="Nama cabang olahraga…" autocomplete="off">
                    <i class="bi bi-search" aria-hidden="true"></i>
                </div>

                <div class="medan">
                    <label for="saringDomain">Bidang</label>
                    <select id="saringDomain" name="domain" class="kendali">
                        <option value="">Semua bidang</option>
                        @foreach ($bidangCabor as $d)
                            <option value="{{ $d['slug'] }}"
                                @selected(($filter['domain']['slug'] ?? null) === $d['slug'])>{{ $d['nama'] }}</option>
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
                <span class="teks-halus">Daftar mengikuti bidang yang dipilih.</span>
                @if ($parameter)
                    <a href="{{ route('cabor.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang</a>
                @endif
            </div>

            @if ($chip)
                <div class="saring-aktif">
                    <span class="saring-aktif__label">Penyaring aktif:</span>
                    @foreach ($chip as $c)
                        <a class="chip-saring"
                           href="{{ route('cabor.public', collect($parameter)->except($c['kunci'])->all()) }}"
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
                    pesan="Bidang yang diminta tidak dikenali, sehingga daftar tidak dapat disaring. Daftar sengaja tidak ditampilkan agar tidak terbaca sebagai seluruh data.">
                    <a href="{{ route('cabor.public') }}" class="tbl tbl--garis tbl--kecil">Lihat tanpa penyaring</a>
                </x-public.empty-state>
            </div>

        @elseif ($hasil['tanpaTipe'])
            <div style="margin-top:28px;">
                <x-public.empty-state
                    judul="Data belum tersedia"
                    pesan="Bidang ini belum memiliki pemetaan cabang olahraga pada sistem, sehingga daftarnya belum dapat ditampilkan.">
                    <a href="{{ route('cabor.public') }}" class="tbl tbl--garis tbl--kecil">Lihat seluruh cabang olahraga</a>
                </x-public.empty-state>
            </div>

        @elseif (!$hasil['ok'])
            <div style="margin-top:28px;">
                <x-public.empty-state
                    varian="gagal"
                    judul="Daftar gagal dimuat"
                    pesan="Data cabang olahraga tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.">
                    <a href="{{ url()->full() }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
                </x-public.empty-state>
            </div>

        @elseif (!$adaBaris)
            <div style="margin-top:28px;">
                <x-public.empty-state
                    judul="Data belum tersedia"
                    pesan="Tidak ada cabang olahraga yang cocok dengan penyaring ini.">
                    @if ($parameter)
                        <a href="{{ route('cabor.public') }}" class="tbl tbl--garis tbl--kecil">Atur ulang penyaring</a>
                    @endif
                </x-public.empty-state>
            </div>

        @else
            <div class="bar-hasil">
                <span class="bar-hasil__jumlah">
                    Menampilkan <b class="angka">{{ number_format($daftar->firstItem(), 0, ',', '.') }}–{{ number_format($daftar->lastItem(), 0, ',', '.') }}</b>
                    dari <b class="angka">{{ number_format($daftar->total(), 0, ',', '.') }}</b> cabang olahraga
                </span>
                <span class="teks-halus">Urut menurut nama</span>
            </div>

            <div class="grid grid--3 animasi-runtun">
                @foreach ($daftar as $i => $cabor)
                    <div class="kartu-cabor animasi-masuk" style="--jeda: {{ ($i % 3) * 70 }}ms">
                        {{-- Logo dipakai bila kolomnya terisi. Bila gagal dimuat, onerror
                             menampilkan ikon cabor yang sama dengan keadaan kosong. --}}
                        <span class="area-logo" data-logo>
                            @if ($cabor->logo)
                                <img src="{{ asset('storage/' . $cabor->logo) }}"
                                     alt="Logo {{ $cabor->nama }}" loading="lazy" decoding="async">
                                <i class="bi bi-trophy-fill" aria-hidden="true" hidden></i>
                            @else
                                <i class="bi bi-trophy-fill" aria-hidden="true"></i>
                            @endif
                        </span>
                        <span>
                            <span class="kartu-cabor__nama">{{ $cabor->nama }}</span>
                            <span class="kartu-cabor__meta">
                                @if ($cabor->nama_pengprov)
                                    {{ $cabor->nama_pengprov }} ·
                                @endif
                                {{ number_format($cabor->jumlah_insan, 0, ',', '.') }} insan ·
                                {{ number_format($cabor->jumlah_prasarana, 0, ',', '.') }} prasarana
                            </span>
                        </span>
                    </div>
                @endforeach
            </div>

            <p class="catatan-lingkup" style="margin-top:24px;">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <span>
                    Angka insan dihitung dari status keolahragaan yang masih aktif, dan angka prasarana
                    dari prasarana yang dikaitkan dengan cabang olahraga tersebut. Cabang olahraga tanpa
                    kaitan data akan menunjukkan angka nol, bukan disembunyikan.
                </span>
            </p>

            {{ $daftar->links('public.paginasi') }}
        @endif
    </div>
</section>

@endsection
