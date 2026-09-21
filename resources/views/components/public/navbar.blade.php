@props(['aktif' => null])

@php
    /**
     * Every domain title is always rendered and always points at its own
     * landing page. A submenu entry is only rendered when the destination page
     * exists and currently holds data, so no menu item is a dead end.
     */
    $navigasi = app(\App\Services\PublicDomainService::class)->navigasi();
@endphp

<header class="navbar-publik" id="navbarPublik">
    <div class="navbar__identitas">
        <div class="wadah">
            <a href="{{ route('landing') }}" class="merek" aria-label="SPORTIF — beranda">
                {{-- Logo saja: nama dan deskripsi sudah ada di dalam logo. --}}
                <img src="{{ asset('logo/4_sportif.png') }}" alt="SPORTIF — Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur" width="1738" height="568">
            </a>

            <div class="navbar__utilitas">
                <a href="{{ route('informasi.index') }}" class="tbl tbl--garis tbl--kecil">
                    <i class="bi bi-newspaper" aria-hidden="true"></i> Informasi
                </a>
                <a href="{{ route('admin.login') }}" class="tbl tbl--utama tbl--kecil">
                    <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Masuk
                </a>
            </div>

            <button type="button" class="navbar__tombol-menu" id="tombolMenu"
                    aria-expanded="false" aria-controls="panelMenuMobile">
                <i class="bi bi-list" aria-hidden="true"></i> Menu
            </button>
        </div>
    </div>

    <nav class="navbar__domain" aria-label="Bidang data">
        <div class="wadah">
            <ul class="menu-domain">
                @foreach ($navigasi as $i => $domain)
                    <li class="{{ $aktif === $domain['slug'] ? 'aktif' : '' }}">
                        @if (count($domain['submenu']) > 0)
                            <button type="button" class="menu-domain__pemicu"
                                    data-panel="panelDomain{{ $i }}"
                                    aria-expanded="false" aria-controls="panelDomain{{ $i }}">
                                {{ $domain['nama'] }}
                                <i class="bi bi-chevron-down" aria-hidden="true"></i>
                            </button>
                            <ul class="menu-domain__panel" id="panelDomain{{ $i }}" hidden>
                                <li>
                                    <a href="{{ $domain['url'] }}">Profil Bidang</a>
                                </li>
                                @foreach ($domain['submenu'] as $item)
                                    <li>
                                        <a href="{{ $item['url'] }}">
                                            <span>{{ $item['label'] }}</span>
                                            <span class="jumlah">{{ number_format($item['jumlah'], 0, ',', '.') }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <a href="{{ $domain['url'] }}" class="menu-domain__pemicu">{{ $domain['nama'] }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </nav>
</header>

<div class="panel-mobile" id="panelMenuMobile" hidden>
    <div class="panel-mobile__kepala">
        <a href="{{ route('landing') }}" class="merek" aria-label="SPORTIF — beranda">
            <img src="{{ asset('logo/4_sportif.png') }}" alt="SPORTIF" width="1738" height="568">
        </a>
        <button type="button" class="panel-mobile__tutup" id="tutupMenu" aria-label="Tutup menu">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <div class="panel-mobile__isi">
        @foreach ($navigasi as $i => $domain)
            <div class="akordeon">
                @if (count($domain['submenu']) > 0)
                    <button type="button" class="akordeon__pemicu"
                            data-akordeon="akordeon{{ $i }}"
                            aria-expanded="false" aria-controls="akordeon{{ $i }}">
                        {{ $domain['nama'] }}
                        <i class="bi bi-chevron-down" aria-hidden="true"></i>
                    </button>
                    <ul class="akordeon__isi" id="akordeon{{ $i }}" hidden>
                        <li><a href="{{ $domain['url'] }}">Profil Bidang</a></li>
                        @foreach ($domain['submenu'] as $item)
                            <li>
                                <a href="{{ $item['url'] }}">
                                    <span>{{ $item['label'] }}</span>
                                    <span class="jumlah">{{ number_format($item['jumlah'], 0, ',', '.') }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <a href="{{ $domain['url'] }}" class="akordeon__tautan">
                        {{ $domain['nama'] }}
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
        @endforeach

        <div style="display:flex; gap:10px; margin-top:20px;">
            <a href="{{ route('informasi.index') }}" class="tbl tbl--garis" style="flex:1;">Informasi</a>
            <a href="{{ route('admin.login') }}" class="tbl tbl--utama" style="flex:1;">Masuk</a>
        </div>
    </div>
</div>
