@extends('layouts.admin')
@section('title', 'Kalender Event')

@section('content')
{{--
    Kalender UMUM kegiatan.

    Sumbernya endpoint publik (/api/v1/public/events): hanya kegiatan yang lolos
    aturan publikasi (approval_status = approved), lintas domain/cabor/wilayah,
    dengan kolom eksplisit. Penyaring di sini adalah penelusuran informasi
    publik — bukan cakupan data akun — sehingga boleh memilih domain, cabor, dan
    wilayah mana pun, dan Reset kembali ke seluruh kegiatan terpublikasi.

    Klik kegiatan membuka detail UMUM (/api/v1/public/events/{id}), tidak pernah
    halaman manajemen event. Pengelolaan tetap lewat menu Manajemen Event.
--}}
<div class="admin-card">
    <div class="card-header">
        <span><i class="bi bi-calendar-event me-2 text-primary"></i>Kalender Event</span>
        <span class="small text-muted">Kegiatan terpublikasi seluruh Jawa Timur</span>
    </div>

    <div class="px-3 pt-3 pb-1" id="kalenderFilterBar">
        <div class="d-flex align-items-center mb-2">
            <i class="bi bi-funnel me-2 text-primary" aria-hidden="true"></i>
            <span class="fw-semibold small text-muted">PENELUSURAN KALENDER</span>
            <button type="button" class="btn btn-sm btn-link text-danger ms-auto p-0" id="kalenderReset" title="Reset penelusuran">
                <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Reset
            </button>
        </div>
        <div class="row g-2 mb-2">
            <div class="col-md-3 col-sm-6">
                <label class="form-label small text-muted mb-1" for="kalFilterJenis">Domain</label>
                <select class="form-select form-select-sm" id="kalFilterJenis"><option value="">Semua</option></select>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small text-muted mb-1" for="kalFilterCabor">Cabor</label>
                <select class="form-select form-select-sm" id="kalFilterCabor"><option value="">Semua</option></select>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small text-muted mb-1" for="kalFilterWilayah">Kab/Kota Penyelenggara</label>
                <select class="form-select form-select-sm" id="kalFilterWilayah"><option value="">Semua</option></select>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small text-muted mb-1" for="kalFilterJenisEvent">Jenis Kegiatan</label>
                <select class="form-select form-select-sm" id="kalFilterJenisEvent">
                    <option value="">Semua</option>
                    <option value="perlombaan">Perlombaan</option>
                    <option value="single event">Single Event</option>
                    <option value="multi event">Multi Event</option>
                    <option value="pelatihan">Pelatihan</option>
                </select>
            </div>
        </div>
    </div>

    <div class="card-body">
        <div id="kalenderPesan" class="alert alert-warning small d-none" role="status"></div>
        <div id="calendar"></div>
    </div>
</div>

{{-- Detail umum kegiatan. Tidak ada tombol pengelolaan di sini. --}}
<div class="modal fade" id="modalDetailKegiatan" tabindex="-1" aria-labelledby="modalDetailKegiatanJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalDetailKegiatanJudul">Detail Kegiatan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="modalDetailKegiatanIsi"></div>
            <div class="modal-footer">
                <a href="#" class="btn btn-outline-primary d-none" id="modalDetailKegiatanPublik" target="_blank" rel="noopener">
                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Halaman publik kegiatan
                </a>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- FullCalendar JS/CSS -->
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/locales-all.min.js"></script>

