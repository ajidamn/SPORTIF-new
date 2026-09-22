@extends('layouts.public')

@section('title', $event->nama)
@section('description', 'Detail kegiatan ' . $event->nama . ' pada portal data SPORTIF Provinsi Jawa Timur.')

@php
    $labelNomor = match ($bentuk) {
        'kompetisi' => 'Nomor pertandingan',
        'pelatihan' => 'Kelas / materi',
        default     => 'Nomor / kategori',
    };
    $labelHasil = $bentuk === 'pelatihan' ? 'Hasil' : 'Hasil / medali';

    $bulanId = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    $tanggal = function ($t) use ($bulanId) {
        return $t ? $t->format('d') . ' ' . $bulanId[(int) $t->format('n')] . ' ' . $t->format('Y') : null;
    };

    $rentang = $tanggal($event->tanggal_mulai);
    if ($event->tanggal_selesai && $event->tanggal_mulai
        && !$event->tanggal_selesai->isSameDay($event->tanggal_mulai)) {
        $rentang .= ' – ' . $tanggal($event->tanggal_selesai);
    }

    $peserta   = $hasil['data'];
    $adaBaris  = $hasil['ok'] && $peserta && $peserta->total() > 0;
    $adaMedali = array_sum($rekapMedali) > 0;

    // Judul dan kolom mengikuti penanda jenis_event yang tersimpan.
    $judulBagian = match ($bentuk) {
        'kompetisi' => 'Peserta dan Perolehan Medali',
        'pelatihan' => 'Peserta Pelatihan',
        default     => 'Peserta dan Hasil Kegiatan',
    };
@endphp

@section('content')

<section class="kepala-halaman">
    <div class="kepala-halaman__lapisan" aria-hidden="true">
        <span class="hero__bola hero__bola--kanan"></span>
        <span class="hero__kisi"></span>
    </div>

    <div class="wadah">
        <nav class="remah" aria-label="Remah roti">
            <a href="{{ route('landing') }}">Beranda</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('agenda.public') }}">Agenda</a>
            <span aria-hidden="true">/</span>
            <span>{{ \Illuminate\Support\Str::limit($event->nama, 44) }}</span>
        </nav>

        <h1>{{ $event->nama }}</h1>

        <div class="kepala-domain__chip" style="margin-top:16px;">
            {{-- Kegiatan yang sudah dipublikasikan lalu dibatalkan tetap terbuka,
                 dan pembatalannya dinyatakan terbuka di sini. --}}
            @if ($event->status === 'dibatalkan')
                <span class="chip chip-batal">Dibatalkan</span>
            @elseif ($event->status === 'selesai')
                <span class="chip chip-netral">Selesai</span>
            @else
                <span class="chip chip-tersedia">Berlangsung / terjadwal</span>
            @endif

            @if ($event->jenis)
                <span class="chip chip-netral">{{ $event->jenis->nama }}</span>
            @endif
            @if ($event->skala)
                <span class="chip chip-netral">Skala {{ $event->skala->nama }}</span>
            @endif
            @if ($event->disabilitas)
                <span class="chip chip-netral">Olahraga disabilitas</span>
            @endif
        </div>
    </div>
</section>

{{-- ── Informasi kegiatan ─────────────────────────────────── --}}
<section class="seksi seksi--putih">
    <div class="wadah">
        <div class="seksi__kepala animasi-masuk">
            <h2>Informasi Kegiatan</h2>
        </div>

        <dl class="detail-daftar detail-daftar--dua animasi-masuk">
            @php
                $info = [
                    'Tanggal'       => $rentang,
                    'Tahun'         => $event->tahun,
                    'Lokasi'        => $event->lokasi_kegiatan,
                    'Kabupaten/kota' => $wilayah,
                    'Bidang'        => $event->jenis->nama ?? null,
                    'Skala'         => $event->skala->nama ?? null,
                    'Penyelenggara' => $event->penyelenggara,
                    'Bentuk kegiatan' => $event->jenis_event,
                    'Kapasitas peserta' => $event->kapasitas_peserta
                        ? number_format($event->kapasitas_peserta, 0, ',', '.') . ' orang' : null,
                ];
            @endphp

            @foreach ($info as $label => $nilai)
                @if ($nilai)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>{{ $nilai }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>

        @if ($event->cabors->isNotEmpty())
            <section class="detail-blok animasi-masuk">
                <h3>Cabang olahraga pada kegiatan ini</h3>
                <div class="venue-detail__cabor">
                    @foreach ($event->cabors as $c)
                        <span class="chip chip-netral">{{ $c->nama }}</span>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Tabel events tidak menyimpan kolom deskripsi maupun gambar kegiatan,
             jadi keduanya tidak ditampilkan di sini. Menambahkannya akan menuntut
             perubahan skema, yang berada di luar lingkup pekerjaan ini. --}}
    </div>
