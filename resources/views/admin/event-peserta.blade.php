@extends('layouts.admin')

@section('content')
<div class="container-fluid py-4">

    <!-- Header Event -->
    <div class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);">
        <div class="card-body p-4 text-white">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    {{-- Tanda $ di depan sebelumnya ikut tercetak sehingga badge berbunyi "$pelatihan". --}}
                    <span class="badge bg-white text-primary fw-bold me-2 px-3 py-2 rounded-pill shadow-sm mb-2">{{ ucfirst($event->jenis_event) }}</span>
                    @if ($event->jenis)
                        <span class="badge bg-white bg-opacity-25 text-white fw-semibold me-2 px-3 py-2 rounded-pill mb-2">{{ $event->jenis->nama }}</span>
                    @endif
                    <h3 class="fw-bold mb-1">{{ $event->nama }}</h3>
                    <div class="text-white-50"><i class="bi bi-geo-alt me-1"></i>{{ $event->lokasi_kegiatan ?: '-' }}</div>
                </div>
                <div>
                    <a href="{{ route('admin.dashboard') }}?page=events" class="btn btn-outline-light rounded-pill px-4">
                        <i class="bi bi-arrow-left me-2"></i>Kembali
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Kolom Utama: Tabel Peserta -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-people-fill me-2 text-primary"></i>{{ $mode->judulDaftar() }}</h5>
                    <div class="d-flex gap-2 flex-wrap">
                        @if($bolehKelola)
                        {{-- Menggantikan tombol Import. Endpoint impor berkas tetap nonaktif;
                             peserta di sini dipilih dari Data Orang yang sudah terdaftar. --}}
                        <button class="btn btn-success btn-sm px-3 rounded-pill shadow-sm" onclick="openMassalModal()">
                            <i class="bi bi-people me-1"></i>Tambah Peserta Massal
                        </button>
                        @endif
                        <button class="btn btn-outline-secondary btn-sm px-3 rounded-pill shadow-sm" onclick="exportExcel()">
                            <i class="bi bi-file-earmark-arrow-down me-1"></i>Export
                        </button>
                        @if($bolehKelola)
                        <button class="btn btn-primary btn-sm px-3 rounded-pill shadow-sm" onclick="openPesertaModal()">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Peserta
                        </button>
                        @endif
                    </div>
                </div>
                <div class="card-body p-0">
                    @unless($bolehKelola)
                    {{-- Melihat event tidak sama dengan mengelolanya. Backend
                         menolak penulisan langsung dengan aturan yang sama. --}}
                    <div class="alert alert-secondary small mx-3 mt-3 mb-0" role="status" id="bannerBacaSaja">
                        <i class="bi bi-eye me-1" aria-hidden="true"></i>
                        <strong>Baca saja.</strong> Anda dapat melihat kegiatan ini, tetapi tidak berwenang menambah,
                        mengubah, atau menghapus peserta, nomor/kategori, dan hasil. Pengelolaan dilakukan pembuat event
                        atau SuperAdmin.
                    </div>
                    @endunless
                    <div class="table-responsive p-3">
                        <table id="pesertaTable" class="table table-hover align-middle w-100">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Nama Peserta</th>
                                    @if ($mode->caborBerlaku())
                                        <th>Cabor / {{ $mode->labelPengelompokan() }}</th>
                                    @else
                                        <th>{{ $mode->labelPengelompokan() }}</th>
                                    @endif
                                    <th>{{ $mode->adalahPelatihan() ? 'Asal Wilayah' : 'Kontingen' }}</th>
                                    @if ($mode->medaliBerlaku())
                                        <th>Medali</th>
                                    @elseif ($mode->adalahKompetisi())
                                        <th>Hasil</th>
                                    @endif
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Dimuat via DataTables -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan -->
        <div class="col-lg-4">
            @if (! $mode->medaliBerlaku())
            {{-- Kegiatan tanpa medali memakai ringkasan jumlah, bukan klasemen.
                 Tidak ada statistik kelulusan/kehadiran/sertifikat karena
                 datanya memang tidak ada. --}}
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-people-fill me-2 text-primary"></i>Ringkasan Peserta</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                        <span class="text-muted">Orang unik</span>
                        <span class="fs-3 fw-bold text-primary" id="ringkasOrangUnik">–</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                        <span class="text-muted">Keikutsertaan tercatat</span>
                        <span class="fs-4 fw-bold text-dark" id="ringkasKeikutsertaan">–</span>
                    </div>
                    <div>
                        <div class="text-muted mb-2">{{ $mode->labelPengelompokan() }}</div>
                        <div id="ringkasKelompok" class="d-flex flex-wrap gap-1">
                            <span class="text-muted small">Memuat…</span>
                        </div>
                    </div>
                    <p class="text-muted small mt-3 mb-0">
                        Satu orang dapat tercatat lebih dari sekali bila mengikuti
                        {{ strtolower($mode->labelPengelompokan()) }} yang berbeda, sehingga kedua angka di atas bisa berbeda.
                    </p>
                </div>
            </div>
            @else
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-bar-chart-fill me-2 text-warning"></i>Klasemen Medali</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-borderless mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Kontingen</th>
                                    <th class="text-center" title="Emas">🥇</th>
                                    <th class="text-center" title="Perak">🥈</th>
                                    <th class="text-center" title="Perunggu">🥉</th>
                                </tr>
                            </thead>
                            <tbody id="klasemenBody">
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted">
                                        <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                                        Menghitung klasemen...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>