<script>
(function () {
    'use strict';

    const FILTER = {
        jenis_id: 'kalFilterJenis',
        cabor_id: 'kalFilterCabor',
        kab_kota_id: 'kalFilterWilayah',
        jenis_event: 'kalFilterJenisEvent',
    };

    function lolos(teks) {
        return String(teks == null ? '' : teks)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    async function ambil(url) {
        const r = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    }

    async function isiPilihan() {
        // Referensi PUBLIK: lintas cakupan akun, karena kalender adalah
        // penelusuran informasi publik.
        const [jenis, cabor, wilayah] = await Promise.all([
            ambil('/api/v1/public/jenis?all').catch(() => []),
            ambil('/api/v1/public/cabor?all').catch(() => []),
            ambil('/api/v1/public/kab-kota?all').catch(() => []),
        ]);
        const pasang = (id, daftar, label) => {
            const el = document.getElementById(id);
            (Array.isArray(daftar) ? daftar : (daftar.data || [])).forEach(x => el.add(new Option(x[label], x.id)));
        };
        pasang('kalFilterJenis', jenis, 'nama');
        pasang('kalFilterCabor', cabor, 'nama');
        pasang('kalFilterWilayah', wilayah, 'name');
    }

    function parameterFilter() {
        const p = new URLSearchParams();
        Object.entries(FILTER).forEach(([nama, id]) => {
            const v = document.getElementById(id)?.value;
            if (v) p.set(nama, v);
        });
        return p;
    }

    function warna(e) {
        if (e.status === 'dibatalkan') return '#6c757d';
        const skala = (e.skala || '').toLowerCase();
        if (skala.includes('internasional')) return '#dc3545';
        if (skala.includes('nasional')) return '#fd7e14';
        if (skala.includes('provinsi')) return '#0d6efd';
        return '#198754';
    }

    function tanggalId(t) {
        if (!t) return '-';
        return new Date(t + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    }

    async function bukaDetail(id) {
        const isi = document.getElementById('modalDetailKegiatanIsi');
        const judul = document.getElementById('modalDetailKegiatanJudul');
        const tautan = document.getElementById('modalDetailKegiatanPublik');
        judul.textContent = 'Detail Kegiatan';
        tautan.classList.add('d-none');
        isi.innerHTML = '<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Memuat…</div>';
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDetailKegiatan'));
        modal.show();

        let d;
        try {
            d = await ambil('/api/v1/public/events/' + encodeURIComponent(id));
        } catch (e) {
            isi.innerHTML = '<div class="alert alert-warning mb-0">Detail kegiatan tidak tersedia.</div>';
            return;
        }

        judul.textContent = d.nama || 'Detail Kegiatan';
        const baris = (label, nilai) => (nilai === null || nilai === undefined || nilai === '') ? ''
            : `<tr><th class="text-muted fw-normal small pe-3" style="width:34%">${lolos(label)}</th><td>${lolos(nilai)}</td></tr>`;
        const jadwal = d.tanggal_selesai && d.tanggal_selesai !== d.tanggal_mulai
            ? `${tanggalId(d.tanggal_mulai)} – ${tanggalId(d.tanggal_selesai)}` : tanggalId(d.tanggal_mulai);
        const labelStatus = d.status === 'dibatalkan'
            ? '<span class="badge bg-secondary">Dibatalkan</span>'
            : (d.status === 'selesai' ? '<span class="badge bg-light text-dark border">Selesai</span>' : '<span class="badge bg-success">Aktif / Terjadwal</span>');
        const cabor = (d.cabors || []).map(c => `<span class="badge bg-primary bg-opacity-10 text-primary me-1 mb-1">${lolos(c.nama)}</span>`).join('');
        // Pelatihan tidak memakai narasi medali: rekap hanya dikirim server
        // untuk kegiatan berbasis medali.
        const rekap = d.rekap_medali
            ? `<div class="d-flex gap-2 flex-wrap mt-2">
                 <span class="badge bg-warning text-dark">Emas ${d.rekap_medali.emas}</span>
                 <span class="badge bg-secondary">Perak ${d.rekap_medali.perak}</span>
                 <span class="badge text-white" style="background:#a56628">Perunggu ${d.rekap_medali.perunggu}</span>
               </div>` : '';

        isi.innerHTML = `
            <div class="mb-2">${labelStatus}
                ${d.domain ? `<span class="badge bg-info bg-opacity-10 text-info border ms-1">${lolos(d.domain)}</span>` : ''}
                ${d.jenis_event ? `<span class="badge bg-light text-dark border ms-1">${lolos(d.jenis_event)}</span>` : ''}
                ${d.disabilitas ? '<span class="badge bg-warning text-dark ms-1">Disabilitas</span>' : ''}
            </div>
            <table class="table table-sm mb-3"><tbody>
                ${baris('Tanggal', jadwal)}
                ${baris('Lokasi', d.lokasi_kegiatan)}
                ${baris('Kab/Kota', d.wilayah)}
                ${baris('Skala', d.skala)}
                ${baris('Penyelenggara', d.penyelenggara)}
                ${baris('Jumlah keikutsertaan tercatat', d.jumlah_peserta)}
            </tbody></table>
            ${cabor ? `<div class="mb-2"><div class="small text-muted mb-1">Cabang olahraga</div>${cabor}</div>` : ''}
            ${rekap ? `<div class="mb-2"><div class="small text-muted">Rekap medali</div>${rekap}</div>` : ''}
            <p class="small text-muted mb-0">Informasi umum kegiatan terpublikasi. Pengelolaan event dilakukan melalui menu Manajemen Event.</p>`;

        if (d.tautan_publik) {
            tautan.href = d.tautan_publik;
            tautan.classList.remove('d-none');
        }
    }

    document.addEventListener('DOMContentLoaded', async function () {
        await isiPilihan();

        const pesan = document.getElementById('kalenderPesan');
        const calendar = new FullCalendar.Calendar(document.getElementById('calendar'), {
            initialView: 'dayGridMonth',
            locale: 'id',
            headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,listMonth' },
            events: function (info, sukses, gagal) {
                const p = parameterFilter();
                p.set('start', info.startStr.substring(0, 10));
                p.set('end', info.endStr.substring(0, 10));
                p.set('per_page', '500');
                ambil('/api/v1/public/events?' + p.toString())
                    .then(data => {
                        pesan.classList.add('d-none');
                        sukses((data.data || []).map(e => ({
                            id: e.id,
                            title: (e.status === 'dibatalkan' ? '[Dibatalkan] ' : '') + e.nama,
                            start: e.tanggal_mulai,
                            end: e.tanggal_selesai
                                ? new Date(new Date(e.tanggal_selesai + 'T00:00:00').getTime() + 86400000).toISOString().split('T')[0]
                                : null,
                            color: warna(e),
                        })));
                    })
                    .catch(e => {
                        pesan.textContent = 'Kalender gagal dimuat. Coba muat ulang halaman.';
                        pesan.classList.remove('d-none');
                        gagal(e);
                    });
            },
            eventClick: function (info) {
                info.jsEvent.preventDefault();
                bukaDetail(info.event.id);
            },
        });
        calendar.render();

        Object.values(FILTER).forEach(id => document.getElementById(id).addEventListener('change', () => calendar.refetchEvents()));
        document.getElementById('kalenderReset').addEventListener('click', () => {
            // Reset kembali ke seluruh kegiatan terpublikasi.
            Object.values(FILTER).forEach(id => { document.getElementById(id).value = ''; });
            calendar.refetchEvents();
        });
    });
})();
</script>

<style>
#calendar { max-width: 100%; margin: 0 auto; font-family: inherit; }
.fc-event { cursor: pointer; }
</style>
@endsection
