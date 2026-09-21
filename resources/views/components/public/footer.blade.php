@php
    $domainFooter = app(\App\Services\PublicDomainService::class)->daftar();
@endphp

<footer class="footer-publik">
    {{-- Gelombang pemisah supaya footer menyatu dengan seksi di atasnya. --}}
    <svg class="footer-publik__gelombang" viewBox="0 0 1440 96" preserveAspectRatio="none" aria-hidden="true" focusable="false">
        <path d="M0 40 C 260 96, 470 0, 740 30 C 1010 60, 1230 8, 1440 44 L1440 0 L0 0 Z" fill="#FFFFFF"/>
    </svg>

    <div class="footer-publik__dekor" aria-hidden="true"></div>

    <div class="wadah footer-publik__inti">
        <div class="footer__grid animasi-runtun">
            <div class="animasi-masuk">
                <div class="footer__merek">
                    <img src="{{ asset('logo/4_sportif.png') }}"
                         alt="SPORTIF — Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur"
                         width="1738" height="568">
                </div>
                <p class="footer__deskripsi">
                    Satu Data Kepemudaan dan Keolahragaan Integratif. Portal data resmi
                    Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur.
                </p>
            </div>

            <nav class="animasi-masuk" aria-labelledby="footerBidang">
                <h4 id="footerBidang">Bidang</h4>
                <ul>
                    @foreach ($domainFooter as $domain)
                        <li><a href="{{ $domain['url'] }}">{{ $domain['nama'] }}</a></li>
                    @endforeach
                </ul>
            </nav>

            <nav class="animasi-masuk" aria-labelledby="footerTautan">
                <h4 id="footerTautan">Data &amp; Layanan</h4>
                <ul>
                    <li><a href="{{ route('landing') }}">Beranda</a></li>
                    <li><a href="{{ route('orang.public') }}">Data Insan</a></li>
                    <li><a href="{{ route('prasarana.public') }}">Prasarana</a></li>
                    <li><a href="{{ route('organisasi.public') }}">Organisasi</a></li>
                    <li><a href="{{ route('informasi.index') }}">Informasi</a></li>
                    <li><a href="{{ route('landing') }}#agenda">Agenda Kegiatan</a></li>
                </ul>
            </nav>

            <div class="animasi-masuk">
                <h4>Kontak</h4>
                <ul class="footer__kontak">
                    <li>
                        <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                        <span>Jl. Kayoon No. 56, Surabaya, Jawa Timur 60271</span>
                    </li>
                    <li>
                        <i class="bi bi-telephone-fill" aria-hidden="true"></i>
                        <a href="tel:+62315344927">(031) 5344927</a>
                    </li>
                    <li>
                        <i class="bi bi-envelope-fill" aria-hidden="true"></i>
                        <a href="mailto:dispora@jatimprov.go.id">dispora@jatimprov.go.id</a>
                    </li>
                    <li>
                        <i class="bi bi-globe2" aria-hidden="true"></i>
                        <a href="https://dispora.jatimprov.go.id" target="_blank" rel="noopener noreferrer">
                            dispora.jatimprov.go.id
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="footer__bawah animasi-masuk" style="--jeda: 120ms">
            <span>&copy; {{ date('Y') }} Dinas Kepemudaan dan Olahraga Provinsi Jawa Timur</span>
            <span>SPORTIF — Satu Data Kepemudaan dan Keolahragaan Integratif</span>
        </div>
    </div>
</footer>
