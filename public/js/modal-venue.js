/* ==========================================================================
   SPORTIF — Modal detail venue pada halaman publik.

   Satu-satunya jalur pemuatan detail venue: dipakai kartu venue
   (.kartu-venue[data-venue]) dan tombol "Lihat Detail" pada popup marker peta,
   di /olahraga-prestasi maupun /prasarana. Tidak ada modal kedua.

   Markup modalnya ada di resources/views/components/public/modal-venue.blade.php.
   Berkas ini butuh bootstrap.bundle (Modal) dan harus dimuat sesudahnya.

   Seluruh teks dari basis data dipasang lewat textContent pada simpul DOM,
   bukan dirangkai sebagai string HTML.
   ========================================================================== */
(function () {
    'use strict';

    var simpul = document.getElementById('modalVenue');
    var isi    = document.getElementById('modalVenueIsi');
    var kaki   = document.getElementById('modalVenueKaki');
    var judul  = document.getElementById('modalVenueJudul');
    var kartu  = Array.prototype.slice.call(document.querySelectorAll('.kartu-venue[data-venue]'));

    // Kartu boleh kosong: popup marker peta juga membuka modal yang sama.
    if (!simpul || !isi || typeof bootstrap === 'undefined') return;

    var modal = new bootstrap.Modal(simpul);   // keyboard: true → Esc menutup dialog

    // Penanda permintaan terakhir. Bila pengguna berpindah kartu sebelum
    // permintaan sebelumnya selesai, hasil yang datang terlambat dibuang
    // sehingga modal tidak pernah menampilkan venue yang salah.
    var permintaanKe = 0;
    var batalkan = null;

    function lolos(teks) {
        return String(teks == null ? '' : teks)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function baris(label, nilai) {
        if (nilai == null || nilai === '') return '';
        return '<div class="venue-detail__baris">' +
               '<dt>' + lolos(label) + '</dt>' +
               '<dd>' + lolos(nilai) + '</dd></div>';
    }

    function keadaanMemuat(nama) {
        judul.textContent = nama || 'Detail venue';
        kaki.innerHTML = '';
        isi.innerHTML =
            '<div class="venue-detail__keadaan">' +
            '<span class="venue-detail__pemuat" aria-hidden="true"></span>' +
            '<p>Memuat detail venue…</p></div>';
    }

    function keadaanGagal(id, nama) {
        kaki.innerHTML = '';
        isi.innerHTML =
            '<div class="keadaan keadaan--gagal keadaan--ramping">' +
            '<i class="bi bi-exclamation-triangle keadaan__ikon" aria-hidden="true"></i>' +
            '<div class="keadaan__judul">Detail venue gagal dimuat</div>' +
            '<p class="keadaan__pesan">Data venue tidak dapat dibaca saat ini. ' +
            'Ini bukan berarti datanya kosong.</p>' +
            '<div class="keadaan__aksi">' +
            '<button type="button" class="tbl tbl--garis tbl--kecil" id="venueCobaLagi">Coba lagi</button>' +
            '</div></div>';
        var ulang = document.getElementById('venueCobaLagi');
        if (ulang) ulang.addEventListener('click', function () { muat(id, nama); });
    }

    function tautanPeta(d) {
        // Koordinat sah → titik persis. Tanpa koordinat → pencarian alamat,
        // dan labelnya dinyatakan apa adanya sebagai pencarian.
        if (typeof d.latitude === 'number' && typeof d.longitude === 'number') {
            return {
                url: 'https://www.google.com/maps/search/?api=1&query=' + d.latitude + ',' + d.longitude,
                label: 'Buka di Google Maps'
            };
        }
        var kata = [d.nama, d.alamat, d.lokasi].filter(Boolean).join(', ');
        if (!kata) return null;
        return {
            url: 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(kata),
            label: 'Cari alamat di Google Maps'
        };
    }

    /**
     * Galeri foto venue.
     *
     * Dibangun ulang setiap kali detail digambar, sehingga berpindah venue
     * selalu mengosongkan galeri sebelumnya — tidak ada foto yang tertinggal.
     * Geser sentuh memakai gulir-jepret bawaan peramban; tombol dan titik
     * hanya memanggil scrollTo. Tidak ada autoplay.
     */
    function bangunGaleri(d) {
        var foto = (d.fotos || []).filter(function (f) { return f && f.url; });

        if (!foto.length) {
            var kosong = document.createElement('div');
            kosong.className = 'galeri--kosong';
            var ik = document.createElement('i');
            ik.className = 'bi bi-image';
            ik.setAttribute('aria-hidden', 'true');
            kosong.appendChild(ik);
            var tk = document.createElement('span');
            tk.textContent = 'Foto venue belum tersedia';
            kosong.appendChild(tk);
            return kosong;
        }

        var galeri = document.createElement('div');
        galeri.className = 'galeri';

        var bingkai = document.createElement('div');
        bingkai.className = 'galeri__bingkai';

        var jalur = document.createElement('div');
        jalur.className = 'galeri__jalur';
        jalur.setAttribute('role', 'group');
        jalur.setAttribute('aria-label', 'Galeri foto ' + (d.nama || 'venue'));

        foto.forEach(function (f, i) {
            var slide = document.createElement('figure');
            slide.className = 'galeri__slide';

            var img = document.createElement('img');
            img.src = f.url;
            // Rasio dijaga lewat CSS (aspect-ratio + object-fit), bukan dengan
            // memaksa tinggi tetap pada masing-masing gambar.
            img.alt = f.deskripsi || ('Foto ' + (i + 1) + ' ' + (d.nama || 'venue'));
            img.loading = i === 0 ? 'eager' : 'lazy';
            img.decoding = 'async';
            slide.appendChild(img);

            if (f.deskripsi) {
                var cap = document.createElement('figcaption');
                cap.className = 'galeri__keterangan';
                cap.textContent = f.deskripsi;
                slide.appendChild(cap);
            }

            jalur.appendChild(slide);
        });

        bingkai.appendChild(jalur);
        galeri.appendChild(bingkai);

        // Satu foto: kontrol navigasi tidak dirender sama sekali.
        if (foto.length < 2) return galeri;

        function tombolNav(arah, label, ikon) {
            var t = document.createElement('button');
            t.type = 'button';
            t.className = 'galeri__nav galeri__nav--' + arah;
            t.setAttribute('aria-label', label);
            var i = document.createElement('i');
            i.className = 'bi ' + ikon;
            i.setAttribute('aria-hidden', 'true');
            t.appendChild(i);
            return t;
        }

        var kiri  = tombolNav('kiri', 'Foto sebelumnya', 'bi-chevron-left');
        var kanan = tombolNav('kanan', 'Foto berikutnya', 'bi-chevron-right');
        bingkai.appendChild(kiri);
        bingkai.appendChild(kanan);

        var indikator = document.createElement('div');
        indikator.className = 'galeri__indikator';

        var titik = foto.map(function (_, i) {
            var t = document.createElement('button');
            t.type = 'button';
            t.className = 'galeri__titik';
            t.setAttribute('aria-label', 'Ke foto ' + (i + 1));
            t.addEventListener('click', function () { keFoto(i); });
            indikator.appendChild(t);
            return t;
        });

        var hitung = document.createElement('span');
        hitung.className = 'galeri__hitung';
        hitung.setAttribute('aria-live', 'polite');
        indikator.appendChild(hitung);
        galeri.appendChild(indikator);

        var posisi = 0;

        function keFoto(i) {
            posisi = Math.max(0, Math.min(foto.length - 1, i));
            jalur.scrollTo({ left: jalur.clientWidth * posisi, behavior: 'smooth' });
            segarkan();
        }

        function segarkan() {
            titik.forEach(function (t, i) {
                t.setAttribute('aria-current', i === posisi ? 'true' : 'false');
            });
            hitung.textContent = (posisi + 1) + ' / ' + foto.length;
            kiri.disabled  = posisi === 0;
            kanan.disabled = posisi === foto.length - 1;
        }

        kiri.addEventListener('click', function () { keFoto(posisi - 1); });
        kanan.addEventListener('click', function () { keFoto(posisi + 1); });

        // Geser sentuh memindahkan gulir; posisi dibaca kembali dari situ.
        var jeda = null;
        jalur.addEventListener('scroll', function () {
            clearTimeout(jeda);
            jeda = setTimeout(function () {
                var lebar = jalur.clientWidth || 1;
                posisi = Math.round(jalur.scrollLeft / lebar);
                segarkan();
            }, 90);
        }, { passive: true });

        segarkan();
        return galeri;
    }

    function gambar(d) {
        judul.textContent = d.nama || 'Detail venue';
        isi.innerHTML = '';

        // ── Galeri ──────────────────────────────────────────
        isi.appendChild(bangunGaleri(d));

        // ── Informasi umum: dua kolom desktop, satu kolom ponsel ──
        var keterangan =
            baris('Kabupaten/kota', d.lokasi) +
            baris('Kategori', d.kategori) +
            baris('Standar', d.standar) +
            baris('Pengelola', d.pengelola) +
            baris('Kapasitas', d.kapasitas ? Number(d.kapasitas).toLocaleString('id-ID') + ' orang' : null) +
            baris('Bidang', d.bidang) +
            baris('Alamat', d.alamat) +
            baris('Keterangan', d.keterangan);

        var info = document.createElement('div');
        info.innerHTML = '<dl class="venue-detail__daftar detail-daftar--dua" style="margin-top:22px;">' +
            (keterangan || '<div><dt>Informasi</dt><dd>Belum tercatat.</dd></div>') +
            '</dl>';
        isi.appendChild(info.firstChild);

        // ── Cabang olahraga terkait ─────────────────────────
        // Relasi cabor_prasarana menyatakan cabor yang tersedia di venue ini,
        // bukan cabor yang dipertandingkan — tidak ada data pertandingan di sini.
        var blokCabor = document.createElement('section');
        blokCabor.className = 'venue-detail__blok';
        blokCabor.innerHTML = '<h3>Cabang olahraga terkait</h3>' +
            (d.cabors && d.cabors.length
                ? '<div class="venue-detail__cabor">' + d.cabors.map(function (c) {
                      return '<span class="chip chip-netral">' + lolos(c.nama) + '</span>';
                  }).join('') + '</div>'
                : '<p class="teks-halus">Belum ada cabang olahraga yang dikaitkan dengan venue ini.</p>');
        isi.appendChild(blokCabor);

        // ── Fasilitas: tiga kolom desktop, dua tablet, satu ponsel ──
        var blokFasilitas = document.createElement('section');
        blokFasilitas.className = 'venue-detail__blok';
        blokFasilitas.innerHTML = '<h3>Fasilitas</h3>' +
            (d.fasilitas && d.fasilitas.length
                ? '<ul class="petak-fasilitas">' + d.fasilitas.map(function (f) {
                      var rinci = [];
                      if (f.jumlah) rinci.push(Number(f.jumlah).toLocaleString('id-ID') + ' unit');
                      if (f.kondisi) rinci.push('kondisi ' + f.kondisi);
                      return '<li><i class="bi bi-check2-circle" aria-hidden="true"></i><span>' +
                             '<span class="petak-fasilitas__nama">' + lolos(f.nama) + '</span>' +
                             (rinci.length ? '<span class="teks-halus">' + lolos(rinci.join(' · ')) + '</span>' : '') +
                             (f.keterangan ? '<span class="teks-halus">' + lolos(f.keterangan) + '</span>' : '') +
                             '</span></li>';
                  }).join('') + '</ul>'
                : '<p class="teks-halus">Belum ada fasilitas yang tercatat untuk venue ini.</p>');
        isi.appendChild(blokFasilitas);

        // ── Kaki: tombol peta tetap seperti sebelumnya ──────
        var peta = tautanPeta(d);
        kaki.innerHTML =
            (peta ? '<a class="tbl tbl--utama tbl--kecil" href="' + lolos(peta.url) + '" ' +
                    'target="_blank" rel="noopener noreferrer">' +
                    '<i class="bi bi-geo-alt-fill" aria-hidden="true"></i> ' + lolos(peta.label) + '</a>'
                  : '<span class="teks-halus">Titik koordinat dan alamat belum tercatat.</span>') +
            '<button type="button" class="tbl tbl--garis tbl--kecil" data-bs-dismiss="modal">Tutup</button>';
    }

    function muat(id, nama) {
        var ke = ++permintaanKe;
        keadaanMemuat(nama);

        if (batalkan) batalkan.abort();
        batalkan = ('AbortController' in window) ? new AbortController() : null;

        fetch('/api/v1/public/prasarana/' + encodeURIComponent(id), {
            headers: { 'Accept': 'application/json' },
            signal: batalkan ? batalkan.signal : undefined
        })
            .then(function (r) {
                if (!r.ok) throw new Error('status ' + r.status);
                return r.json();
            })
            .then(function (d) {
                if (ke !== permintaanKe) return;   // kartu sudah berganti
                gambar(d);
            })
            .catch(function (e) {
                if (e && e.name === 'AbortError') return;
                if (ke !== permintaanKe) return;
                keadaanGagal(id, nama);
            });
    }

    // Elemen yang harus menerima fokus kembali setelah modal ditutup. Diisi
    // hanya bila modal dibuka dari kartu; bila dibuka dari popup peta, marker
    // ikut hilang/berpindah sehingga fokus dibiarkan pada perilaku bawaan.
    var pemicuTerakhir = null;

    kartu.forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            pemicuTerakhir = tombol;
            modal.show();
            muat(tombol.dataset.venue, tombol.dataset.nama);
        });
    });

    /**
     * Pintu masuk tunggal untuk membuka modal venue dari luar blok ini —
     * dipakai tombol "Lihat Detail" pada popup marker peta. Tidak ada modal
     * kedua dan tidak ada jalur pemuatan detail kedua.
     */
    window.bukaModalVenue = function (id, nama) {
        if (id == null) return;
        pemicuTerakhir = null;
        modal.show();
        muat(id, nama);
    };

    simpul.addEventListener('hidden.bs.modal', function () {
        if (batalkan) { batalkan.abort(); batalkan = null; }
        permintaanKe += 1;
        if (pemicuTerakhir) pemicuTerakhir.focus();
    });
})();