<!-- Modal Tambah/Edit Peserta -->
<div class="modal fade" id="pesertaModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header text-white bg-success bg-gradient">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-plus-fill me-2"></i>Form Peserta</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="pesertaForm" onsubmit="savePeserta(event)">
                <input type="hidden" id="riwayatId">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-12 position-relative">
                            <label class="form-label fw-semibold">Cari Peserta (Nama / SPORTIF ID) <span class="text-danger">*</span></label>
                            <input class="form-control form-control-lg shadow-sm" id="pesertaSearch" placeholder="Ketik nama atau SPORTIF ID..." oninput="debounceSearchOrang(this)" autocomplete="off">
                            <div class="autocomplete-results" id="pesertaResults" style="display:none; position:absolute; z-index:1000; width:95%; background:white; border:1px solid #ddd; border-radius:4px; max-height:220px; overflow-y:auto; box-shadow:0 4px 6px rgba(0,0,0,0.1);"></div>
                            <input type="hidden" id="pesertaOrangId" required>
                            <div id="pesertaSelected" class="mt-2 fw-medium text-success"></div>
                        </div>
                        @if ($mode->caborBerlaku())
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">
                                Cabang Olahraga
                                @if ($mode->adalahKompetisi())<span class="text-danger">*</span>@else<span class="text-muted small">(opsional)</span>@endif
                            </label>
                            <select class="form-select shadow-sm" id="pesertaCabor" @if($mode->adalahKompetisi()) required @endif>
                                <option value="">— {{ $mode->adalahKompetisi() ? 'Pilih Cabor' : 'Tanpa Cabor' }} —</option>
                                @foreach($event->cabors as $c)
                                <option value="{{ $c->id }}">{{ $c->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        @endif
                        <div class="{{ $mode->caborBerlaku() ? 'col-md-6' : 'col-md-12' }}">
                            <label class="form-label fw-semibold">{{ $mode->labelPengelompokan() }}</label>
                            <input class="form-control shadow-sm" id="pesertaKategori" maxlength="150" placeholder="{{ $mode->contohPengelompokan() }}">
                            @if ($mode->adalahPelatihan())
                            <div class="form-text text-muted small">Boleh dikosongkan. Satu peserta dapat didaftarkan pada subkegiatan yang berbeda.</div>
                            @endif
                        </div>
                        <div class="col-md-12">
                            <label class="form-label fw-semibold">Kontingen Asal (Kab/Kota)</label>
                            <select class="form-select shadow-sm" id="pesertaKabKota">
                                <option value="">— Opsional (Pilih Kab/Kota) —</option>
                            </select>
                            <input type="text" class="form-control shadow-sm bg-light d-none" id="kontingenHistoris" readonly>
                            <div id="kontingenHint" class="form-text text-muted small d-none">
                                <i class="bi bi-info-circle me-1"></i>Akun Anda hanya dapat mencatat kontingen wilayah sendiri.
                                Untuk koreksi kontingen wilayah lain, ajukan aduan kepada Admin Dispora Provinsi.
                            </div>
                            <div id="kontingenAduan" class="form-text text-warning small d-none">
                                <i class="bi bi-exclamation-triangle me-1"></i>Riwayat ini tercatat untuk kontingen wilayah lain dan
                                ditampilkan sebagai informasi. Nilainya tidak ikut berubah saat Anda menyimpan perubahan medali atau
                                field lain. Untuk mengoreksi kontingen, ajukan aduan kepada Admin Dispora Provinsi.
                            </div>
                        </div>
                        @if ($mode->adalahKompetisi())
                        <div class="{{ $mode->medaliBerlaku() ? 'col-md-4' : 'col-md-6' }}">
                            <label class="form-label fw-semibold">{{ $mode->medaliBerlaku() ? 'Prestasi' : 'Hasil / Pemenang' }}</label>
                            <input class="form-control shadow-sm" id="pesertaPrestasi" placeholder="Contoh: Juara 1">
                        </div>
                        @endif
                        @if ($mode->medaliBerlaku())
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Perolehan Medali</label>
                            <select class="form-select shadow-sm" id="pesertaMedali">
                                <option value="-">— Tanpa Medali —</option>
                                <option value="emas">🥇 Emas</option>
                                <option value="perak">🥈 Perak</option>
                                <option value="perunggu">🥉 Perunggu</option>
                            </select>
                        </div>
                        @endif
                        <div class="{{ $mode->adalahKompetisi() ? ($mode->medaliBerlaku() ? 'col-md-4' : 'col-md-6') : 'col-md-6' }}">
                            <label class="form-label fw-semibold">{{ $mode->adalahPelatihan() ? 'Tanggal' : 'Tanggal Tanding' }}</label>
                            <input type="date" class="form-control shadow-sm" id="pesertaTanggal">
                        </div>
                        <div class="{{ $mode->adalahKompetisi() ? 'col-12' : 'col-md-6' }}">
                            <label class="form-label fw-semibold">{{ $mode->adalahKompetisi() ? 'Catatan Rekor Waktu / Poin' : 'Catatan' }}</label>
                            <input class="form-control shadow-sm" id="pesertaWaktu" maxlength="1000" placeholder="{{ $mode->adalahKompetisi() ? 'Contoh: 10.5 Detik' : 'Opsional' }}">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm" id="btnSave">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if($bolehKelola)
<!-- Modal Tambah Peserta Massal -->
{{-- Menggantikan modal Import Excel. Peserta dipilih dari Data Orang yang sudah
     terdaftar; tidak ada pembuatan orang baru dari teks nama, dan endpoint impor
     berkas tetap nonaktif. --}}
<div class="modal fade" id="massalModal" tabindex="-1" aria-labelledby="massalModalLabel">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header text-white bg-success bg-gradient">
                <h5 class="modal-title fw-bold" id="massalModalLabel">
                    <i class="bi bi-people me-2"></i>Tambah Peserta Massal
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="massalForm" onsubmit="simpanMassal(event)">
                <div class="modal-body p-4">

                    <p class="text-muted small">
                        Atribut di bawah berlaku untuk seluruh peserta yang dipilih.
                        Hasil individu seperti {{ $mode->medaliBerlaku() ? 'medali dan prestasi' : 'hasil' }}
                        dicatat belakangan per peserta, bukan di sini.
                    </p>

                    <div class="row g-3">
                        @if ($mode->caborBerlaku())
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="massalCabor">
                                Cabang Olahraga
                                @if ($mode->adalahKompetisi())<span class="text-danger">*</span>@else<span class="text-muted small">(opsional)</span>@endif
                            </label>
                            <select class="form-select shadow-sm" id="massalCabor" @if($mode->adalahKompetisi()) required @endif>
                                <option value="">— {{ $mode->adalahKompetisi() ? 'Pilih Cabor' : 'Tanpa Cabor' }} —</option>
                                @foreach($event->cabors as $c)
                                <option value="{{ $c->id }}">{{ $c->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        @endif

                        <div class="{{ $mode->caborBerlaku() ? 'col-md-6' : 'col-md-12' }}">
                            <label class="form-label fw-semibold" for="massalKategori">{{ $mode->labelPengelompokan() }}</label>
                            <input class="form-control shadow-sm" id="massalKategori" maxlength="150"
                                   placeholder="{{ $mode->contohPengelompokan() }}">
                            <div class="form-text text-muted small">
                                Boleh dikosongkan. Orang yang sama boleh didaftarkan lagi pada
                                {{ strtolower($mode->labelPengelompokan()) }} yang berbeda.
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="massalKabKota">{{ $mode->adalahPelatihan() ? 'Asal Wilayah' : 'Kontingen' }} (Kab/Kota)</label>
                            <select class="form-select shadow-sm" id="massalKabKota">
                                <option value="">— Opsional —</option>
                            </select>
                            <div id="massalKontingenHint" class="form-text text-muted small d-none">
                                <i class="bi bi-info-circle me-1"></i>Akun Anda hanya dapat mencatat wilayah sendiri.
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="massalTanggal">Tanggal</label>
                            <input type="date" class="form-control shadow-sm" id="massalTanggal">
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="position-relative">
                        <label class="form-label fw-semibold" for="massalSearch">Cari dan pilih peserta</label>
                        <input class="form-control form-control-lg shadow-sm" id="massalSearch" autocomplete="off"
                               placeholder="Ketik nama atau SPORTIF ID..." oninput="debounceCariMassal(this)"
                               onkeydown="navigasiHasilMassal(event)" aria-describedby="massalBantuan"
                               aria-autocomplete="list" aria-expanded="false" aria-controls="massalResults" role="combobox">
                        <div id="massalBantuan" class="form-text text-muted small">
                            Minimal 2 huruf. Gunakan panah atas/bawah lalu Enter untuk memilih.
                        </div>
                        <div id="massalResults" role="listbox"
                             style="display:none; position:absolute; z-index:1080; width:100%; background:white; border:1px solid #ddd; border-radius:6px; max-height:260px; overflow-y:auto; box-shadow:0 6px 12px rgba(0,0,0,.12);"></div>
                    </div>

                    <div class="mt-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-semibold">Peserta terpilih</span>
                            <span class="badge bg-primary rounded-pill" id="massalJumlah">0</span>
                        </div>
                        <div id="massalChips" class="d-flex flex-wrap gap-2 p-3 border rounded bg-light"
                             style="min-height:64px;" aria-live="polite">
                            <span class="text-muted small">Belum ada peserta dipilih.</span>
                        </div>
                    </div>

                    <div id="massalRingkasan" class="alert alert-info mt-3 mb-0 d-none small"></div>
                    <div id="massalError" class="alert alert-danger mt-3 mb-0 d-none small" role="alert"></div>
                    <div id="massalSukses" class="alert alert-success mt-3 mb-0 d-none small" role="status"></div>
                </div>
                <div class="modal-footer bg-light">
                    <a href="/admin/orang" target="_blank" rel="noopener"
                       class="btn btn-outline-secondary rounded-pill px-4 me-auto">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Buka Data Orang
                    </a>
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm" id="btnSimpanMassal" disabled>
                        <i class="bi bi-save me-1"></i>Simpan Peserta
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@endsection

@push('scripts')
<script>
const eventId = {{ $event->id }};
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
// Mode kegiatan dihitung server (App\Support\ModeKegiatan). JavaScript tidak
// pernah menebak sendiri dari jenis_event.
const MODE = @json($mode->toArray());
// Akun kab/kota hanya boleh mencatat kontingen wilayahnya sendiri; koreksi
// kontingen wilayah lain diajukan lewat aduan ke Admin Dispora Provinsi.
const wilayahAkun = {{ auth()->user()?->kab_kota_id ? (int) auth()->user()->kab_kota_id : 'null' }};
let dt = null;
let kabKotaCache = [];
// Kontingen yang tersimpan pada riwayat yang sedang dibuka (null saat tambah).
let kontingenLama = null;

// Tiga keputusan berbeda, semuanya dihitung server dan hanya dipakai untuk
// menampilkan kontrol. Penolakan sebenarnya tetap dilakukan backend.
//  - nama peserta: selalu ditampilkan bila datanya tersedia
//  - edit/hapus riwayat: kewenangan atas peserta
//  - ajukan koreksi: termasuk data lama yang kontingennya belum terisi
// Hak kelola event dihitung server (App\Support\KewenanganEvent). Tanpanya
// seluruh kontrol tulis disembunyikan; backend tetap menolak permintaan langsung.
const BOLEH_KELOLA_EVENT = @json($bolehKelola);

function bolehKelolaRiwayat(r) {
    return !!(r && r.dapat_dikelola);
}

/**
 * Koreksi kontingen hasil aduan (Admin Dispora Provinsi). Hanya kontingen
 * yang dikirim; server menolak bila ada field lain yang berubah.
 */
async function bukaKoreksiKontingen(id) {
    const r = dt.row((idx, data) => data.id === id).data();
    if (!r) return;
    const pilihan = kabKotaCache.map(k => `<option value="${k.id}" ${Number(k.id) === Number(r.kab_kota_id) ? 'selected' : ''}>${lolosHtml(k.name)}</option>`).join('');
    const wadah = document.createElement('div');
    wadah.innerHTML = `
        <div class="modal fade" tabindex="-1" id="koreksiKontingenModal">
          <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title">Terapkan Koreksi Kontingen</h6>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
              <p class="small text-muted mb-2">Peserta: <strong>${lolosHtml(r.peserta?.nama || '-')}</strong>. Hanya kontingen yang diubah; data lain tetap.</p>
              <label class="form-label small" for="koreksiKontingenPilihan">Kontingen</label>
              <select class="form-select" id="koreksiKontingenPilihan">${pilihan}</select>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
              <button type="button" class="btn btn-primary" id="btnSimpanKoreksiKontingen">Simpan Koreksi</button>
            </div>
          </div></div>
        </div>`;
    document.body.appendChild(wadah);
    const el = wadah.querySelector('.modal');
    const modal = new bootstrap.Modal(el);
    el.addEventListener('hidden.bs.modal', () => wadah.remove());
    wadah.querySelector('#btnSimpanKoreksiKontingen').addEventListener('click', async () => {
        const res = await fetch(`/api/v1/riwayat-event/${id}`, {
            method: 'PUT',
            headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken},
            body: JSON.stringify({ kab_kota_id: Number(wadah.querySelector('#koreksiKontingenPilihan').value) })
        });
        if (res.ok) { modal.hide(); dt.ajax.reload(null, false); }
        else { let pesan = 'Gagal menyimpan koreksi'; try { pesan = (await res.json()).message || pesan; } catch (e) {} alert(pesan); }
    });
    modal.show();
}

function bolehAjukanKoreksi(r) {
    return !!(r && r.dapat_diajukan_koreksi);
}

// true bila kontingen tersimpan berasal dari wilayah lain: nilainya ditampilkan
// sebagai informasi read-only dan tidak ikut dikirim saat menyimpan.
function kontingenTerkunci() {
    return !!(wilayahAkun && kontingenLama && Number(kontingenLama) !== Number(wilayahAkun));
}

function terapkanTampilanKontingen(namaLama) {
    const sel = document.getElementById('pesertaKabKota');
    const historis = document.getElementById('kontingenHistoris');
    const hint = document.getElementById('kontingenHint');
    const aduan = document.getElementById('kontingenAduan');

    if(kontingenTerkunci()) {
        sel.classList.add('d-none');
        historis.classList.remove('d-none');
        historis.value = namaLama || 'Kontingen wilayah lain';
        hint.classList.add('d-none');
        aduan.classList.remove('d-none');
        return;
    }

    sel.classList.remove('d-none');
    historis.classList.add('d-none');
    aduan.classList.add('d-none');
    if(wilayahAkun) hint.classList.remove('d-none');
    sel.value = kontingenLama || (wilayahAkun || '');
}

document.addEventListener('DOMContentLoaded', async () => {
    // Load Kab/Kota cache for dropdown and references
    try {
        const r = await fetch('/api/v1/public/kab-kota?all', {headers:{'Accept':'application/json'}});
        kabKotaCache = await r.json();
        const sel = document.getElementById('pesertaKabKota');
        const refContainer = document.getElementById('refKabKota');
        let refHtml = '';
        kabKotaCache.forEach(k => {
            // Dropdown mengikuti kewenangan akun; pembatasan sebenarnya tetap
            // ditegakkan di server.
            if(!wilayahAkun || Number(k.id) === Number(wilayahAkun)) {
                sel.add(new Option(k.name, k.id));
            }
            refHtml += `<span class="badge bg-secondary me-1 mb-1">${k.name}</span>`;
        });
        if(wilayahAkun) {
            sel.value = wilayahAkun;
            const hint = document.getElementById('kontingenHint');
            if(hint) hint.classList.remove('d-none');
        }
        if(refContainer) refContainer.innerHTML = refHtml;
    } catch(e) {
        if(document.getElementById('refKabKota')) document.getElementById('refKabKota').innerHTML = '<span class="text-danger">Gagal memuat</span>';
    }

    // Init DataTables
    dt = $('#pesertaTable').DataTable({
        processing: true, serverSide: false, // For simplicity we fetch all and let client sort
        ajax: {
            url: `/api/v1/events/${eventId}/riwayat`,
            dataSrc: '' // Return is plain JSON array
        },
        columns: [
            { data:null, render:(d,t,r,m)=>m.row+1, width:'40px' },
            // Nama peserta tampil untuk seluruh baris pada event yang boleh
            // diakses; identitas lain (NIK/kontak) tidak dikirim server.
            { data:'peserta.nama', defaultContent:'', render:(v,t,r)=> r.peserta
                ? `<strong>${r.peserta.nama}</strong>`
                : `<span class="text-muted fst-italic">Data peserta tidak tersedia</span>` },
            // Kolom pengelompokan: cabor ikut hanya bila domainnya mengenal cabor.
            MODE.cabor_berlaku
                ? { data:'cabor.nama', render:(v,t,r)=>`<span class="badge bg-primary bg-opacity-10 text-primary">${v||'-'}</span><br><small class="text-muted">${r.kategori||'-'}</small>` }
                : { data:'kategori', render:v=> v ? `<span class="badge bg-primary bg-opacity-10 text-primary">${v}</span>` : '<span class="text-muted">-</span>' },
            { data:'kab_kota.name', defaultContent:'<span class="text-muted">-</span>' },
            ...(MODE.medali_berlaku ? [{ data:'medali', render:v=>{
                if(v==='emas') return '<span class="badge bg-warning text-dark border border-warning shadow-sm"><i class="bi bi-award-fill me-1"></i>Emas</span>';
                if(v==='perak') return '<span class="badge bg-secondary text-white shadow-sm"><i class="bi bi-award-fill me-1"></i>Perak</span>';
                if(v==='perunggu') return '<span class="badge text-white shadow-sm" style="background:#cd7f32"><i class="bi bi-award-fill me-1"></i>Perunggu</span>';
                return '<span class="text-muted">-</span>';
            }}] : (MODE.adalah_kompetisi ? [{ data:'prestasi', defaultContent:'<span class="text-muted">-</span>' }] : [])),
            { data:null, orderable:false, className:'text-end', render:(d,t,r)=>`
                ${(BOLEH_KELOLA_EVENT && bolehKelolaRiwayat(r)) ? `
                <button class="btn btn-sm btn-outline-primary" onclick="editPeserta(${r.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-outline-danger" onclick="deletePeserta(${r.id})" title="Hapus"><i class="bi bi-trash"></i></button>
                ` : ''}
                ${(!@json($isReadOnly) && r.dapat_dikoreksi_kontingen) ? `
                <button class="btn btn-sm btn-outline-secondary" onclick="bukaKoreksiKontingen(${r.id})" title="Terapkan koreksi kontingen (hasil aduan)"><i class="bi bi-arrow-left-right"></i></button>
                ` : ''}
                ${(!@json($isReadOnly) && bolehAjukanKoreksi(r)) ? `
                <a class="btn btn-sm btn-outline-warning" href="/admin/aduan?riwayat_event_id=${r.id}" title="Ajukan Koreksi Kontingen"><i class="bi bi-flag"></i></a>
                ` : ''}
                ${(@json($isReadOnly) || (!(BOLEH_KELOLA_EVENT && bolehKelolaRiwayat(r)) && !bolehAjukanKoreksi(r) && !r.dapat_dikoreksi_kontingen)) ? `<span class="text-muted small" title="Baca saja — tidak ada aksi yang tersedia untuk akun Anda"><i class="bi bi-eye"></i></span>` : ''}
            `}
        ],
        drawCallback: function() {
            const baris = this.api().rows().data().toArray();
            if (MODE.medali_berlaku) {
                rebuildKlasemen(baris);
            } else {
                rebuildRingkasan(baris);
            }
        }
    });
});

// Ringkasan untuk kegiatan tanpa medali. Jumlah keikutsertaan sengaja
// dibedakan dari jumlah orang unik: satu orang boleh tercatat pada beberapa
// subkegiatan atau nomor.
function rebuildRingkasan(data) {
    const elOrang = document.getElementById('ringkasOrangUnik');
    const elIkut = document.getElementById('ringkasKeikutsertaan');
    const elKelompok = document.getElementById('ringkasKelompok');
    if (!elOrang || !elIkut) return;

    const rows = data || [];
    const orangUnik = new Set(rows.map(r => r.orang_id).filter(v => v !== null && v !== undefined));

    elOrang.textContent = orangUnik.size;
    elIkut.textContent = rows.length;

    const kelompok = {};
    rows.forEach(r => {
        const k = (r.kategori || '').trim() || '(tanpa ' + MODE.label_pengelompokan.toLowerCase() + ')';
        kelompok[k] = (kelompok[k] || 0) + 1;
    });

    const daftar = Object.keys(kelompok).sort();
    elKelompok.innerHTML = daftar.length === 0
        ? '<span class="text-muted small">Belum ada peserta.</span>'
        : daftar.map(k => `<span class="badge bg-secondary bg-opacity-10 text-dark border">${lolosHtml(k)} <span class="fw-bold">${kelompok[k]}</span></span>`).join('');
}

function rebuildKlasemen(data) {
    const table = document.getElementById('klasemenBody');
    if(!data || data.length === 0) {
        table.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">Belum ada perolehan medali</td></tr>';
        return;
    }
    
    // Hitung medali per kab/kota (1 medali per kombinasi unik cabor + nomor pertandingan + kontingen + jenis medali)
    const summary = {}; // { 'Kota Surabaya': {e:0, p:0, b:0} }
    const terhitung = new Set();
    data.forEach(r => {
        if(!r.medali || r.medali === '-') return;
        const katNorm = (r.kategori || '').trim().replace(/\s+/g, ' ').toLowerCase();
        const kunci = (katNorm && r.kab_kota_id)
            ? `${r.event_id || 0}|${r.cabor_id || 0}|${katNorm}|${r.kab_kota_id}|${r.medali}`
            : `row:${r.id}`;
        if (terhitung.has(kunci)) return;
        terhitung.add(kunci);

        const kname = r.kab_kota?.name || 'Tanpa Kontingen';
        if(!summary[kname]) summary[kname] = {e:0, p:0, b:0};
        
        if(r.medali === 'emas') summary[kname].e++;
        else if(r.medali === 'perak') summary[kname].p++;
        else if(r.medali === 'perunggu') summary[kname].b++;
    });
    
    // Convert ke array dan sort (Emas -> Perak -> Perunggu)
    const arr = Object.keys(summary).map(k => ({name: k, ...summary[k]}));
    arr.sort((a,b) => {
        if(b.e !== a.e) return b.e - a.e;
        if(b.p !== a.p) return b.p - a.p;
        return b.b - a.b;
    });
    
    if(arr.length === 0) {
        table.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">Belum ada perolehan medali</td></tr>';
        return;
    }
    
    table.innerHTML = arr.map((x, i) => `
        <tr>
            <td class="ps-3"><span class="fw-bold me-2 ${i<3?'text-primary':''}">${i+1}.</span> <span class="fw-medium">${x.name}</span></td>
            <td class="text-center fw-bold text-dark">${x.e}</td>
            <td class="text-center fw-bold text-secondary">${x.p}</td>
            <td class="text-center fw-bold" style="color:#a56628">${x.b}</td>
        </tr>
    `).join('');
}

// ==========================
// FORM CRUD PESERTA
// ==========================
function openPesertaModal() {
    document.getElementById('pesertaForm').reset();
    document.getElementById('riwayatId').value = '';
    document.getElementById('pesertaOrangId').value = '';
    document.getElementById('pesertaSelected').innerHTML = '';
    document.getElementById('pesertaSearch').disabled = false;
    kontingenLama = null;
    terapkanTampilanKontingen(null);
    new bootstrap.Modal(document.getElementById('pesertaModal')).show();
}

async function editPeserta(id) {
    const r = dt.row((idx, data) => data.id === id).data();
    if(!r) return;
    
    document.getElementById('riwayatId').value = r.id;
    document.getElementById('pesertaOrangId').value = r.orang_id;
    document.getElementById('pesertaSearch').value = r.peserta?.nama || '';
    document.getElementById('pesertaSearch').disabled = true;
    document.getElementById('pesertaSelected').innerHTML = `<small class="text-success"><i class="bi bi-check-circle me-1"></i>Edit data untuk atlet ini</small>`;
    
    const setNilai = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
    setNilai('pesertaCabor', r.cabor_id || '');
    setNilai('pesertaKategori', r.kategori || '');
    kontingenLama = r.kab_kota_id || null;
    terapkanTampilanKontingen(r.kab_kota?.name || null);
    setNilai('pesertaPrestasi', r.prestasi || '');
    setNilai('pesertaMedali', r.medali || '-');
    setNilai('pesertaTanggal', r.tanggal || '');
    setNilai('pesertaWaktu', r.waktu || '');
    
    new bootstrap.Modal(document.getElementById('pesertaModal')).show();
}

async function savePeserta(e) {
    e.preventDefault();
    const id = document.getElementById('riwayatId').value;
    const orangId = document.getElementById('pesertaOrangId').value;
    // Field yang tidak berlaku untuk mode ini memang tidak dirender, sehingga
    // nilainya tidak pernah ikut terkirim — medali tidak pernah menyentuh
    // Pelatihan, dan cabor tidak menyentuh domain tanpa cabor.
    const nilai = (id) => document.getElementById(id)?.value ?? null;
    const payload = {
        event_id: eventId,
        kategori: nilai('pesertaKategori'),
        tanggal: nilai('pesertaTanggal'),
        waktu: nilai('pesertaWaktu'),
    };
    if (MODE.cabor_berlaku) payload.cabor_id = nilai('pesertaCabor');
    if (MODE.adalah_kompetisi) payload.prestasi = nilai('pesertaPrestasi');
    if (MODE.medali_berlaku) payload.medali = nilai('pesertaMedali');

    // Kontingen wilayah lain tidak pernah ikut dikirim: nilainya dipertahankan
    // server. Kontingen kosong pada akun kab/kota diisi wilayah akun oleh server.
    if(!kontingenTerkunci()) {
        const kontingen = document.getElementById('pesertaKabKota').value;
        if(kontingen) payload.kab_kota_id = Number(kontingen);
    }

    // Create memakai endpoint riwayat milik Orang: satu transaksi untuk seluruh
    // item, dengan pemeriksaan kepemilikan peserta, akses event, kontingen,
    // readonly, dan audit LogSistem.
    const url = id ? `/api/v1/riwayat-event/${id}` : `/api/v1/orang/${orangId}/riwayat`;
    const method = id ? 'PUT' : 'POST';
    const body = id ? payload : {items: [payload]};
    
    const btn = document.getElementById('btnSave');
    btn.disabled = true;
    btn.innerHTML = 'Menyimpan...';
    
    try {
        const res = await fetch(url, {
            method: method,
            headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken},
            body: JSON.stringify(body)
        });
        if(res.ok) {
            bootstrap.Modal.getInstance(document.getElementById('pesertaModal')).hide();
            document.getElementById('pesertaSearch').value = '';
            document.getElementById('pesertaSelected').innerHTML = '';
            dt.ajax.reload();
        } else {
            // Tampilkan alasan penolakan dari server (mis. aturan kontingen)
            // agar pengguna tahu harus mengajukan aduan koreksi.
            let pesan = 'Gagal menyimpan';
            try {
                const body = await res.json();
                pesan = body.message || pesan;
            } catch(e) { /* respons tanpa JSON */ }
            alert(pesan);
        }
    } catch(err) {
        alert('Terjadi kesalahan jaringan');
    }
    btn.disabled = false;
    btn.innerHTML = 'Simpan Data';
}

async function deletePeserta(id) {
    if(!confirm('Hapus peserta ini?')) return;
    try {
        const r=await fetch(`/api/v1/riwayat-event/${id}`,{method:'DELETE',headers:{'X-CSRF-TOKEN':csrfToken}});
        if(r.ok) { dt.ajax.reload(null, false); }
    } catch(e){}
}

// ==========================
// SEARCH ORANG AUTOCOMPLETE
// ==========================
let searchTimer;
function debounceSearchOrang(input) {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => doSearchOrang(input), 300);
}

async function doSearchOrang(input) {
    const q = input.value;
    const resEl = document.getElementById('pesertaResults');
    if(q.length < 2) { resEl.style.display = 'none'; return; }
    
    try {
        const r = await fetch(`/api/v1/cari-orang?q=${encodeURIComponent(q)}&limit=10`, {headers:{'Accept':'application/json'}});
        const res = await r.json();
        const list = res.data || [];

        // Hasil pencarian sengaja hanya memuat nama, SPORTIF ID, dan wilayah —
        // cukup untuk membedakan nama kembar tanpa memunculkan NIK atau kontak.
        if(!list.length) {
            resEl.innerHTML = `<div class="p-3 small">
                <div class="text-danger mb-2"><i class="bi bi-exclamation-triangle me-1"></i>Orang tidak ditemukan.</div>
                <div class="text-muted">Daftarkan lebih dulu melalui Data Orang.</div>
                <a href="/admin/orang" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-pill mt-2">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Buka Data Orang
                </a>
            </div>`;
        } else {
            resEl.innerHTML = list.map(o=>`
                <div class="p-2 border-bottom" style="cursor:pointer;" onclick="selectOrang(${o.id}, this)" data-nama="${lolosHtml(o.nama)}" onmouseover="this.style.background='#f8f9fa'" onmouseout="this.style.background='white'">
                    <div class="fw-bold">${lolosHtml(o.nama)}</div>
                    <div class="small text-muted">${lolosHtml(o.sportif_id||'Tanpa SPORTIF ID')} · ${lolosHtml(o.wilayah||'Wilayah tidak tercatat')}</div>
                </div>`).join('');
        }
        resEl.style.display = 'block';
    } catch(e) {}
}

window.selectOrang = function(id, el) {
    const nama = el?.dataset?.nama || '';
    document.getElementById('pesertaOrangId').value = id;
    document.getElementById('pesertaSearch').value = nama;
    document.getElementById('pesertaResults').style.display = 'none';
    document.getElementById('pesertaSelected').innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>Peserta terpilih: ${lolosHtml(nama)}`;
}

// Close autocomplete when clicking outside
document.addEventListener('click', function(e) {
    if(!e.target.closest('#pesertaSearch') && !e.target.closest('#pesertaResults')) {
        document.getElementById('pesertaResults').style.display = 'none';
    }
});

// ==========================
// EXPORT
// ==========================
function exportExcel() {
    window.location.href = `/api/v1/events/${eventId}/riwayat/export`;
}

// ==========================
// TAMBAH PESERTA MASSAL
// ==========================
// Menggantikan alur Import Excel. Peserta dipilih dari Data Orang yang sudah
// terdaftar; tidak ada orang yang dibuat dari teks nama.
let massalTerpilih = [];      // [{id, nama, sportif_id, wilayah}]
let massalTimer = null;
let massalUrutan = 0;         // penanda urutan permintaan pencarian
let massalUrutanTerakhir = 0; // urutan respons terakhir yang diterima
let massalSorot = -1;         // indeks hasil yang sedang disorot papan ketik
let massalHasil = [];
let massalSedangSimpan = false;

function openMassalModal() {
    massalTerpilih = [];
    massalHasil = [];
    massalSorot = -1;
    document.getElementById('massalForm').reset();
    document.getElementById('massalResults').style.display = 'none';
    document.getElementById('massalError').classList.add('d-none');
    document.getElementById('massalSukses').classList.add('d-none');
    document.getElementById('massalRingkasan').classList.add('d-none');

    const sel = document.getElementById('massalKabKota');
    if (sel) {
        sel.innerHTML = '<option value="">— Opsional —</option>';
        kabKotaCache.forEach(k => {
            if (!wilayahAkun || Number(k.id) === Number(wilayahAkun)) {
                sel.add(new Option(k.name, k.id));
            }
        });
        if (wilayahAkun) {
            sel.value = wilayahAkun;
            document.getElementById('massalKontingenHint').classList.remove('d-none');
        }
    }

    gambarChipMassal();
    new bootstrap.Modal(document.getElementById('massalModal')).show();
}

function gambarChipMassal() {
    const wadah = document.getElementById('massalChips');
    const jumlah = document.getElementById('massalJumlah');
    const tombol = document.getElementById('btnSimpanMassal');

    jumlah.textContent = massalTerpilih.length;
    tombol.disabled = massalSedangSimpan || massalTerpilih.length === 0;

    if (massalTerpilih.length === 0) {
        wadah.innerHTML = '<span class="text-muted small">Belum ada peserta dipilih.</span>';
        document.getElementById('massalRingkasan').classList.add('d-none');
        return;
    }

    wadah.innerHTML = massalTerpilih.map(o => `
        <span class="badge bg-white border text-dark d-inline-flex align-items-center gap-2 py-2 px-3 rounded-pill">
            <span>
                <span class="fw-semibold">${lolosHtml(o.nama)}</span>
                <span class="text-muted small ms-1">${lolosHtml(o.sportif_id || '-')}${o.wilayah ? ' · ' + lolosHtml(o.wilayah) : ''}</span>
            </span>
            <button type="button" class="btn-close btn-sm" aria-label="Hapus ${lolosHtml(o.nama)} dari pilihan"
                    onclick="hapusPilihanMassal(${o.id})"></button>
        </span>`).join('');

    const ringkas = document.getElementById('massalRingkasan');
    const kelompok = document.getElementById('massalKategori').value.trim();
    const caborEl = document.getElementById('massalCabor');
    const caborTeks = caborEl && caborEl.value ? caborEl.options[caborEl.selectedIndex].text : null;

    ringkas.innerHTML = `<i class="bi bi-info-circle me-1"></i>
        <strong>${massalTerpilih.length}</strong> orang akan ditambahkan sebagai
        <strong>${massalTerpilih.length}</strong> keikutsertaan
        ${caborTeks ? ' pada cabor <strong>' + lolosHtml(caborTeks) + '</strong>' : ''}
        ${kelompok ? ' dengan ' + MODE.label_pengelompokan.toLowerCase() + ' <strong>' + lolosHtml(kelompok) + '</strong>' : ''}.`;
    ringkas.classList.remove('d-none');
}

window.hapusPilihanMassal = function (id) {
    massalTerpilih = massalTerpilih.filter(o => Number(o.id) !== Number(id));
    gambarChipMassal();
};

function lolosHtml(teks) {
    return String(teks ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c]);
}

function debounceCariMassal(input) {
    clearTimeout(massalTimer);
    massalTimer = setTimeout(() => cariMassal(input.value), 300);
}

async function cariMassal(q) {
    const wadah = document.getElementById('massalResults');
    const kotak = document.getElementById('massalSearch');
    q = (q || '').trim();

    if (q.length < 2) {
        wadah.style.display = 'none';
        kotak.setAttribute('aria-expanded', 'false');
        return;
    }

    const urutan = ++massalUrutan;

    try {
        const r = await fetch(`/api/v1/cari-orang?q=${encodeURIComponent(q)}&limit=15`, {
            headers: { 'Accept': 'application/json' }
        });
        const res = await r.json();

        // Respons yang datang terlambat tidak boleh menimpa hasil terbaru.
        if (urutan < massalUrutanTerakhir) return;
        massalUrutanTerakhir = urutan;

        massalHasil = (res.data || []);
        massalSorot = -1;

        if (massalHasil.length === 0) {
            wadah.innerHTML = `<div class="p-3 small">
                <div class="text-danger mb-2"><i class="bi bi-exclamation-triangle me-1"></i>Tidak ada orang yang cocok.</div>
                <div class="text-muted">Peserta harus terdaftar lebih dulu di Data Orang.</div>
                <a href="/admin/orang" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-pill mt-2">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Daftarkan lewat Data Orang
                </a>
            </div>`;
        } else {
            wadah.innerHTML = massalHasil.map((o, i) => barisHasilMassal(o, i)).join('')
                + (res.lagi ? `<div class="p-2 small text-muted text-center border-top">Menampilkan ${massalHasil.length} dari ${res.total}. Persempit kata kunci.</div>` : '');
        }

        wadah.style.display = 'block';
        kotak.setAttribute('aria-expanded', 'true');
    } catch (e) {
        wadah.innerHTML = '<div class="p-3 small text-danger">Gagal memuat hasil pencarian.</div>';
        wadah.style.display = 'block';
    }
}

function barisHasilMassal(o, i) {
    const sudah = massalTerpilih.some(x => Number(x.id) === Number(o.id));
    return `<div class="p-2 border-bottom hasil-massal ${massalSorot === i ? 'bg-light' : ''}"
                 role="option" id="massal-opt-${i}" aria-selected="${massalSorot === i}"
                 style="cursor:${sudah ? 'not-allowed' : 'pointer'};opacity:${sudah ? .5 : 1}"
                 ${sudah ? '' : `onclick="pilihOrangMassal(${i})"`}>
        <div class="fw-semibold">${lolosHtml(o.nama)}${sudah ? ' <span class="badge bg-secondary ms-1">sudah dipilih</span>' : ''}</div>
        <div class="small text-muted">${lolosHtml(o.sportif_id || 'Tanpa SPORTIF ID')} · ${lolosHtml(o.wilayah || 'Wilayah tidak tercatat')}</div>
    </div>`;
}

window.pilihOrangMassal = function (i) {
    const o = massalHasil[i];
    if (!o) return;
    if (massalTerpilih.some(x => Number(x.id) === Number(o.id))) return;

    massalTerpilih.push(o);
    document.getElementById('massalSearch').value = '';
    document.getElementById('massalResults').style.display = 'none';
    document.getElementById('massalSearch').setAttribute('aria-expanded', 'false');
    document.getElementById('massalSearch').focus();
    gambarChipMassal();
};

function navigasiHasilMassal(e) {
    const wadah = document.getElementById('massalResults');
    if (wadah.style.display === 'none' || massalHasil.length === 0) return;

    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        massalSorot = e.key === 'ArrowDown'
            ? Math.min(massalSorot + 1, massalHasil.length - 1)
            : Math.max(massalSorot - 1, 0);
        wadah.innerHTML = massalHasil.map((o, i) => barisHasilMassal(o, i)).join('');
        document.getElementById(`massal-opt-${massalSorot}`)?.scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter' && massalSorot >= 0) {
        e.preventDefault();
        pilihOrangMassal(massalSorot);
    } else if (e.key === 'Escape') {
        wadah.style.display = 'none';
    }
}

async function simpanMassal(e) {
    e.preventDefault();
    if (massalSedangSimpan || massalTerpilih.length === 0) return;

    const btn = document.getElementById('btnSimpanMassal');
    const galat = document.getElementById('massalError');
    const sukses = document.getElementById('massalSukses');
    galat.classList.add('d-none');
    sukses.classList.add('d-none');

    const caborEl = document.getElementById('massalCabor');
    const payload = {
        orang_ids: massalTerpilih.map(o => Number(o.id)),
        kategori: document.getElementById('massalKategori').value || null,
        tanggal: document.getElementById('massalTanggal').value || null,
    };
    if (caborEl && caborEl.value) payload.cabor_id = Number(caborEl.value);

    const kontingen = document.getElementById('massalKabKota').value;
    if (kontingen) payload.kab_kota_id = Number(kontingen);

    massalSedangSimpan = true;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Menyimpan...';

    try {
        const r = await fetch(`/api/v1/events/${eventId}/peserta`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        });
        const res = await r.json().catch(() => ({}));

        if (r.ok) {
            sukses.textContent = res.message || 'Peserta berhasil ditambahkan.';
            sukses.classList.remove('d-none');
            massalTerpilih = [];
            gambarChipMassal();
            dt.ajax.reload(null, false);
            setTimeout(() => {
                bootstrap.Modal.getInstance(document.getElementById('massalModal'))?.hide();
            }, 1200);
        } else {
            // Pilihan dan isian sengaja dipertahankan agar bisa diperbaiki.
            let pesan = res.message || 'Gagal menyimpan peserta.';
            if (res.errors) {
                pesan = Object.values(res.errors).flat().join(' ');
            }
            galat.textContent = pesan;
            galat.classList.remove('d-none');
        }
    } catch (err) {
        galat.textContent = 'Terjadi kesalahan jaringan. Pilihan Anda tidak hilang, silakan coba simpan lagi.';
        galat.classList.remove('d-none');
    } finally {
        massalSedangSimpan = false;
        btn.innerHTML = '<i class="bi bi-save me-1"></i>Simpan Peserta';
        gambarChipMassal();
    }
}

// Tutup daftar hasil saat klik di luar.
document.addEventListener('click', function (e) {
    if (!e.target.closest('#massalSearch') && !e.target.closest('#massalResults')) {
        const wadah = document.getElementById('massalResults');
        if (wadah) {
            wadah.style.display = 'none';
            document.getElementById('massalSearch')?.setAttribute('aria-expanded', 'false');
        }
    }
});
</script>
<style>
.autocomplete-item:hover { background: #f8f9fa; }
.hasil-massal:hover { background: #f8f9fa; }
</style>
@endpush
