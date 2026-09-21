<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Satu Data Kepemudaan dan Keolahragaan Integratif') — SPORTIF</title>
    <meta name="description" content="@yield('description', 'Portal data kepemudaan dan keolahragaan Provinsi Jawa Timur.')">
    <link rel="icon" type="image/png" href="{{ asset('logo/4_sportif.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/public.css') }}" rel="stylesheet">
    @stack('styles')

    {{-- Penanda JS aktif. Tanpa JavaScript, kartu tetap terlihat dan angka
         statistik tetap menampilkan nilai akhir dari server. --}}
    <script>document.documentElement.classList.add('js-animasi');</script>
</head>
<body>
    <a href="#konten-utama" class="lewati-konten">Lewati ke konten utama</a>

    <x-public.info-bar />
    <x-public.navbar :aktif="$domainAktif ?? null" />

    <main id="konten-utama">
        @yield('content')
    </main>

    <x-public.footer />

    <script>
    (function () {
        'use strict';

        // ── Dropdown domain (desktop) ────────────────────────────
        var pemicuList = Array.prototype.slice.call(document.querySelectorAll('.menu-domain__pemicu[data-panel]'));

        function tutupSemua(kecuali) {
            pemicuList.forEach(function (pemicu) {
                if (pemicu === kecuali) return;
                var panel = document.getElementById(pemicu.dataset.panel);
                if (panel) panel.hidden = true;
                pemicu.setAttribute('aria-expanded', 'false');
            });
        }

        // Buka dengan hover hanya pada penunjuk presisi (mouse/trackpad).
        // Sentuhan dan papan ketik tetap memakai klik.
        var penunjukPresisi = window.matchMedia('(hover: hover) and (pointer: fine)');
        var jedaTutup = null;

        pemicuList.forEach(function (pemicu) {
            var panel = document.getElementById(pemicu.dataset.panel);
            if (!panel) return;

            var induk = pemicu.closest('li');

            function buka() {
                clearTimeout(jedaTutup);
                tutupSemua(pemicu);
                panel.hidden = false;
                pemicu.setAttribute('aria-expanded', 'true');
            }

            function tutupBerjeda() {
                // Jeda + jembatan CSS di .menu-domain__panel::before menjaga panel
                // tetap terbuka saat pointer bergerak dari chip ke submenu.
                clearTimeout(jedaTutup);
                jedaTutup = setTimeout(function () {
                    panel.hidden = true;
                    pemicu.setAttribute('aria-expanded', 'false');
                }, 260);
            }

            if (induk) {
                induk.addEventListener('mouseenter', function () {
                    if (penunjukPresisi.matches) buka();
                });
                induk.addEventListener('mouseleave', function () {
                    if (penunjukPresisi.matches) tutupBerjeda();
                });
                induk.addEventListener('focusin', function () { clearTimeout(jedaTutup); });
            }

            pemicu.addEventListener('click', function () {
                clearTimeout(jedaTutup);
                var terbuka = pemicu.getAttribute('aria-expanded') === 'true';
                tutupSemua(pemicu);
                panel.hidden = terbuka;
                pemicu.setAttribute('aria-expanded', terbuka ? 'false' : 'true');
            });

            pemicu.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    tutupSemua(pemicu);
                    panel.hidden = false;
                    pemicu.setAttribute('aria-expanded', 'true');
                    var tautan = panel.querySelector('a');
                    if (tautan) tautan.focus();
                }
            });

            panel.addEventListener('keydown', function (e) {
                var tautan = Array.prototype.slice.call(panel.querySelectorAll('a'));
                var posisi = tautan.indexOf(document.activeElement);
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    (tautan[posisi + 1] || tautan[0]).focus();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    (tautan[posisi - 1] || tautan[tautan.length - 1]).focus();
                }
            });
        });

        document.addEventListener('click', function (e) {
            if (!e.target.closest('.menu-domain > li')) tutupSemua(null);
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var aktif = document.querySelector('.menu-domain__pemicu[aria-expanded="true"]');
            if (aktif) {
                tutupSemua(null);
                aktif.focus();
            }
            if (panelMobile && !panelMobile.hidden) tutupPanelMobile();
        });

        // ── Navbar menyusut saat digulir ─────────────────────────
        var navbar = document.getElementById('navbarPublik');
        if (navbar) {
            window.addEventListener('scroll', function () {
                navbar.classList.toggle('menyusut', window.scrollY > 80);
            }, { passive: true });
        }

        // ── Panel mobile ─────────────────────────────────────────
        var panelMobile = document.getElementById('panelMenuMobile');
        var tombolMenu  = document.getElementById('tombolMenu');
        var tutupMenu   = document.getElementById('tutupMenu');

        function bukaPanelMobile() {
            if (!panelMobile) return;
            panelMobile.hidden = false;
            document.body.style.overflow = 'hidden';
            if (tombolMenu) tombolMenu.setAttribute('aria-expanded', 'true');
            if (tutupMenu) tutupMenu.focus();
        }

        function tutupPanelMobile() {
            if (!panelMobile) return;
            panelMobile.hidden = true;
            document.body.style.overflow = '';
            if (tombolMenu) {
                tombolMenu.setAttribute('aria-expanded', 'false');
                tombolMenu.focus();
            }
        }

        if (tombolMenu) tombolMenu.addEventListener('click', bukaPanelMobile);
        if (tutupMenu) tutupMenu.addEventListener('click', tutupPanelMobile);

        // Kunci fokus di dalam panel selama terbuka.
        if (panelMobile) {
            panelMobile.addEventListener('keydown', function (e) {
                if (e.key !== 'Tab') return;
                var fokusable = panelMobile.querySelectorAll('a[href], button:not([disabled])');
                if (!fokusable.length) return;
                var pertama = fokusable[0];
                var terakhir = fokusable[fokusable.length - 1];
                if (e.shiftKey && document.activeElement === pertama) {
                    e.preventDefault();
                    terakhir.focus();
                } else if (!e.shiftKey && document.activeElement === terakhir) {
                    e.preventDefault();
                    pertama.focus();
                }
            });
        }

        // ── Animasi masuk seksi/kartu + count-up statistik ────────
        // Satu-satunya pengamat untuk .animasi-masuk. Count-up statistik ikut
        // dipicu dari sini supaya tidak ada dua pengamat yang bertabrakan.
        var kurangGerak = window.matchMedia('(prefers-reduced-motion: reduce)');
        var kartuAnimasi = Array.prototype.slice.call(document.querySelectorAll('.animasi-masuk'));

        function formatAngka(n) {
            return Number(n).toLocaleString('id-ID');
        }

        function jalankanHitung(wadahNilai) {
            if (wadahNilai.dataset.selesai === '1') return;
            wadahNilai.dataset.selesai = '1';

            var target = parseInt(wadahNilai.dataset.hitung, 10);
            var tampil = wadahNilai.querySelector('.nilai-tampil');
            if (!tampil || isNaN(target)) return;

            if (kurangGerak.matches || target <= 0) return;

            // Kunci lebar lebih dulu supaya angka yang berubah tidak menggeser
            // tata letak selama animasi.
            var lebar = wadahNilai.getBoundingClientRect().width;
            if (lebar > 0) wadahNilai.style.minWidth = Math.ceil(lebar) + 'px';

            var durasi = 1000;
            var mulai = null;

            function langkah(waktu) {
                if (mulai === null) mulai = waktu;
                var maju = Math.min((waktu - mulai) / durasi, 1);
                var pelan = 1 - Math.pow(1 - maju, 3);
                tampil.textContent = formatAngka(Math.round(target * pelan));
                if (maju < 1) {
                    requestAnimationFrame(langkah);
                } else {
                    tampil.textContent = formatAngka(target);
                }
            }

            tampil.textContent = formatAngka(0);
            requestAnimationFrame(langkah);
        }

        function munculkan(kartu) {
            kartu.classList.add('tampil');
            var nilai = kartu.querySelector('[data-hitung]');
            if (nilai) jalankanHitung(nilai);
        }

        if (!kartuAnimasi.length) {
            // tidak ada yang perlu dianimasikan
        } else if (kurangGerak.matches || !('IntersectionObserver' in window)) {
            kartuAnimasi.forEach(function (kartu) { kartu.classList.add('tampil'); });
        } else {
            var pengamat = new IntersectionObserver(function (entri) {
                entri.forEach(function (e) {
                    if (!e.isIntersecting) return;
                    munculkan(e.target);
                    pengamat.unobserve(e.target);
                });
                // threshold 0: elemen yang lebih tinggi daripada viewport (mis. petak
            // kartu atau isi footer) tetap tampil; rootMargin hanya menahan
            // sedikit supaya munculnya terasa saat elemen benar-benar masuk.
        }, { threshold: 0, rootMargin: '0px 0px -40px 0px' });

            kartuAnimasi.forEach(function (kartu) { pengamat.observe(kartu); });
        }

        // ── Logo dengan ikon pengganti ───────────────────────────
        // Wadah [data-logo] memuat <img> logo dan <i> ikon cadangan yang
        // tersembunyi. Bila gambar logonya tidak berhasil tampil, keduanya
        // ditukar sehingga
        // kartu tidak pernah menyisakan kotak kosong.
        Array.prototype.forEach.call(document.querySelectorAll('[data-logo] img'), function (img) {
            function pakaiCadangan() {
                img.hidden = true;
                var cadangan = img.parentNode.querySelector('i');
                if (cadangan) cadangan.hidden = false;
            }
            img.addEventListener('error', pakaiCadangan);
            // Gambar yang sudah selesai gagal sebelum pendengar terpasang.
            if (img.complete && img.naturalWidth === 0) pakaiCadangan();
        });

        Array.prototype.forEach.call(document.querySelectorAll('.akordeon__pemicu'), function (pemicu) {
            var isi = document.getElementById(pemicu.dataset.akordeon);
            if (!isi) return;
            pemicu.addEventListener('click', function () {
                var terbuka = pemicu.getAttribute('aria-expanded') === 'true';
                isi.hidden = terbuka;
                pemicu.setAttribute('aria-expanded', terbuka ? 'false' : 'true');
            });
        });
    })();
    </script>

    @stack('scripts')
</body>
</html>