</section>

{{-- ── Peserta dan hasil ──────────────────────────────────── --}}
<section class="seksi seksi--tosca" id="peserta">
    <div class="wadah">
        <div class="seksi__kepala seksi__kepala--tengah animasi-masuk">
            <span class="seksi__label"><i class="bi bi-people-fill" aria-hidden="true"></i> Peserta</span>
            <h2>{{ $judulBagian }}</h2>
            <p class="ukur-baca">
                @if ($bentuk === 'netral')
                    Kolom di bawah mengikuti data yang benar-benar tercatat pada kegiatan ini.
                    Penanda jenis kegiatan pada sistem ("{{ $event->jenis_event }}") hanya menyatakan
                    struktur cabang olahraga, bukan perlombaan atau pelatihan, sehingga bentuk
                    penyajiannya dibiarkan netral.
                @elseif ($bentuk === 'pelatihan')
                    Peserta yang tercatat mengikuti pelatihan ini, beserta hasil yang memang dicatat.
                @else
                    Peserta yang tercatat pada kegiatan ini beserta perolehan medali dan hasilnya.
                @endif
            </p>
        </div>

        @if ($adaMedali)
            <div class="ringkas-medali animasi-masuk">
                @foreach (['emas' => 'Emas', 'perak' => 'Perak', 'perunggu' => 'Perunggu'] as $kunci => $label)
                    <div class="ringkas-medali__butir">
                        <span class="medali medali--{{ $kunci }}">{{ $label }}</span>
                        <b class="angka">{{ number_format($rekapMedali[$kunci], 0, ',', '.') }}</b>
                    </div>
                @endforeach
            </div>
        @endif

        @if (!$hasil['ok'])
            <x-public.empty-state
                varian="gagal"
                judul="Daftar peserta gagal dimuat"
                pesan="Data peserta tidak dapat dibaca saat ini. Ini bukan berarti datanya kosong.">
                <a href="{{ url()->full() }}" class="tbl tbl--garis tbl--kecil">Coba lagi</a>
            </x-public.empty-state>

        @elseif (!$adaBaris && $kataKunci === '')
            <x-public.empty-state
                judul="Data belum tersedia"
                pesan="Belum ada peserta atau hasil yang tercatat untuk kegiatan ini. Kosongnya daftar ini tidak berarti kegiatan tidak berlangsung." />

        @else
            <form action="{{ route('agenda.show', $event->id) }}" method="GET" class="panel-saring animasi-masuk"
                  role="search" aria-label="Pencarian peserta" style="margin-top:0;">
                <div class="panel-saring__grid">
                    <div class="medan medan--cari" style="grid-column: span 3;">
                        <label for="cariPeserta">Cari peserta</label>
                        <input type="search" id="cariPeserta" name="q" class="kendali"
                               value="{{ $kataKunci }}" placeholder="Nama peserta, nomor, atau hasil…" autocomplete="off">
                        <i class="bi bi-search" aria-hidden="true"></i>
                    </div>
                    <div class="medan" style="justify-content:flex-end;">
                        <button type="submit" class="tbl tbl--utama tbl--kecil" style="width:100%;">
                            <i class="bi bi-search" aria-hidden="true"></i> Cari
                        </button>
                    </div>
                </div>
                @if ($kataKunci !== '')
                    <div class="panel-saring__aksi">
                        <span class="teks-halus">Menyaring peserta pada kegiatan ini saja.</span>
                        <a href="{{ route('agenda.show', $event->id) }}" class="tbl tbl--garis tbl--kecil">Atur ulang</a>
                    </div>
                @endif
            </form>

            @if (!$adaBaris)
                <div style="margin-top:24px;">
                    <x-public.empty-state
                        judul="Data belum tersedia"
                        pesan="Tidak ada peserta yang cocok dengan kata kunci ini.">
                        <a href="{{ route('agenda.show', $event->id) }}" class="tbl tbl--garis tbl--kecil">Lihat semua peserta</a>
                    </x-public.empty-state>
                </div>
            @else
                <div class="bar-hasil">
                    <span class="bar-hasil__jumlah">
                        Menampilkan <b class="angka">{{ number_format($peserta->firstItem(), 0, ',', '.') }}–{{ number_format($peserta->lastItem(), 0, ',', '.') }}</b>
                        dari <b class="angka">{{ number_format($peserta->total(), 0, ',', '.') }}</b> baris peserta
                    </span>
                    {{-- Urutannya: peraih medali lebih dulu, lalu kategori, lalu urutan
                         pencatatan. Pada pelatihan yang tidak mencatat medali, yang
                         benar-benar menentukan adalah kategori/subkegiatan, jadi
                         keterangannya mengikuti itu agar tidak menyesatkan. --}}
                    <span class="teks-halus">{{ $bentuk === 'pelatihan' ? 'Urut menurut subkegiatan' : 'Peraih medali lebih dulu' }}</span>
                </div>

                <div class="kartu-hasil animasi-masuk">
                    <div class="tabel-gulir">
                        <table class="tabel-publik">
                            <caption class="sr-saja">{{ $judulBagian }} pada {{ $event->nama }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Peserta</th>
                                    <th scope="col">Cabang olahraga</th>
                                    <th scope="col">{{ $labelNomor }}</th>
                                    <th scope="col">Kontingen</th>
                                    <th scope="col">{{ $labelHasil }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($peserta as $baris)
                                    <tr>
                                        <td data-label="Peserta">
                                            <span class="tabel-publik__nama">{{ $baris->orang->nama ?? 'Peserta belum dicatat' }}</span>
                                        </td>
                                        <td data-label="Cabang olahraga">{{ $baris->cabor->nama ?? '—' }}</td>
                                        <td data-label="{{ $labelNomor }}">
                                            {{ $baris->kategori ?: '—' }}
                                        </td>
                                        {{-- Kontingen berasal dari riwayat_event.kab_kota_id, yaitu
                                             kontingen yang diwakili peserta pada kegiatan ini —
                                             bukan domisili orangnya. --}}
                                        <td data-label="Kontingen">
                                            {{ $baris->kab_kota->name ?? 'Belum dicatat' }}
                                        </td>
                                        <td data-label="{{ $labelHasil }}">
                                            @if (in_array($baris->medali, ['emas', 'perak', 'perunggu'], true))
                                                <span class="medali medali--{{ $baris->medali }}">
                                                    <i class="bi bi-award-fill" aria-hidden="true"></i>
                                                    {{ ucfirst($baris->medali) }}
                                                </span>
                                            @endif
                                            @if ($baris->prestasi)
                                                <span @class(['teks-halus' => in_array($baris->medali, ['emas','perak','perunggu'], true)])>
                                                    {{ $baris->prestasi }}
                                                </span>
                                            @endif
                                            @if (!$baris->prestasi && !in_array($baris->medali, ['emas', 'perak', 'perunggu'], true))
                                                {{-- Tidak ada hasil tercatat: dinyatakan apa adanya,
                                                     bukan dianggap menang atau lulus. --}}
                                                <span class="medali medali--kosong">Hasil belum dicatat</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                {{ $peserta->links('public.paginasi') }}
            @endif
        @endif

        <div style="text-align:center; margin-top:34px;">
            <a href="{{ route('agenda.public') }}" class="tbl tbl--garis">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke agenda
            </a>
        </div>
    </div>
</section>

@endsection
