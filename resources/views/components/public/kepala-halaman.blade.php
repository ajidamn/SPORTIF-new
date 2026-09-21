@props([
    'judul'     => '',
    'pengantar' => null,
    'remah'     => null,   // label remah roti terakhir; null = pakai judul
])

{{-- Pita pengantar halaman daftar publik. Bentuk dan warnanya sama dengan
     .kepala-domain supaya seluruh halaman publik terbaca satu keluarga. --}}
<section class="kepala-halaman">
    <div class="kepala-halaman__lapisan" aria-hidden="true">
        <span class="hero__bola hero__bola--kanan"></span>
        <span class="hero__kisi"></span>
    </div>

    <div class="wadah">
        <nav class="remah" aria-label="Remah roti">
            <a href="{{ route('landing') }}">Beranda</a>
            <span aria-hidden="true">/</span>
            <span>{{ $remah ?? $judul }}</span>
        </nav>

        <h1>{{ $judul }}</h1>

        @if ($pengantar)
            <p>{{ $pengantar }}</p>
        @endif

        {{-- Slot untuk angka ringkas atau chip tambahan. --}}
        {{ $slot }}
    </div>
</section>
