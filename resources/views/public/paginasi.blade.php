{{--
    Paginasi khusus halaman publik.

    Dipanggil eksplisit per halaman dengan $paginator->links('public.paginasi'),
    bukan lewat Paginator::useBootstrapFive() yang berlaku global dan ikut
    mengubah tampilan paginasi area admin.
--}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman">
        <ul class="paginasi">
            {{-- Sebelumnya --}}
            @if ($paginator->onFirstPage())
                <li>
                    <span class="paginasi__tombol" aria-disabled="true" aria-label="Halaman sebelumnya">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </span>
                </li>
            @else
                <li>
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
                       class="paginasi__tombol" aria-label="Halaman sebelumnya">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </a>
                </li>
            @endif

            {{-- Nomor halaman --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="paginasi__jeda" aria-hidden="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li>
                                <span class="paginasi__tombol" aria-current="page"
                                      aria-label="Halaman {{ $page }}, halaman saat ini">{{ $page }}</span>
                            </li>
                        @else
                            <li>
                                <a href="{{ $url }}" class="paginasi__tombol"
                                   aria-label="Halaman {{ $page }}">{{ $page }}</a>
                            </li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Berikutnya --}}
            @if ($paginator->hasMorePages())
                <li>
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next"
                       class="paginasi__tombol" aria-label="Halaman berikutnya">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                </li>
            @else
                <li>
                    <span class="paginasi__tombol" aria-disabled="true" aria-label="Halaman berikutnya">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </span>
                </li>
            @endif

            <li class="paginasi__ringkas">
                Menampilkan {{ number_format($paginator->firstItem() ?? 0, 0, ',', '.') }}–{{ number_format($paginator->lastItem() ?? 0, 0, ',', '.') }}
                dari {{ number_format($paginator->total(), 0, ',', '.') }} data
            </li>
        </ul>
    </nav>
@endif
