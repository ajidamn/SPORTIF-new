/* ==========================================================================
   SPORTIF — Marker dan popup venue pada peta publik.

   Dipakai bersama oleh /olahraga-prestasi dan /prasarana supaya bentuk pin,
   isi popup, dan perilaku "satu popup terbuka" persis sama. Peta area admin
   tidak memuat berkas ini.

   Seluruh teks yang berasal dari basis data dipasang lewat textContent pada
   simpul DOM, bukan dirangkai sebagai string HTML, sehingga nama venue atau
   nama cabor yang memuat karakter markup tidak pernah tereksekusi.
   ========================================================================== */
(function (global) {
    'use strict';

    if (typeof L === 'undefined') return;

    var KELAS_TERPILIH = 'penanda-venue--terpilih';

    /**
     * Pin lokasi bertema tosca matang.
     * iconAnchor [17, 41] menaruh ujung pin tepat di koordinat: sudut siku
     * kotak 34px berpindah ke bawah-tengah setelah diputar -45°.
     */
    function ikonVenue() {
        return L.divIcon({
            className: 'penanda-venue__bungkus',
            html: '<span class="penanda-venue"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>',
            iconSize:   [34, 34],
            iconAnchor: [17, 41],
            popupAnchor: [0, -44]
        });
    }

    function el(tag, kelas, teks) {
        var n = document.createElement(tag);
        if (kelas) n.className = kelas;
        if (teks != null) n.textContent = teks;
        return n;
    }

    function ikon(nama) {
        var i = document.createElement('i');
        i.className = 'bi ' + nama;
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    /**
     * Satu baris berikon di dalam popup. Bila nilainya kosong, yang ditampilkan
     * adalah keterangan singkat apa adanya — bukan data karangan.
     */
    function baris(namaIkon, nilai, pesanKosong) {
        var b = el('div', 'popup-venue__baris');
        b.appendChild(ikon(namaIkon));
        var teks = el('span', nilai ? null : 'popup-venue__kosong', nilai || pesanKosong);
        b.appendChild(teks);
        return b;
    }

    /**
     * Isi popup venue.
     *
     * @param {{nama: string, lokasi: ?string, cabor: ?Array<string>, pengelola: ?string}} data
     * @param {?function} saatDetail  Dipanggil saat tombol "Lihat Detail" ditekan.
     * @returns {HTMLElement}
     */
    function isiPopup(data, saatDetail) {
        var wadah = el('div', 'popup-venue__isi');

        wadah.appendChild(el('strong', 'popup-venue__nama', data.nama || 'Venue tanpa nama'));

        var lokasi = el('div', 'popup-venue__lokasi');
        lokasi.appendChild(ikon('bi-geo-alt'));
        lokasi.appendChild(el('span', null, data.lokasi || 'Kabupaten/kota belum dicatat'));
        wadah.appendChild(lokasi);

        wadah.appendChild(el('hr', 'popup-venue__pisah'));

        var cabor = (data.cabor || []).filter(Boolean);
        wadah.appendChild(baris('bi-trophy-fill', cabor.length ? cabor.join(', ') : null,
            'Cabang olahraga terkait belum dicatat'));

        wadah.appendChild(baris('bi-building-fill', data.pengelola || null,
            'Pengelola belum dicatat'));

        if (typeof saatDetail === 'function') {
            var tombol = el('button', 'popup-venue__tombol', null);
            tombol.type = 'button';
            tombol.appendChild(ikon('bi-arrow-right-circle'));
            tombol.appendChild(el('span', null, 'Lihat Detail'));
            tombol.addEventListener('click', function () { saatDetail(data); });
            wadah.appendChild(tombol);
        }

        return wadah;
    }

    /**
     * Membuat marker lengkap dengan popup dan menambahkannya ke peta.
     * Popup dibuat ulang tiap kali dibuka supaya isinya selalu milik marker
     * yang benar-benar diklik.
     */
    function buatMarker(peta, data, saatDetail) {
        var penanda = L.marker([data.lat, data.lng], {
            icon: ikonVenue(),
            title: data.nama || '',
            alt: data.nama ? ('Venue ' + data.nama) : 'Venue',
            riseOnHover: true
        });

        penanda.bindPopup(function () { return isiPopup(data, saatDetail); }, {
            className: 'popup-venue',
            maxWidth: 320,
            minWidth: 260,
            // autoClose + closeOnClick bawaan Leaflet sudah menjamin hanya satu
            // popup terbuka; autoPanPadding menjaga popup tidak terpotong tepi peta.
            autoPan: true,
            autoPanPadding: [24, 24],
            closeButton: true
        });

        penanda.addTo(peta);
        return penanda;
    }

    /** Menandai marker terpilih dan melepas tanda dari marker sebelumnya. */
    function pasangPenandaTerpilih(peta) {
        function bersihkan() {
            var lama = peta.getContainer().querySelectorAll('.' + KELAS_TERPILIH);
            Array.prototype.forEach.call(lama, function (n) { n.classList.remove(KELAS_TERPILIH); });
        }

        peta.on('popupopen', function (e) {
            bersihkan();
            var simpul = e.popup._source && e.popup._source.getElement
                ? e.popup._source.getElement()
                : null;
            var pin = simpul ? simpul.querySelector('.penanda-venue') : null;
            if (pin) pin.classList.add(KELAS_TERPILIH);
        });

        peta.on('popupclose', bersihkan);
    }

    global.PetaVenue = {
        ikon: ikonVenue,
        isiPopup: isiPopup,
        buatMarker: buatMarker,
        pasangPenandaTerpilih: pasangPenandaTerpilih
    };
})(window);
