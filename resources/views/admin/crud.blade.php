@extends('layouts.admin')
@section('title', $pageTitle)

@section('content')
<div class="admin-card">
    <div class="card-header">
        <span><i class="bi bi-database me-2 text-primary"></i>{{ $pageTitle }}</span>
        <div class="crud-toolbar d-flex gap-2">
            {{-- Import & Export (conditional via JS) --}}
            <button class="btn-toolbar btn btn-outline-success btn-sm" id="btnImport" style="display:none" onclick="openImportModal()">
                <i class="bi bi-file-earmark-arrow-up me-1"></i><span class="btn-text">Import</span>
            </button>
            <button class="btn-toolbar btn btn-outline-info btn-sm" id="btnExport" style="display:none" onclick="openExportModal()">
                <i class="bi bi-file-earmark-arrow-down me-1"></i><span class="btn-text">Export</span>
            </button>
            @if($pageSlug === 'users')
            <button class="btn-toolbar btn btn-outline-primary btn-sm" onclick="bukaDaftarRole()">
                <i class="bi bi-shield-check me-1"></i><span class="btn-text">Daftar Role</span>
            </button>
            @endif
            @if($pageSlug !== 'log-sistem')
            <button class="btn-toolbar btn-admin-primary" id="btnTambah" onclick="openCreateModal()">
                <i class="bi bi-plus-lg"></i> <span class="btn-text">Tambah Data</span>
            </button>
            @endif
            <button class="btn-toolbar btn btn-outline-secondary" onclick="reloadTable()">
                <i class="bi bi-arrow-clockwise"></i>
            </button>
        </div>
    </div>

    @if($pageSlug === 'organisasi' && \App\Support\KewenanganModul::kelolaOrganisasiTertugas(auth()->user()))
    {{-- Role organisasi mengelola organisasi lewat penugasan eksplisit. --}}
    @php($jumlahTugas = auth()->user()->organisasiDitugaskan()->count())
    <div class="alert alert-info small mx-3 mt-3 mb-0">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        Anda dapat menambah organisasi baru dalam cakupan akun; organisasi itu otomatis ditugaskan kepada Anda.
        Mengubah atau menghapus hanya dapat dilakukan pada organisasi yang ditugaskan kepada akun Anda
        (saat ini {{ $jumlahTugas }} organisasi). Untuk penugasan organisasi lain, hubungi SuperAdmin.
    </div>
    @endif

    {{-- Filter Bar --}}
    <div class="px-3 pt-3 pb-1" id="filterBar" style="display:none">
        <div class="d-flex align-items-center mb-2">
            <i class="bi bi-funnel me-2 text-primary"></i>
            <span class="fw-semibold small text-muted">FILTER DATA</span>
            <button class="btn btn-sm btn-link text-danger ms-auto p-0" onclick="resetFilters()" title="Reset Filter">
                <i class="bi bi-x-circle me-1"></i>Reset
            </button>
        </div>
        <div class="row g-2 mb-2" id="filterFields"></div>
    </div>

    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" id="crudTable" style="width:100%">
                <thead></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════════
     MODAL UTAMA — Tambah/Edit (multi-tab untuk Orang, Prasarana, Event)
═══════════════════════════════════════════════════════ --}}
<div class="modal fade" id="formModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" id="formModalDialog" style="max-width:860px">
        <div class="modal-content">
            <div class="modal-header bg-gradient-primary text-white py-3">
                <h5 class="modal-title" id="formModalTitle">
                    <i class="bi bi-pencil-square me-2"></i>Form Data
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            {{-- Tab Nav (tampil hanya untuk halaman multi-tab) --}}
            <ul class="nav nav-tabs px-3 pt-2 border-bottom-0 bg-light" id="modalTabs" style="display:none!important"></ul>

            <form id="crudForm" enctype="multipart/form-data">
                <div class="modal-body py-3" id="formFields" style="max-height:70vh;overflow-y:auto;"></div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-admin-primary px-4" id="btnSave">
                        <i class="bi bi-check-lg me-1"></i>Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════════
     MODAL IMPORT — Guideline, Template, Upload, Progress, Results
═══════════════════════════════════════════════════════ --}}
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:680px">
        <div class="modal-content">
            <div class="modal-header bg-success bg-gradient text-white">
                <h5 class="modal-title"><i class="bi bi-file-earmark-arrow-up me-2"></i>Import Data</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                {{-- Step 1: Guidelines --}}
                <div id="importStep1">
                    <div class="alert alert-info py-2 mb-3">
                        <strong><i class="bi bi-info-circle me-1"></i>Panduan Import</strong>
                        <ol class="mb-1 mt-2 ps-3 small">
                            <li>Download template Excel terlebih dahulu</li>
                            <li>Isi data sesuai kolom yang tersedia (header jangan diubah)</li>
                            <li>Untuk kolom relasi (Jenis, Kab/Kota, dll), isi dengan <strong>nama</strong> persis sesuai data master</li>
                            <li>Klik tombol referensi di bawah untuk melihat data master</li>
                            <li>Format tanggal: <code>YYYY-MM-DD</code> atau <code>DD/MM/YYYY</code></li>
                            <li>Maksimal 5.000 baris per file. Data >500 baris diproses bertahap</li>
                        </ol>
                    </div>

                    <div class="d-flex gap-2 mb-3">
                        <button class="btn btn-success btn-sm" onclick="downloadTemplate()">
                            <i class="bi bi-download me-1"></i>Download Template
                        </button>
                    </div>

                    {{-- Reference Data Buttons (dynamic via JS) --}}
                    <div id="importRefButtons" class="mb-3" style="display:none">
                        <label class="form-label fw-semibold small text-muted">
                            <i class="bi bi-book me-1"></i>Referensi Data Master
                        </label>
                        <div class="d-flex flex-wrap gap-2" id="importRefBtnGroup"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">File Excel <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="importFile" accept=".xlsx,.xls,.csv">
                        <div class="form-text">Format: .xlsx, .xls, .csv — Maks. 10MB</div>
                    </div>
                </div>

                {{-- Step 2: Progress --}}
                <div id="importStep2" style="display:none">
                    <div class="text-center py-3">
                        <div class="spinner-border text-success mb-3" role="status"></div>
                        <h6 id="importProgressText">Memproses data...</h6>
                        <div class="progress mt-3" style="height:8px">
                            <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" id="importProgressBar" style="width:0%"></div>
                        </div>
                    </div>
                </div>

                {{-- Step 3: Results --}}
                <div id="importStep3" style="display:none">
                    <div id="importResultSummary"></div>
                    <div id="importResultDetail" style="max-height:300px;overflow-y:auto;"></div>
                </div>
            </div>
            <div class="modal-footer" id="importFooter">
                <button class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-success" id="btnDoImport" onclick="doImport()">
                    <i class="bi bi-upload me-1"></i>Upload & Proses
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════════
     MODAL EXPORT — Filter selection
═══════════════════════════════════════════════════════ --}}
<div class="modal fade" id="exportModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:520px">
        <div class="modal-content">
            <div class="modal-header bg-info bg-gradient text-white">
                <h5 class="modal-title"><i class="bi bi-file-earmark-arrow-down me-2"></i>Export Data</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">Pilih filter untuk menentukan data yang akan di-export. Kosongkan semua untuk export seluruh data.</p>
                <div id="exportFilterFields" class="row g-2"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-info text-white" onclick="doExport()">
                    <i class="bi bi-download me-1"></i>Download Excel
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════════
     MODAL REFERENSI DATA MASTER
═══════════════════════════════════════════════════════ --}}
<div class="modal fade" id="refDataModal" tabindex="-1" style="z-index:1070">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:500px">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title" id="refDataTitle"><i class="bi bi-book me-2"></i>Referensi</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <table class="table table-sm table-striped mb-0" id="refDataTable">
                    <thead class="table-dark"><tr><th style="width:60px">ID</th><th>Nama</th></tr></thead>
                    <tbody id="refDataBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Toast container --}}
<div id="toastBox" style="position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;min-width:280px"></div>
@endsection

@push('scripts')
{{-- DataTables --}}
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<style>
.tab-content-section { display:none; }
.tab-content-section.active { display:block; }
.status-row { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; margin-bottom:8px; position:relative; }
.status-row .remove-row { position:absolute; top:8px; right:8px; background:none; border:none; color:#ef4444; cursor:pointer; font-size:1.1rem; }
.foto-preview { width:80px; height:80px; object-fit:cover; border-radius:6px; border:1px solid #e2e8f0; }
.autocomplete-results { position:absolute; z-index:1060; background:#fff; border:1px solid #e2e8f0; border-radius:8px; max-height:220px; overflow-y:auto; width:100%; box-shadow:0 4px 12px rgba(0,0,0,.1); }
.autocomplete-item { padding:8px 12px; cursor:pointer; font-size:.875rem; border-bottom:1px solid #f1f5f9; }
.autocomplete-item:hover { background:#f1f9ff; }
.riwayat-row { background:#fffbf0; border:1px solid #fde68a; border-radius:8px; padding:10px 12px; margin-bottom:8px; position:relative; }
.medali-emas { background:#fbbf24; color:#000; }
.medali-perak { background:#94a3b8; color:#fff; }
.medali-perunggu { background:#b45309; color:#fff; }
</style>

<script>
const pageSlug   = '{{ $pageSlug }}';
const isReadOnly = {{ ($isReadOnly ?? false) ? 'true' : 'false' }};
const csrfToken  = document.querySelector('meta[name="csrf-token"]')?.content;
@php($cakupanAkun = \App\Support\AccessScope::untuk(auth()->user()))
// Nilai cakupan dibaca dari AccessScope, bukan langsung dari kolom akun:
// role berkewenangan lintas domain tidak boleh ikut terkunci oleh nilai sisa
// pada kolomnya.
const userKabKotaId = {{ $cakupanAkun->kabKotaId() ?? 'null' }};
const userJenisId   = {{ $cakupanAkun->jenisId() ?? 'null' }};
const userCaborId   = {{ $cakupanAkun->caborId() ?? 'null' }};

/**
 * Nilai yang mengunci sebuah field karena cakupan akun, atau null bila field
 * itu bebas. Ini kenyamanan tampilan; penolakan sesungguhnya tetap di backend.
 */
function kunciCakupan(namaField) {
    if (['domisili_id', 'lokasi_id', 'kab_kota_id', 'kabkota_id'].includes(namaField)) return userKabKotaId;
    if (namaField === 'jenis_id') return userJenisId;
    if (namaField === 'cabor_id') return userCaborId;
    return null;
}

/**
 * Mengunci select cakupan pada formulir modal.
 *
 * Select yang dikunci dibuat disabled supaya tidak dapat diganti, lalu
 * nilainya disertakan lewat input tersembunyi bernama sama: select disabled
 * tidak ikut terkirim oleh FormData, dan field yang hilang dari payload dulu
 * membuat validasi gagal dengan pesan yang membingungkan. Backend tetap
 * menolak nilai di luar cakupan walau kunci ini dilewati.
 */
function kunciFieldCakupan(root) {
    if (!root) return;
    root.querySelectorAll('select[name]').forEach(sel => {
        const nilai = kunciCakupan(sel.name);
        if (nilai === null || nilai === undefined || sel.dataset.terkunci === '1') return;

        const cocok = Array.from(sel.options).find(o => String(o.value) === String(nilai));
        if (!cocok) return;

        Array.from(sel.options).forEach(o => { if (o !== cocok) o.remove(); });
        sel.value = String(nilai);
        sel.disabled = true;
        sel.dataset.terkunci = '1';
        sel.title = 'Dikunci sesuai cakupan akun Anda';

        const tersembunyi = document.createElement('input');
        tersembunyi.type = 'hidden';
        tersembunyi.name = sel.name;
        tersembunyi.value = String(nilai);
        sel.insertAdjacentElement('afterend', tersembunyi);

        // Pilihan turunan (peran, kategori, daftar cabor) mengikuti nilai kunci.
        sel.dispatchEvent(new Event('change', { bubbles: true }));
    });
}
let dataTable    = null;
let editingId    = null;
let _isViewMode  = false;
let _prasaranaCache = null;

// ═══ KONFIGURASI HALAMAN ══════════════════════════════════
const PAGES = {

    // ── DATA ORANG ───────────────────────────────────────
    'orang': {
        api: '/api/v1/orang',
        multiTab: true,
        modalSize: '900px',
        importable: true,
        exportable: true,
        refData: [
            {label:'Kab/Kota',cache:'_kabKotaCache',nameField:'name'},
            {label:'Cabor',cache:'_caborCache',nameField:'nama'},
            {label:'Jenis',cache:'_jenisCache',nameField:'nama'},
            {label:'Peran',cache:'_peranCache',nameField:'nama'},
            {label:'Skala',cache:'_skalaCache',nameField:'nama'},
        ],
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Nama', data:'nama', render:(v,t,r)=>{ const idHtml = r.sportif_id ? `<span class="badge bg-primary bg-opacity-10 text-primary mb-1">${r.sportif_id}</span><br>` : ''; return `<strong>${v}</strong><br>${idHtml}<small class="text-muted">${r.nik||''}</small>`; } },
            { title:'Gender', data:'gender', defaultContent:'-', render:v=>v==='L'?'<span class="badge bg-primary bg-opacity-10 text-primary">L</span>':v==='P'?'<span class="badge bg-danger bg-opacity-10 text-danger">P</span>':'-' },
            { title:'Domisili', data:'domisili', defaultContent:'-', render:(v)=>v&&v.name?v.name:'-' },
            { title:'Status', data:'status_list', defaultContent:'-', render:(v,t,r)=>{
                const s = r.status_list||r.statusList||[];
                if(!s.length) return '-';
                return s.slice(0,3).map(x=>`<span class="badge bg-success bg-opacity-10 text-success me-1">${x.peran?.nama||''}</span>`).join('')+(s.length>3?'…':'');
            }},
            { title:'Aktif', data:'is_active', render:v=>`<span class="badge-status ${v?'badge-active':'badge-inactive'}">${v?'Aktif':'Non-Aktif'}</span>` },
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>actionBtns(r.id, r.deleted_at) }
        ],
        tabs: ['Data Pribadi','Status Orang','Riwayat Event'],
        filters: [
            {name:'jenis_id',label:'Jenis Domain',type:'select',cache:'_jenisCache',optionKey:'id',optionLabel:'nama',onchange:'adminFilterJenisChanged'},
            {name:'peran_id',label:'Peran',type:'select',cache:'_peranCache',optionKey:'id',optionLabel:'nama'},
            {name:'cabor_id',label:'Cabor',type:'select',cache:'_caborCache',optionKey:'id',optionLabel:'nama'},
            {name:'domisili_id',label:'Kab/Kota',type:'select',cache:'_kabKotaCache',optionKey:'id',optionLabel:'name'},
            {name:'gender',label:'Gender',type:'select',options:[{v:'L',l:'Laki-laki'},{v:'P',l:'Perempuan'}]},
        ],
    },

    // ── PRASARANA ────────────────────────────────────────
    'prasarana': {
        api: '/api/v1/prasarana',
        multiTab: true,
        modalSize: '920px',
        importable: true,
        exportable: true,
        refData: [
            {label:'Lokasi (Kab/Kota)',cache:'_kabKotaCache',nameField:'name'},
            {label:'Jenis',cache:'_jenisCache',nameField:'nama'},
        ],
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Nama', data:'nama', defaultContent:'-' },
            { title:'Kategori', data:'kategori', defaultContent:'-', render:v=>v?`<span class="badge bg-info bg-opacity-10 text-info">${v}</span>`:'-' },
            { title:'Standar', data:'standar', defaultContent:'-' },
            { title:'Lokasi', data:'lokasi', defaultContent:'-', render:(v)=>v&&v.name?v.name:'-' },
            { title:'Pengelola', data:'pengelola', defaultContent:'-', render:v=>`<span class="badge bg-${(v&&v.includes('Pemerintah'))?'primary':'warning'} bg-opacity-10 text-${(v&&v.includes('Pemerintah'))?'primary':'warning'}">${v||'-'}</span>` },
            { title:'Cabor', data:'cabors', defaultContent:'-', render:v=>{if(!v||!v.length) return '-'; return v.slice(0,2).map(c=>`<span class="badge bg-success bg-opacity-10 text-success me-1">${escHtml(c.nama)}</span>`).join('')+(v.length>2?`+${v.length-2}`:'');} },
            // Baris katalog di luar cakupan tulis akun hanya menawarkan
            // informasi umum; edit/hapus hanya pada baris `dapat_dikelola`.
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=> r.dapat_dikelola
                ? actionBtns(r.id, null, true)
                : `<div class="d-flex gap-1 align-items-center">
                     <button class="btn-action info" onclick="bukaDetailKatalogPrasarana(${r.id})" title="Lihat informasi umum"><i class="bi bi-eye-fill"></i></button>
                     <span class="badge bg-light text-muted border" title="Katalog baca saja — di luar cakupan kelola akun Anda">Katalog</span>
                   </div>` }
        ],
        // Daftar memakai katalog lintas cakupan dengan kolom eksplisit;
        // detail/ubah/hapus tetap memakai endpoint ter-scope `api`.
        listApi: '/api/v1/prasarana/katalog',
        // Penyaring katalog adalah penelusuran, bukan cakupan data: tidak
        // dikunci akun dan Reset kembali ke seluruh katalog. Hak tulis tidak
        // ikut melebar — ditentukan server per baris.
        filterKatalog: true,
        tabs: ['Info Dasar','Cabor','Fasilitas','Foto','Peta'],
        filters: [
            {name:'kelolaan',label:'Hak Kelola',type:'select',options:[{v:'1',l:'Yang dapat saya kelola'}]},
            {name:'jenis_id',label:'Domain',type:'select',cache:'_jenisCache',optionKey:'id',optionLabel:'nama',onchange:'adminFilterJenisChanged'},
            {name:'cabor_id',label:'Cabor',type:'select',cache:'_caborCache',optionKey:'id',optionLabel:'nama'},
            {name:'kategori',label:'Kategori',type:'select',options:[{v:'Stadion (Sepak bola, atletik)',l:'Stadion'},{v:'Indoor Arena / GOR (Multi-Sport seperti basket, voli, bulu tangkis)',l:'Indoor Arena/GOR'},{v:'Aquatic Center (Kolam renang, loncat indah)',l:'Aquatic Center'},{v:'Velodrome (Balap sepeda)',l:'Velodrome'},{v:'Sirkuit / Lintasan (Motor/mobil)',l:'Sirkuit'},{v:'Lapangan Terbuka / Outdoor Court',l:'Lapangan Terbuka'},{v:'Training Camp / Pusat Pelatihan',l:'Training Camp'},{v:'Gelanggang Pemuda / Youth Center',l:'Gelanggang Pemuda'},{v:'Creative Hub / Coworking Space Pemuda',l:'Creative Hub'},{v:'Bumi Perkemahan (Buper)',l:'Buper'},{v:'Pusat Pendidikan dan Pelatihan (Pusdiklat)',l:'Pusdiklat'}]},
            {name:'standar',label:'Standar',type:'select',options:[{v:'Belum di Standarisasi',l:'Belum di Standarisasi'},{v:'Regional',l:'Regional'},{v:'Nasional',l:'Nasional'},{v:'Internasional',l:'Internasional'}]},
            {name:'lokasi_id',label:'Kab/Kota',type:'select',cache:'_kabKotaCache',optionKey:'id',optionLabel:'name'},
            {name:'pengelola',label:'Pengelola',type:'select',options:[{v:'Pemerintah Kabupaten/Kota',l:'Pemerintah Kab/Kota'},{v:'Pemerintah Provinsi',l:'Pemerintah Provinsi'},{v:'Swasta',l:'Swasta'},{v:'BUMN/BUMD',l:'BUMN/BUMD'},{v:'Kepolisian',l:'Kepolisian'},{v:'Militer',l:'Militer'}]},
        ],
    },

    // ── SARANA ────────────────────────────────────────────
    'sarana': {
        api: '/api/v1/sarana',
        multiTab: true,
        tabs: ['Info Dasar', 'Spesifikasi', 'Lokasi & Status', 'Foto'],
        modalSize: '800px',
        importable: true,
        exportable: true,
        refData: [
            {label:'Jenis',cache:'_jenisCache',nameField:'nama'},
            {label:'Kab/Kota',cache:'_kabKotaCache',nameField:'name'},
        ],
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Barang', data:'nama_barang', render:(v,t,r)=>`<strong>${v}</strong><br><small class="text-muted">Kode: ${r.kode_inventaris||'-'}</small>` },
            { title:'Posisi', data:'posisi_aset', render:(v,t,r)=>`<span class="badge bg-${v==='prasarana'?'info':'secondary'}">${v==='prasarana'?'Prasarana':'Internal Dinas'}</span><br><small class="text-muted">${v==='prasarana'?(r.prasarana?.nama||'-'):(r.keterangan_lokasi||'-')}</small>` },
            { title:'Kondisi', data:'kondisi', render:v=>{const m={baik:'success',rusak_ringan:'warning',rusak_berat:'danger',butuh_perbaikan:'warning',dalam_perbaikan:'info',tidak_layak:'dark'};return `<span class="badge bg-${m[v]||'secondary'}">${v.replace('_',' ').toUpperCase()}</span>`;} },
            { title:'Status', data:'status', render:v=>`<span class="badge bg-light text-dark border">${v.toUpperCase()}</span>` },
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>actionBtns(r.id, r.deleted_at) }
        ],
        fields: [
            {name:'nama_barang',label:'Nama Barang',type:'text',required:true},
            {name:'kode_inventaris',label:'Kode Inventaris',type:'text'},
            {name:'jenis_id',label:'Domain (Jenis)',type:'select',optionsUrl:'/api/v1/jenis?all',optionKey:'id',optionLabel:'nama'},
            {name:'cabor_id',label:'Cabor',type:'select',optionsUrl:'/api/v1/cabor?all',optionKey:'id',optionLabel:'nama'},
            {name:'kondisi',label:'Kondisi',type:'select',options:[{v:'baik',l:'Baik'},{v:'rusak_ringan',l:'Rusak Ringan'},{v:'rusak_berat',l:'Rusak Berat'},{v:'butuh_perbaikan',l:'Butuh Perbaikan'},{v:'dalam_perbaikan',l:'Dalam Perbaikan'},{v:'tidak_layak',l:'Tidak Layak'}]},
            {name:'status',label:'Status',type:'select',options:[{v:'tersedia',l:'Tersedia'},{v:'dipakai',l:'Dipakai'},{v:'dipinjam',l:'Dipinjam'},{v:'dipelihara',l:'Dipelihara'},{v:'hilang',l:'Hilang'},{v:'rusak_total',l:'Rusak Total'},{v:'dijual',l:'Dijual'},{v:'dimusnahkan',l:'Dimusnahkan'}]},
            {name:'posisi_aset',label:'Posisi Aset',type:'select',options:[{v:'internal_dinas',l:'Internal Dinas'},{v:'prasarana',l:'Prasarana'}]},
            {name:'lokasi_barang',label:'Prasarana (Pilih jika posisi di prasarana)',type:'select',optionsUrl:'/api/v1/prasarana',optionKey:'id',optionLabel:'nama'},
            {name:'keterangan_lokasi',label:'Keterangan Ruangan/Gudang (Jika di dinas)',type:'text'},
            {name:'kab_kota_id',label:'Kab/Kota',type:'select',optionsUrl:'/api/v1/public/kab-kota?all',optionKey:'id',optionLabel:'name'},
            {name:'jumlah',label:'Jumlah',type:'number'},
            {name:'satuan',label:'Satuan (buah, set, dll)',type:'text'},
            {name:'tahun_pengadaan',label:'Tahun Pengadaan',type:'number'},
            {name:'sumber_dana',label:'Sumber Dana',type:'text'},
            {name:'spesifikasi',label:'Spesifikasi Lengkap',type:'textarea',rows:3},
            {name:'foto_barang',label:'Foto Barang (Gambar max 2MB)',type:'file'}
        ],
        filters: [
            {name:'jenis_id',label:'Domain',type:'select',cache:'_jenisCache',optionKey:'id',optionLabel:'nama'},
            {name:'kondisi',label:'Kondisi',type:'select',options:[{v:'baik',l:'Baik'},{v:'rusak_ringan',l:'Rusak Ringan'},{v:'rusak_berat',l:'Rusak Berat'},{v:'butuh_perbaikan',l:'Butuh Perbaikan'},{v:'dalam_perbaikan',l:'Dalam Perbaikan'},{v:'tidak_layak',l:'Tidak Layak'}]},
            {name:'status',label:'Status',type:'select',options:[{v:'tersedia',l:'Tersedia'},{v:'dipakai',l:'Dipakai'},{v:'dipinjam',l:'Dipinjam'},{v:'dipelihara',l:'Dipelihara'},{v:'hilang',l:'Hilang'},{v:'rusak_total',l:'Rusak Total'},{v:'dijual',l:'Dijual'},{v:'dimusnahkan',l:'Dimusnahkan'}]},
            {name:'posisi_aset',label:'Posisi',type:'select',options:[{v:'internal_dinas',l:'Internal Dinas'},{v:'prasarana',l:'Prasarana'}]},
        ],
    },

    // ── EVENT ────────────────────────────────────────────
    'events': {
        api: '/api/v1/events',
        multiTab: true,
        modalSize: '940px',
        importable: true,
        exportable: true,
        refData: [
            {label:'Jenis',cache:'_jenisCache',nameField:'nama'},
            {label:'Skala',cache:'_skalaCache',nameField:'nama'},
        ],
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Nama Event', data:'nama', defaultContent:'-', render:(v,t,r)=>`<strong>${v||'-'}</strong><br><small class="text-muted">${r.penyelenggara||''}</small>` },
            { title:'Jenis', data:'jenis_event', defaultContent:'-', render:v=>v?`<span class="badge bg-info bg-opacity-10 text-info">${v}</span>`:'-' },
            { title:'Domain', data:'jenis', defaultContent:'-', render:(v)=>v&&v.nama?v.nama:'-' },
            { title:'Skala', data:'skala', defaultContent:'-', render:(v)=>v&&v.nama?v.nama:'-' },
            { title:'Tanggal', data:'tanggal_mulai', defaultContent:'-', render:(v,t,r)=>{
                if (!v) return '-';
                const s=new Date(v).toLocaleDateString('id-ID',{day:'numeric',month:'short',year:'numeric'});
                const e=r.tanggal_selesai?new Date(r.tanggal_selesai).toLocaleDateString('id-ID',{day:'numeric',month:'short',year:'numeric'}):'';
                return `<span class="badge bg-light text-dark border">${s}${e?' - '+e:''}</span>`;
            }},
            { title:'Approval', data:'approval_status', defaultContent:'-', render:v=>{
                if(v==='pending') return `<span class="badge bg-warning text-dark">Pending</span>`;
                if(v==='rejected') return `<span class="badge bg-danger">Ditolak</span>`;
                return `<span class="badge bg-success">Disetujui</span>`;
            }},
            { title:'Cabor', data:'cabors', defaultContent:'-', render:v=>{if(!v||!v.length) return '-'; return v.slice(0,2).map(c=>`<span class="badge bg-success bg-opacity-10 text-success me-1">${escHtml(c.nama)}</span>`).join('')+(v.length>2?`+${v.length-2}`:'');} },
            // Melihat tidak berarti mengelola: baris tanpa `dapat_dikelola`
            // hanya menampilkan tombol lihat (server tetap menolak tulis).
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>actionBtns(r.id, r.deleted_at, r.dapat_dikelola !== false)
                + (r.dapat_dikelola === false ? '<span class="badge bg-light text-muted border ms-1" title="Anda dapat melihat event ini, tetapi tidak berwenang mengelolanya">Baca saja</span>' : '') }
        ],
        tabs: ['Info Event','Cabor Event'],
        filters: [
            {name:'kelolaan',label:'Hak Kelola',type:'select',options:[{v:'1',l:'Yang dapat saya kelola'}]},
            {name:'jenis_id',label:'Domain',type:'select',cache:'_jenisCache',optionKey:'id',optionLabel:'nama',onchange:'adminFilterJenisChanged'},
            {name:'cabor_id',label:'Cabor',type:'select',cache:'_caborCache',optionKey:'id',optionLabel:'nama',disabled:true},
            {name:'jenis_event',label:'Jenis Event',type:'select',options:[{v:'perlombaan',l:'Perlombaan'},{v:'single event',l:'Single Event'},{v:'multi event',l:'Multi Event'},{v:'pelatihan',l:'Pelatihan'}]},
            {name:'skala_id',label:'Skala',type:'select',cache:'_skalaCache',optionKey:'id',optionLabel:'nama'},
            {name:'status',label:'Status',type:'select',options:[{v:'aktif',l:'Aktif'},{v:'selesai',l:'Selesai'},{v:'dibatalkan',l:'Dibatalkan'}]},
            {name:'disabilitas',label:'Disabilitas',type:'select',options:[{v:'1',l:'Ya'},{v:'0',l:'Tidak'}]},
            {name:'kapasitas_peserta',label:'Kapasitas Peserta (Kosongkan bila tanpa batas)',type:'number'},
            {name:'dokumen_pendukung',label:'Dokumen SK/Proposal (Opsional, PDF/JPG)',type:'file'},
        ],
    },

    // ── ORGANISASI ───────────────────────────────────────
    'organisasi': {
        api: '/api/v1/organisasi',
        importable: true,
        exportable: true,
        refData: [
            {label:'Jenis',cache:'_jenisCache',nameField:'nama'},
            {label:'Skala',cache:'_skalaCache',nameField:'nama'},
            {label:'Kab/Kota',cache:'_kabKotaCache',nameField:'name'},
        ],
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Nama', data:'nama', defaultContent:'-' },
            { title:'Jenis', data:'jenis', defaultContent:'-', render:(v)=>v&&v.nama?v.nama:'-' },
            { title:'Cabor', data:'cabor', defaultContent:'-', render:(v)=>v&&v.nama?escHtml(v.nama):'—' },
            { title:'Kab/Kota', data:'kab_kota', defaultContent:'-', render:(v)=>v&&v.name?v.name:'-' },
            { title:'Status', data:'status', defaultContent:'-', render:v=>`<span class="badge-status ${v==='Aktif'?'badge-active':'badge-inactive'}">${v||'-'}</span>` },
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>actionBtns(r.id, r.deleted_at, r.boleh_kelola !== false) }
        ],
        multiTab: true,
        tabs: ['Info Dasar', 'Info Tambahan', 'Lokasi Peta'],
        filters: [
            {name:'jenis_id',label:'Jenis Domain',type:'select',cache:'_jenisCache',optionKey:'id',optionLabel:'nama',onchange:'adminFilterJenisChanged'},
            {name:'cabor_id',label:'Cabor',type:'select',cache:'_caborCache',optionKey:'id',optionLabel:'nama'},
            {name:'kab_kota_id',label:'Kab/Kota',type:'select',cache:'_kabKotaCache',optionKey:'id',optionLabel:'name'},
            {name:'status',label:'Status',type:'select',options:[{v:'Aktif',l:'Aktif'},{v:'Non-Aktif',l:'Non-Aktif'}]},
        ],
    },

    // ── SEKOLAH ──────────────────────────────────────────
    'sekolah': {
        api: '/api/v1/sekolah',
        exportable: true,
        importable: true,
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Nama Sekolah', data:'nama_sekolah', defaultContent:'-', render:(v,t,r)=>`<strong>${v}</strong><br><small class="text-muted">${r.jenis_sekolah||''} ${r.status_sekolah||''}</small>` },
            { title:'Kab/Kota', data:'kab_kota', defaultContent:'-', render:(v)=>v&&v.name?v.name:'-' },
            { title:'Jenis', data:'jenis_sekolah', defaultContent:'-', render:v=>v?`<span class="badge bg-info bg-opacity-10 text-info">${v}</span>`:'-' },
            { title:'Status', data:'status_sekolah', defaultContent:'-', render:v=>v?`<span class="badge bg-${v==='Negeri'?'primary':'warning'} bg-opacity-10 text-${v==='Negeri'?'primary':'warning'}">${v}</span>`:'-' },
            { title:'Jml Ekskul', data:'ekstrakurikuler_count', defaultContent:'0', render:v=>`<span class="badge bg-secondary">${v||0}</span>` },
            { title:'Kontak', data:'narahubung', defaultContent:'-', render:(v,t,r)=>`${v||'-'}<br><small class="text-muted">${r.telepon||'-'}</small>` },
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>`<a href="/admin/sekolah/${r.id}" class="btn btn-sm btn-info text-white me-1" title="Detail & Ekskul"><i class="bi bi-eye"></i></a>` + actionBtns(r.id, r.deleted_at) }
        ],
        fields:[
            {name:'nama_sekolah',label:'Nama Sekolah',type:'text',required:true},
            {name:'jenis_sekolah',label:'Jenis Sekolah',type:'select',options:[{v:'SMA',l:'SMA'},{v:'SMK',l:'SMK'},{v:'MA',l:'MA'},{v:'SLB',l:'SLB'}],required:true},
            {name:'status_sekolah',label:'Status Sekolah',type:'select',options:[{v:'Negeri',l:'Negeri'},{v:'Swasta',l:'Swasta'}],required:true},
            {name:'kab_kota_id',label:'Kab/Kota',type:'select',optionsUrl:'/api/v1/public/kab-kota?all',optionKey:'id',optionLabel:'name',required:true},
            {name:'narahubung',label:'Narahubung',type:'text'},
            {name:'telepon',label:'Telepon',type:'text'},
        ],
        filters: [
            {name:'kab_kota_id',label:'Kab/Kota',type:'select',cache:'_kabKotaCache',optionKey:'id',optionLabel:'name'},
            {name:'jenis_sekolah',label:'Jenis Sekolah',type:'select',options:[{v:'SMA',l:'SMA'},{v:'SMK',l:'SMK'},{v:'MA',l:'MA'},{v:'SLB',l:'SLB'}]},
            {name:'status_sekolah',label:'Status Sekolah',type:'select',options:[{v:'Negeri',l:'Negeri'},{v:'Swasta',l:'Swasta'}]},
        ],
    },

    // ── MASTER JENIS EKSTRAKURIKULER ─────────────────────
    'master-jenis-ekstrakurikuler': {
        api: '/api/v1/jenis-ekstrakurikuler',
        importable: true,
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Nama', data:'nama', defaultContent:'-' },
            { title:'Kategori', data:'kategori', defaultContent:'-', render:(v)=>{
                const b = {olahraga:'success', kepemimpinan:'primary', seni_budaya:'danger', akademik_sains:'warning', keagamaan:'info'};
                const l = {olahraga:'Olahraga', kepemimpinan:'Kepemimpinan, Bela Negara & Sosial', seni_budaya:'Seni & Budaya', akademik_sains:'Akademik & Sains', keagamaan:'Keagamaan'};
                return `<span class="badge bg-${b[v]||'secondary'} bg-opacity-10 text-${b[v]||'secondary'}">${l[v]||v}</span>`;
            }},
            { title:'Cabor Terkait', data:'cabor', defaultContent:'-', render:(v)=>v&&v.nama?v.nama:'-' },
            { title:'Keterangan', data:'keterangan', defaultContent:'-' },
            { title:'Aktif', data:'is_active', render:v=>`<span class="badge-status ${v?'badge-active':'badge-inactive'}">${v?'Aktif':'Non-Aktif'}</span>` },
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>actionBtns(r.id, r.deleted_at) }
        ],
        fields:[
            {name:'nama',label:'Nama Jenis Ekstrakurikuler',type:'text',required:true},
            {name:'kategori',label:'Kategori',type:'select',options:[
                {v:'olahraga',l:'Olahraga'},
                {v:'kepemimpinan',l:'Kepemimpinan, Bela Negara & Sosial'},
                {v:'seni_budaya',l:'Seni & Budaya'},
                {v:'akademik_sains',l:'Akademik & Sains'},
                {v:'keagamaan',l:'Keagamaan'}
            ],required:true},
            {name:'cabor_id',label:'Cabor Terkait (Opsional)',type:'select',optionsUrl:'/api/v1/cabor?all',optionKey:'id',optionLabel:'nama'},
            {name:'keterangan',label:'Keterangan',type:'textarea'},
            {name:'is_active',label:'Status Aktif',type:'select',options:[{v:'1',l:'Aktif'},{v:'0',l:'Non-Aktif'}]},
        ],
        filters: [
            {name:'kategori',label:'Kategori',type:'select',options:[
                {v:'olahraga',l:'Olahraga'},
                {v:'kepemimpinan',l:'Kepemimpinan, Bela Negara & Sosial'},
                {v:'seni_budaya',l:'Seni & Budaya'},
                {v:'akademik_sains',l:'Akademik & Sains'},
                {v:'keagamaan',l:'Keagamaan'}
            ]},
        ],
    },

    // ── INFORMASI ────────────────────────────────────────
    'informasi': {
        api: '/api/v1/informasi',
        exportable: true,
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Judul', data:'judul' },
            { title:'Status', data:'status', render:v=>`<span class="badge-status ${v==='published'?'badge-active':'badge-draft'}">${v}</span>` },
            { title:'Tanggal', data:'created_at', render:v=>new Date(v).toLocaleDateString('id-ID') },
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>actionBtns(r.id, r.deleted_at) }
        ],
        fields:[
            {name:'judul',label:'Judul',type:'text',required:true},
            {name:'isi',label:'Isi',type:'textarea',rows:6},
            {name:'status',label:'Status',type:'select',options:[{v:'draft',l:'Draft'},{v:'published',l:'Terbit'}]},
        ]
    },

    // ── PENGUMUMAN ───────────────────────────────────────
    'pengumuman': {
        api: '/api/v1/pengumuman',
        exportable: true,
        columns: [
            { title:'#', data:null, orderable:false, render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1, width:'40px' },
            { title:'Judul', data:'judul' },
            { title:'Target', data:'target', render:v=>`<span class="badge bg-info bg-opacity-10 text-info">${v}</span>` },
            { title:'Status', data:'status', render:v=>{const m={active:'badge-active',draft:'badge-draft',expired:'badge-inactive'};return `<span class="badge-status ${m[v]||''}">${v}</span>`;} },
            { title:'Pinned', data:'is_pinned', render:v=>v?'<i class="bi bi-pin-fill text-warning"></i>':'-' },
            { title:'Aksi', data:null, orderable:false, render:(d,t,r)=>actionBtns(r.id, r.deleted_at) }
        ],
        fields:[
            {name:'judul',label:'Judul',type:'text',required:true},
            {name:'isi',label:'Isi',type:'textarea',rows:4},
            {name:'status',label:'Status',type:'select',options:[{v:'draft',l:'Draft'},{v:'active',l:'Aktif'},{v:'expired',l:'Expired'}]},
            {name:'target',label:'Target',type:'select',options:[{v:'all',l:'Semua'},{v:'public',l:'Public'},{v:'admin',l:'Admin'}]},
            {name:'tampil_mulai',label:'Tampil Mulai',type:'datetime-local'},
            {name:'tampil_selesai',label:'Tampil Selesai',type:'datetime-local'},
            {name:'is_pinned',label:'Pinned',type:'select',options:[{v:'0',l:'Tidak'},{v:'1',l:'Ya'}]},
        ]
    },

    // ── MASTER DATA ──────────────────────────────────────
    'master-jenis': {
        api:'/api/v1/jenis',
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Nama Jenis',data:'nama'},
            {title:'Aksi',data:null,orderable:false,render:(d,t,r)=>actionBtns(r.id, r.deleted_at)}
        ],
        fields:[{name:'nama',label:'Nama Jenis',type:'text',required:true}]
    },
    'master-peran': {
        api:'/api/v1/peran',
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Nama Peran',data:'nama'},
            {title:'Jenis',data:'jenis.nama',defaultContent:'-'},
            {title:'Aksi',data:null,orderable:false,render:(d,t,r)=>actionBtns(r.id, r.deleted_at)}
        ],
        fields:[
            {name:'jenis_id',label:'Jenis',type:'select',optionsUrl:'/api/v1/jenis?all',optionKey:'id',optionLabel:'nama'},
            {name:'nama',label:'Nama Peran',type:'text',required:true},
        ]
    },
    'master-cabor': {
        api:'/api/v1/cabor',
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Nama Cabor',data:'nama'},
            {title:'Tipe',data:'tipe',render:v=>`<span class="badge bg-${v==='olahraga_prestasi'?'primary':'success'} bg-opacity-10 text-${v==='olahraga_prestasi'?'primary':'success'}">${v==='olahraga_prestasi'?'Prestasi':'Masyarakat'}</span>`},
            {title:'Pengprov',data:'nama_pengprov',defaultContent:'-'},
            {title:'Aksi',data:null,orderable:false,render:(d,t,r)=>actionBtns(r.id, r.deleted_at)}
        ],
        fields:[
            {name:'nama',label:'Nama Cabang Olahraga',type:'text',required:true},
            {name:'tipe',label:'Tipe',type:'select',options:[{v:'olahraga_prestasi',l:'Olahraga Prestasi (KONI)'},{v:'olahraga_masyarakat',l:'Olahraga Masyarakat (KORMI)'}]},
            {name:'nama_pengprov',label:'Nama Pengprov',type:'text'},
            {name:'keterangan',label:'Keterangan',type:'textarea'},
        ]
    },
    'master-kab-kota': {
        api:'/api/v1/kab-kota',
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Nama',data:'name'},
            {title:'Kode',data:'code'},
            {title:'Tipe',data:'type',render:v=>`<span class="badge bg-${v==='kota'?'primary':'success'} bg-opacity-10 text-${v==='kota'?'primary':'success'}">${v}</span>`},
            {title:'Aksi',data:null,orderable:false,render:(d,t,r)=>actionBtns(r.id, r.deleted_at)}
        ],
        fields:[
            {name:'name',label:'Nama',type:'text',required:true},
            {name:'code',label:'Kode BPS',type:'text',required:true},
            {name:'type',label:'Tipe',type:'select',options:[{v:'kabupaten',l:'Kabupaten'},{v:'kota',l:'Kota'}],required:true},
        ]
    },
    'master-skala': {
        api:'/api/v1/skala',
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Nama Skala',data:'nama'},
            {title:'Aksi',data:null,orderable:false,render:(d,t,r)=>actionBtns(r.id, r.deleted_at)}
        ],
        fields:[{name:'nama',label:'Nama Skala',type:'text',required:true}]
    },
    'users': {
        api:'/api/v1/users',
        exportable: true,
        multiTab: true,
        tabs: ['Informasi & Role Akses'],
        refData: [
            {label:'Jenis Domain', cache:'_jenisCache', nameField:'nama'},
            {label:'Cabor', cache:'_caborCache', nameField:'nama'},
            {label:'Kab/Kota', cache:'_kabKotaCache', nameField:'name'},
        ],
        filters: [
            // Pilihan role dibaca dari tabel `roles` lewat /api/v1/roles.
            // Daftar tetap di Blade pernah menyimpang dari basis data dan
            // membuat sebagian role tidak pernah dapat dipilih.
            {name:'role', label:'Role User', type:'select', cache:'_rolesCache', optionKey:'name', optionLabel:'name'},
            {name:'jenis_id', label:'Domain Sistem', type:'select', cache:'_jenisCache', optionKey:'id', optionLabel:'nama'},
            {name:'cabor_id', label:'Cabor / Inorga', type:'select', cache:'_caborCache', optionKey:'id', optionLabel:'nama'},
            {name:'kab_kota_id', label:'Kab/Kota', type:'select', cache:'_kabKotaCache', optionKey:'id', optionLabel:'name'},
            {name:'status', label:'Status', type:'select', options:[{v:1,l:'Aktif'},{v:0,l:'Non-Aktif'}]},
            {name:'cakupan', label:'Kelengkapan Cakupan', type:'select', options:[{v:'belum_lengkap',l:'Belum lengkap'}]},
        ],
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Akun',data:null, render:r=>`<strong>${r.name}</strong><br><small class="text-muted"><i class="bi bi-person me-1"></i>${r.username}</small>`},
            {title:'Email',data:'email'},
            {title:'Role',data:'roles',render:v=>v&&v.length?`<span class="badge bg-primary bg-opacity-10 text-primary">${v[0].name}</span>`:'-'},
            {title:'Cakupan',data:null,render:r=>{
                let info = [];
                // "Semua Bidang" berasal dari kebijakan role, bukan dari kolom
                // domain akun (yang memang dikosongkan untuk role ini).
                const kebutuhan = (_rolesCache||[]).find(x => x.name === r.roles?.[0]?.name)?.cakupan;
                if (kebutuhan && kebutuhan.jenis === 'semua' && r.roles?.[0]?.name !== 'SuperAdmin') {
                    info.push(`<span class="badge bg-info bg-opacity-10 text-info border">Semua Bidang</span>`);
                }
                if(r.jenis) info.push(`<span class="badge bg-light text-dark border">${r.jenis.nama}</span>`);
                if(r.cabor) info.push(`<span class="badge bg-light text-dark border">${r.cabor.nama}</span>`);
                if(r.kabKota) info.push(`<span class="badge bg-light text-dark border">${r.kabKota.name}</span>`);

                // Akun lama yang dimensi wajibnya belum terisi ditandai di sini.
                // Ia tidak diubah otomatis dan tidak memperoleh akses lintas
                // domain — hanya perlu dilengkapi SuperAdmin.
                if (r.cakupan_lengkap === false) {
                    const alasan = (r.cakupan_kekurangan || []).join(' ');
                    info.push(`<span class="badge bg-warning text-dark" title="${escAttr(alasan)}"><i class="bi bi-exclamation-triangle me-1"></i>Perlu dilengkapi</span>`);
                }

                return info.length ? info.join(' ') : '<span class="text-muted small">Provinsi (Semua)</span>';
            }},
            {title:'Status',data:'is_active',render:v=>`<span class="badge-status ${v?'badge-active':'badge-inactive'}">${v?'Aktif':'Non-Aktif'}</span>`},
            {title:'Aksi',data:null,orderable:false,render:(d,t,r)=>actionBtns(r.id, r.deleted_at)}
        ]
    },
    'log-sistem': {
        api:'/api/v1/log-sistem',
        readOnly:true,
        exportable: true,
        filters:[
            {name:'date_from', label:'Dari Tanggal', type:'date'},
            {name:'date_to', label:'Sampai Tanggal', type:'date'},
            {name:'action', label:'Aksi', type:'select', options:[
                {id:'CREATE',nama:'CREATE'},
                {id:'UPDATE',nama:'UPDATE'},
                {id:'DELETE',nama:'DELETE'},
                {id:'RESTORE',nama:'RESTORE'},
                {id:'IMPORT',nama:'IMPORT'},
                {id:'EXPORT',nama:'EXPORT'},
                {id:'LOGIN',nama:'LOGIN'},
                {id:'LOGOUT',nama:'LOGOUT'}
            ]},
            {name:'module', label:'Modul', type:'select', options:[
                {id:'Auth',nama:'Auth'},
                {id:'Cabor',nama:'Cabor'},
                {id:'User',nama:'User'},
                {id:'Orang',nama:'Orang'},
                {id:'Operator',nama:'Operator'},
                {id:'Organisasi',nama:'Organisasi'},
                {id:'Event',nama:'Event'},
                {id:'Prasarana',nama:'Prasarana'},
                {id:'Sarana',nama:'Sarana'},
                {id:'Sekolah',nama:'Sekolah'},
                {id:'EkstrakurikulerSekolah',nama:'Ekstrakurikuler'},
                {id:'Informasi',nama:'Informasi'},
                {id:'Pengumuman',nama:'Pengumuman'},
                {id:'Dashboard',nama:'Dashboard'}
            ]},
            {name:'user', label:'Nama User', type:'text'}
        ],
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Waktu',data:'created_at',render:v=>new Date(v).toLocaleString('id-ID')},
            {title:'User',data:'user_name'},
            {title:'IP Address',data:'ip_address',defaultContent:'-'},
            {title:'Aksi',data:'action',render:v=>`<span class="badge bg-${v==='CREATE'?'success':v==='UPDATE'?'warning':'danger'} bg-opacity-10 text-${v==='CREATE'?'success':v==='UPDATE'?'warning':'danger'}">${v}</span>`},
            {title:'Modul',data:'module'},
            {title:'Deskripsi',data:'description',defaultContent:'-'},
        ],
        fields:[]
    },
    'operators': {
        api:'/api/v1/operators',
        exportable: true,
        importable: true,
        multiTab: true,
        tabs: ['Data Operator'],
        modalSize: '860px',
        refData: [
            {label:'Skala',cache:'_skalaCache',nameField:'nama'},
            {label:'Cabor',cache:'_caborCache',nameField:'nama'},
            {label:'Kab/Kota',cache:'_kabKotaCache',nameField:'name'},
        ],
        filters: [
            {name:'skala_id',label:'Skala',type:'select',cache:'_skalaCache',optionKey:'id',optionLabel:'nama'},
            {name:'kabkota_id',label:'Kab/Kota',type:'select',cache:'_kabKotaCache',optionKey:'id',optionLabel:'name'},
            {name:'cabor_id',label:'Cabor',type:'select',cache:'_caborCache',optionKey:'id',optionLabel:'nama'},
        ],
        columns:[
            {title:'#',data:null,orderable:false,render:(d,t,r,m)=>m.row+m.settings._iDisplayStart+1,width:'40px'},
            {title:'Operator',data:null, render:r=>`<strong>${r.nama}</strong><br><small class="text-muted"><i class="bi bi-credit-card me-1"></i>${r.nik}</small>`},
            {title:'Jabatan',data:'jabatan',defaultContent:'-'},
            {title:'Role',data:'role',render:v=>v?`<span class="badge bg-primary bg-opacity-10 text-primary">${v.name}</span>`:'-'},
            {title:'Skala',data:'skala',render:v=>v?`<span class="badge bg-info bg-opacity-10 text-info">${v.nama}</span>`:'-'},
            {title:'Kab/Kota',data:'kab_kota',render:v=>v?v.name:'-'},
            {title:'No Telp',data:'no_telp',defaultContent:'-'},
            {title:'Aksi',data:null,orderable:false,render:(d,t,r)=>actionBtns(r.id, r.deleted_at)}
        ]
    },
};

// ═══ CACHE & STATE ════════════════════════════════════════
var _jenisCache=null, _peranCache=null, _caborCache=null, _kabKotaCache=null, _skalaCache=null, _eventsCache=null;
// Daftar role beserta kebutuhan cakupannya (wajib/opsional/tidak dipakai),
// sumbernya tabel `roles` pada basis data.
var _rolesCache=[];
let leafletMap=null, leafletMarker=null;

// ═══ TOAST ════════════════════════════════════════════════
function toast(icon, msg) {
    const id='t'+Date.now();
    const color={'success':'#22c55e','error':'#ef4444','info':'#3b82f6'}[icon]||'#64748b';
    const ico={'success':'check-circle-fill','error':'x-circle-fill','info':'info-circle-fill'}[icon]||'bell';
    document.getElementById('toastBox').insertAdjacentHTML('beforeend',`
        <div id="${id}" style="background:#fff;border-left:4px solid ${color};border-radius:8px;padding:12px 16px;margin-top:8px;box-shadow:0 4px 12px rgba(0,0,0,.15);display:flex;align-items:center;gap:10px">
            <i class="bi bi-${ico}" style="color:${color};font-size:1.2rem"></i>
            <span style="font-size:.875rem">${msg}</span>
        </div>`);
    setTimeout(()=>document.getElementById(id)?.remove(), 3500);
}

// ═══ ACTION BUTTONS ═══════════════════════════════════════
// `bolehKelola` false: hanya tombol lihat. Server tetap menolak tindakan
// yang tidak berhak walau tombolnya dipaksa muncul.
function actionBtns(id, deletedAt = null, bolehKelola = true) {
    if (deletedAt) {
        return `<div class="d-flex align-items-center gap-2">
            <span class="badge bg-danger" style="font-size:0.7rem; padding:4px 6px;">Terhapus</span>
            <button class="btn-action info" onclick="viewRow(${id})" title="Lihat Detail"><i class="bi bi-eye-fill"></i></button>
            <button class="btn-action success" onclick="restoreData(${id})" title="Kembalikan Data"><i class="bi bi-arrow-counterclockwise"></i></button>
        </div>`;
    }
    if (PAGES[pageSlug]?.readOnly || isReadOnly || !bolehKelola) {
        return `<div class="d-flex gap-1">
            <button class="btn-action info" onclick="viewRow(${id})" title="Lihat Detail"><i class="bi bi-eye-fill"></i></button>
        </div>`;
    }
    // Halaman User & Role menambahkan dua tindakan dukungan akun. Tombolnya
    // hanya jalan pintas: kewenangannya tetap diperiksa server (role SuperAdmin
    // pada route dan di dalam controller, ditambah autentikasi ulang).
    const tindakanAkun = pageSlug === 'users'
        ? `<button class="btn-action warning" onclick="resetMfaAkun(${id})" title="Reset MFA"><i class="bi bi-shield-lock"></i></button>
           <button class="btn-action warning" onclick="resetPasswordAkun(${id})" title="Reset Password"><i class="bi bi-key"></i></button>`
        : '';

    return `<div class="d-flex gap-1">
        <button class="btn-action info" onclick="viewRow(${id})" title="Lihat Detail"><i class="bi bi-eye-fill"></i></button>
        <button class="btn-action" onclick="editRow(${id})" title="Edit"><i class="bi bi-pencil-fill"></i></button>
        ${tindakanAkun}
        <button class="btn-action danger" onclick="deleteRow(${id})" title="Hapus"><i class="bi bi-trash-fill"></i></button>
    </div>`;
}

async function restoreData(id) {
    const result = await Swal.fire({
        title: 'Kembalikan Data?',
        text: "Data yang terhapus akan diaktifkan kembali.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#22c55e',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Kembalikan!'
    });
    
    if (result.isConfirmed) {
        try {
            const apiBase = PAGES[pageSlug].api;
            // Endpoint restore kita ada di /api/v1/{model}/{id}/restore
            // Kita bisa mengekstrak model dari apiBase, misalnya '/api/v1/orang' -> 'orang'
            const modelName = apiBase.split('/').pop();
            const res = await fetch(`/api/v1/${modelName}/${id}/restore`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            });
            const text = await res.text();
            let data;
            try { data = JSON.parse(text); } catch (e) {
                if(!res.ok) throw new Error(text || res.statusText);
                throw new Error("Invalid JSON response");
            }
            if(!res.ok) throw new Error(data.message || res.statusText);
            
            showToast('Data berhasil dikembalikan', 'success');
            if(dataTable) dataTable.ajax.reload(null, false);
        } catch (e) {
            Swal.fire('Error', e.message || 'Gagal mengembalikan data', 'error');
        }
    }
}

// ═══ INIT DATATABLE ═══════════════════════════════════════
document.addEventListener('DOMContentLoaded', async () => {
    const cfg = PAGES[pageSlug];
    if (!cfg) return;
    
    if (cfg.readOnly || isReadOnly) {
        document.getElementById('btnTambah')?.remove();
        document.getElementById('btnImport')?.remove();
    } else {
        if (cfg.importable) document.getElementById('btnImport').style.display = '';
    }

    if (cfg.exportable) document.getElementById('btnExport').style.display = '';

    // Start loading caches AND init DataTable in parallel
    const cachePromise = loadCaches();

    // ── Server-side DataTable (fast, handles large datasets) ──
    dataTable = $('#crudTable').DataTable({
        serverSide: true,
        ajax: function(dtParams, callback, settings) {
            const page = Math.floor(dtParams.start / dtParams.length) + 1;
            const params = new URLSearchParams({ page, per_page: dtParams.length });
            const searchInput = document.getElementById('filter_search');
            if (searchInput && searchInput.value) {
                params.set('search', searchInput.value);
            } else if (dtParams.search?.value) {
                params.set('search', dtParams.search.value);
            }
            // Attach filter params
            if (cfg.filters) {
                cfg.filters.forEach(f => {
                    const el = document.getElementById(`filter_${f.name}`);
                    if (el && el.value) params.set(f.name, el.value);
                });
            }
            fetch(`${cfg.listApi || cfg.api}?${params}`, {
                headers: {'Accept':'application/json','X-CSRF-TOKEN':csrfToken}
            })
            .then(async r => {
                // Penyaring tidak valid ditolak server (422) — tampilkan kosong
                // beserta pesannya, jangan pernah menganggapnya "semua data".
                const json = await r.json().catch(() => ({}));
                if (!r.ok) {
                    toast('error', json.message || 'Data gagal dimuat');
                    return { data: [], total: 0 };
                }
                return json;
            })
            .then(json => {
                callback({
                    draw: dtParams.draw,
                    recordsTotal: json.total ?? (json.data||json).length,
                    recordsFiltered: json.total ?? (json.data||json).length,
                    data: json.data || json
                });
            })
            .catch(() => callback({draw: dtParams.draw, recordsTotal:0, recordsFiltered:0, data:[]}));
        },
        columns: cfg.columns,
        processing: true,
        pageLength: 15,
        language: {
            search:'Cari:', lengthMenu:'Tampilkan _MENU_ data', info:'_START_-_END_ dari _TOTAL_',
            emptyTable:'Belum ada data', zeroRecords:'Data tidak ditemukan',
            processing: '<div class="d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm text-primary"></span> Memuat data...</div>',
            paginate:{first:'«',last:'»',next:'›',previous:'‹'}
        },
        order: [[1,'asc']],
        dom: 'lrtip',
    });

    // Once caches are ready, build the filter bar
    await cachePromise;
    if (cfg.filters && cfg.filters.length) {
        buildFilterBar(cfg.filters);
        document.getElementById('filterBar').style.display = 'block';
    }
});

function reloadTable() { if(dataTable) dataTable.ajax.reload(); }

// ═══ PRE-CACHE MASTER DATA ════════════════════════════════
async function loadCaches() {
    const fetcher = url => fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(r=>r.json()).then(j=>j.data||j).catch(()=>[]);
    // Load ALL caches in a single parallel batch
    const promises = [
        fetcher('/api/v1/jenis?all'),
        fetcher('/api/v1/peran?all'),
        fetcher('/api/v1/cabor?all'),
        fetcher('/api/v1/public/kab-kota?all'),
        fetcher('/api/v1/skala?all'),
    ];
    // Halaman User & Role membutuhkan daftar role beserta metadata cakupannya.
    const rolesPromise = (pageSlug === 'users' || pageSlug === 'operators')
        ? fetcher('/api/v1/roles')
        : Promise.resolve([]);

    // Dropdown Riwayat Event pada Data Orang hanya menawarkan event yang BOLEH
    // DIKELOLA akun (bukan seluruh event yang dapat dilihat). Backend tetap
    // menolak event lain walau pilihan ini dimanipulasi.
    if (pageSlug === 'orang') {
        promises.push(fetcher('/api/v1/events/dapat-dikelola'));
    } else if (pageSlug === 'sarana') {
        promises.push(fetcher('/api/v1/prasarana?all'));
    }
    const results = await Promise.all(promises);
    [_jenisCache, _peranCache, _caborCache, _kabKotaCache, _skalaCache] = results;
    _rolesCache = await rolesPromise;
    if (pageSlug === 'orang' && Array.isArray(results[5])) {
        _eventsCache = results[5];
    } else if (pageSlug === 'sarana' && results[5]) {
        _prasaranaCache = results[5];
    }
}

/**
 * Kunci cakupan untuk PENYARING halaman ini. Halaman katalog (penelusuran
 * informasi umum lintas cakupan) tidak mengunci penyaringnya; halaman data
 * operasional mengunci dimensi cakupan akun.
 */
function kunciFilter(namaField) {
    if (PAGES[pageSlug]?.filterKatalog) return null;
    return kunciCakupan(namaField);
}

/**
 * Reset hanya menghapus penyaring TAMBAHAN pengguna. Cakupan akun tidak
 * pernah berasal dari penyaring ini — server menerapkannya pada setiap
 * permintaan — sehingga dimensi yang terkunci tetap ditampilkan sesuai akun.
 */
function resetFilters() {
    const cfg = PAGES[pageSlug];
    if (cfg.filters) {
        cfg.filters.forEach(f => {
            const el = document.getElementById(`filter_${f.name}`);
            if (el) {
                // Field yang terkunci cakupan akun tidak ikut dikosongkan:
                // mengosongkannya hanya membuat penyaring berbohong, sebab
                // backend tetap menyaring pada nilai yang sama.
                const nilaiKunci = kunciFilter(f.name);
                if (nilaiKunci !== null && nilaiKunci !== undefined) return;

                el.value = '';
                if (f.disabled) {
                    el.disabled = true;
                    el.innerHTML = '<option value="">Pilih Domain Dulu</option>';
                }
            }
        });
    }
    if (document.getElementById('filter_search')) document.getElementById('filter_search').value = '';

    // Pilihan turunan (peran, cabor) dibangun ulang dari domain yang berlaku
    // setelah reset — domain akun bila terkunci — lalu kunci cabor dipasang
    // kembali. Tanpa ini daftar cabor tertinggal dari pilihan domain lama.
    const jenisFilter = document.getElementById('filter_jenis_id');
    const cfgJenis = (cfg.filters || []).find(f => f.name === 'jenis_id');
    if (jenisFilter && cfgJenis?.onchange && typeof window[cfgJenis.onchange] === 'function') {
        window[cfgJenis.onchange](jenisFilter);
    } else {
        kunciFilterCabor();
    }
    applyAdminFilter();
}

// ═══ CASCADING FILTERS ════════════════════════════════════
function adminFilterJenisChanged(sel) {
    const jenisId = sel.value;
    
    // For Orang: Peran & Cabor
    const peranEl = document.getElementById('filter_peran_id');
    if (peranEl) {
        if (!jenisId) {
            peranEl.disabled = false;
            peranEl.innerHTML = '<option value="">Semua Peran</option>' + 
                (_peranCache||[]).map(p=>`<option value="${p.id}">${p.nama}</option>`).join('');
        } else {
            peranEl.disabled = false;
            peranEl.innerHTML = '<option value="">Semua</option>' + 
                (_peranCache||[]).filter(p=>p.jenis_id==jenisId).map(p=>`<option value="${p.id}">${p.nama}</option>`).join('');
        }
    }

    // For Orang, Prasarana, Event: Cabor
    const caborEl = document.getElementById('filter_cabor_id');
    if (caborEl) {
        if (!jenisId) {
            caborEl.disabled = false;
            caborEl.innerHTML = '<option value="">Semua Cabor</option>' + 
                (_caborCache||[]).map(c=>`<option value="${c.id}">${c.nama}</option>`).join('');
        } else {
            const id = parseInt(jenisId);
            const tipe = id===1?'olahraga_prestasi':id===2?'olahraga_masyarakat':null;
            caborEl.disabled = false;
            
            if (id===3 || id===4) {
                caborEl.innerHTML = '<option value="">Tidak tersedia</option>';
                caborEl.disabled = true;
            } else if (tipe) {
                caborEl.innerHTML = '<option value="">Semua</option>' + 
                    (_caborCache||[]).filter(c=>c.tipe===tipe).map(c=>`<option value="${c.id}">${c.nama}</option>`).join('');
            } else {
                caborEl.innerHTML = '<option value="">Semua</option>' +
                    (_caborCache||[]).map(c=>`<option value="${c.id}">${c.nama}</option>`).join('');
            }
        }
    }

    kunciFilterCabor();
}

// ═══ FILTER BAR ═══════════════════════════════════════════
function buildFilterBar(filters) {
    const container = document.getElementById('filterFields');
    let html = '';

    filters.forEach(f => {
        let input = '';
        if (f.type === 'select') {
            let opts = `<option value="">Semua</option>`;
            const nilaiKunci = kunciFilter(f.name);
            const isLocked = nilaiKunci !== null && nilaiKunci !== undefined;

            if (f.options) {
                f.options.forEach(o => opts += `<option value="${o.v || o.id || ''}">${o.l || o.nama || o.name || ''}</option>`);
            } else if (f.cache) {
                const cacheData = window[f.cache] || eval(f.cache) || [];
                cacheData.forEach(o => {
                    let val = o[f.optionKey];
                    if (isLocked && val != nilaiKunci) return;
                    opts += `<option value="${val}" ${isLocked ? 'selected' : ''}>${o[f.optionLabel]}</option>`;
                });
            }

            if (isLocked) {
                opts = opts.replace('<option value="">Semua</option>', '');
            }

            if (isLocked) {
                // Pilihan "Semua" dihapus supaya penyaring tidak menjanjikan
                // cakupan yang memang tidak dimiliki akun ini.
                opts = opts.replace('<option value="">Semua</option>', '');
            }

            const onChangeAttr = f.onchange ? `onchange="${f.onchange}(this); applyAdminFilter()"` : `onchange="applyAdminFilter()"`;
            const disabledAttr = (f.disabled || isLocked) ? `disabled` : ``;
            input = `<select class="form-select form-select-sm" id="filter_${f.name}" ${onChangeAttr} ${disabledAttr}>${opts}</select>`;
        } else if (f.type === 'date') {
            input = `<input type="date" class="form-control form-control-sm" id="filter_${f.name}" onchange="applyAdminFilter()">`;
        } else if (f.type === 'text') {
            input = `<input type="text" class="form-control form-control-sm" id="filter_${f.name}" placeholder="Cari..." onkeyup="if(event.key === 'Enter') applyAdminFilter()">`;
        }
        html += `
        <div class="col-md-3 col-sm-6">
            <label class="form-label small text-muted mb-1">${f.label}</label>
            ${input}
        </div>`;
    });

    // Always add search box
    html += `
    <div class="col-md-3 col-sm-6">
        <label class="form-label small text-muted mb-1">Pencarian</label>
        <input type="text" class="form-control form-control-sm" id="filter_search" placeholder="Cari nama..." oninput="debounceAdminFilter()">
    </div>`;

    container.innerHTML = html;

    // Domain yang terkunci tetap harus mempersempit pilihan turunannya
    // (peran dan cabor milik domain itu saja), sama seperti bila dipilih.
    const jenisFilter = document.getElementById('filter_jenis_id');
    if (jenisFilter && kunciFilter('jenis_id') !== null && typeof window[filters.find(f => f.name === 'jenis_id')?.onchange] === 'function') {
        window[filters.find(f => f.name === 'jenis_id').onchange](jenisFilter);
    }
    kunciFilterCabor();
}

/**
 * Filter cabor untuk akun bercabor: hanya cabor akun, tidak dapat diganti.
 * Dipanggil ulang setiap kali daftar cabor dibangun ulang oleh penyaring
 * domain, supaya kuncinya tidak lepas. Halaman katalog tidak dikunci.
 */
function kunciFilterCabor() {
    const caborEl = document.getElementById('filter_cabor_id');
    if (!caborEl || kunciFilter('cabor_id') === null) return;
    const cabor = (_caborCache || []).find(c => c.id == userCaborId);
    caborEl.innerHTML = cabor ? `<option value="${cabor.id}" selected>${escHtml(cabor.nama)}</option>` : '';
    caborEl.disabled = true;
}

let _filterTimer = null;
function debounceAdminFilter() {
    clearTimeout(_filterTimer);
    _filterTimer = setTimeout(applyAdminFilter, 400);
}

function applyAdminFilter() {
    if (dataTable) dataTable.ajax.reload();
}



// ═══ OPEN CREATE MODAL ════════════════════════════════════
async function openCreateModal() {
    editingId = null;
    const cfg = PAGES[pageSlug];
    const header = document.querySelector('#formModal .modal-header');
    header.className = 'modal-header text-white bg-primary bg-gradient';
    document.getElementById('formModalTitle').innerHTML = '<i class="bi bi-plus-circle me-2"></i>Tambah Data';
    document.getElementById('formModalDialog').style.maxWidth = cfg.modalSize || '700px';

    if (cfg.multiTab) {
        await buildTabModal(null);
    } else {
        await buildFormFields(null);
    }
    new bootstrap.Modal(document.getElementById('formModal')).show();
}

// ═══ EDIT ROW ═════════════════════════════════════════════
async function editRow(id) {
    const cfg = PAGES[pageSlug];
    editingId = id;
    const header = document.querySelector('#formModal .modal-header');
    header.className = 'modal-header text-white bg-warning bg-gradient';
    document.getElementById('formModalTitle').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Edit Data';
    document.getElementById('formModalDialog').style.maxWidth = cfg.modalSize || '700px';

    try {
        const resp = await fetch(`${cfg.api}/${id}`, {headers:{'Accept':'application/json'}});
        if (!resp.ok) throw new Error('gagal');
        const data = await resp.json();
        // Event yang hanya boleh dilihat dibuka dalam mode lihat, bukan
        // formulir. Server tetap menolak penyimpanan dari akun ini.
        if (pageSlug === 'events' && data.dapat_dikelola === false) {
            return viewRow(id);
        }
        if (cfg.multiTab) {
            await buildTabModal(data);
        } else {
            await buildFormFields(data);
        }
        new bootstrap.Modal(document.getElementById('formModal')).show();
    } catch(e) { toast('error','Gagal memuat data'); }
}

// ═══ DELETE ═══════════════════════════════════════════════
function deleteRow(id) {
    Swal.fire({
        title:'Hapus data ini?', text:'Tindakan ini tidak dapat dibatalkan!',
        icon:'warning', showCancelButton:true,
        confirmButtonColor:'#ef4444', cancelButtonText:'Batal', confirmButtonText:'Ya, Hapus!'
    }).then(async res => {
        if (!res.isConfirmed) return;
        const cfg = PAGES[pageSlug];
        const r = await fetch(`${cfg.api}/${id}`, {method:'DELETE',headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}});
        if (r.ok) { toast('success','Data berhasil dihapus'); reloadTable(); }
        else toast('error','Gagal menghapus data');
    });
}

// ═══ BUILD FORM FIELDS (simple) ═══════════════════════════
async function buildFormFields(data) {
    const cfg = PAGES[pageSlug];
    const container = document.getElementById('formFields');
    document.getElementById('modalTabs').style.setProperty('display','none','important');
    container.innerHTML = '';

    const row = document.createElement('div');
    row.className = 'row g-3';

    for (const f of (cfg.fields||[])) {
        const col = document.createElement('div');
        col.className = f.type==='textarea' ? 'col-12' : 'col-md-6';
        const val = data ? (data[f.name] ?? '') : '';
        let input = '';

        if (f.type === 'select') {
            let opts = '<option value="">— Pilih —</option>';
            const nilaiKunci = kunciCakupan(f.name);
            const isLocked = nilaiKunci !== null && nilaiKunci !== undefined;

            const list = f.options || (f.optionsUrl ? await fetch(f.optionsUrl).then(r=>r.json()).then(j=>j.data||j).catch(()=>[]) : []);
            list.forEach(o => {
                const v = f.options ? o.v : o[f.optionKey];
                const l = f.options ? o.l : o[f.optionLabel];
                if (isLocked && v != nilaiKunci) return;

                let isSelected = String(val)===String(v) || (isLocked && v == nilaiKunci);
                opts += `<option value="${v}" ${isSelected?'selected':''}>${l}</option>`;
            });

            if (isLocked) {
                opts = opts.replace('<option value="">— Pilih —</option>', '');
            }

            // Select yang terkunci cakupan tetap membawa nilainya lewat input
            // tersembunyi; select disabled tidak ikut terkirim.
            input = `<select class="form-select" name="${f.name}" id="f_${f.name}" ${f.required?'required':''} ${(f.disabled || isLocked)?'disabled':''}>${opts}</select>`
                + (isLocked ? `<input type="hidden" name="${f.name}" value="${escAttr(nilaiKunci)}">` : '');
        } else if (f.type==='textarea') {
            input = `<textarea class="form-control" name="${f.name}" id="f_${f.name}" rows="${f.rows||3}" ${f.required?'required':''}>${val}</textarea>`;
        } else {
            input = `<input type="${f.type}" class="form-control" name="${f.name}" id="f_${f.name}" value="${val}" ${f.required?'required':''} ${f.placeholder?`placeholder="${f.placeholder}"`:''}">`;
        }
        col.innerHTML = `<label class="form-label">${f.label}${f.required?'<span class="text-danger ms-1">*</span>':''}</label>${input}`;
        row.appendChild(col);
    }
    container.appendChild(row);
}

// ═══ BUILD TAB MODAL ══════════════════════════════════════
async function buildTabModal(data) {
    const cfg = PAGES[pageSlug];
    const tabs = cfg.tabs;
    const tabsEl = document.getElementById('modalTabs');
    const body   = document.getElementById('formFields');

    tabsEl.style.removeProperty('display');
    tabsEl.innerHTML = tabs.map((t,i)=>`
        <li class="nav-item">
            <button class="nav-link ${i===0?'active':''}" onclick="switchTab(${i})" data-tab="${i}" type="button">${t}</button>
        </li>`).join('');

    body.innerHTML = tabs.map((t,i)=>
        `<div class="tab-content-section ${i===0?'active':''}" id="tabSection_${i}"></div>`
    ).join('');

    if (pageSlug==='orang')      await buildOrangTabs(data);
    if (pageSlug==='prasarana')  await buildPrasaranaTabs(data);
    if (pageSlug==='events')     await buildEventTabs(data);
    if (pageSlug==='organisasi') await buildOrganisasiTabs(data);
    if (pageSlug==='users')      await buildUserTabs(data);
    if (pageSlug==='sarana')     await buildSaranaTabs(data);
    if (pageSlug==='operators')  await buildOperatorTabs(data);

    // Domain, wilayah, dan cabor yang terkunci cakupan akun tidak dapat
    // diganti di modal mana pun. Mode lihat tidak perlu: seluruh field sudah
    // dinonaktifkan di sana.
    if (!_isViewMode) kunciFieldCakupan(body);
}

function switchTab(idx) {
    document.querySelectorAll('.nav-link[data-tab]').forEach((b,i)=>b.classList.toggle('active',i===idx));
    document.querySelectorAll('.tab-content-section').forEach((s,i)=>s.classList.toggle('active',i===idx));
    if (pageSlug==='prasarana' && idx===4) initLeaflet();
    if (pageSlug==='organisasi' && idx===2) initLeaflet();
}

// ═══════════════════════════════════════════════════════════
// TAB ORANG
// ═══════════════════════════════════════════════════════════
function previewOrangFoto(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => document.getElementById('orangFotoPreview').src = e.target.result;
        reader.readAsDataURL(input.files[0]);
    }
}

async function buildOrangTabs(data) {
    // Tab 0: Data Pribadi
    const t0 = document.getElementById('tabSection_0');
    const kabOpts = _kabKotaCache.map(k=>`<option value="${k.id}" ${data?.domisili_id==k.id?'selected':''}>${k.name}</option>`).join('');
    t0.innerHTML = `
    <div class="row g-3">
        <div class="col-md-3 text-center">
            <div class="mb-2">
                <img id="orangFotoPreview" src="${data?.foto ? '/storage/' + data.foto : '/img/avatar-placeholder.svg'}" class="img-thumbnail rounded-circle" style="width: 120px; height: 120px; object-fit: cover;">
            </div>
            <label class="btn btn-sm btn-outline-primary w-100">
                <i class="bi bi-camera me-1"></i>Pilih Foto
                <input type="file" name="foto" accept="image/*" class="d-none" onchange="previewOrangFoto(this)">
            </label>
        </div>
        <div class="col-md-9 row g-3">
            <div class="col-md-6"><label class="form-label">NIK</label>
                <input class="form-control" name="nik" value="${data?.nik||''}" placeholder="16 Digit"></div>
            <div class="col-md-6"><label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                <input class="form-control" name="nama" required value="${data?.nama||''}"></div>
            <div class="col-md-6"><label class="form-label">Gender</label>
                <select class="form-select" name="gender">
                    <option value="">—</option>
                    <option value="L" ${data?.gender==='L'?'selected':''}>Laki-laki</option>
                    <option value="P" ${data?.gender==='P'?'selected':''}>Perempuan</option>
                </select></div>
            <div class="col-md-6"><label class="form-label">Tanggal Lahir</label>
                <input type="date" class="form-control" name="tgl_lahir" value="${data?.tgl_lahir?data.tgl_lahir.split('T')[0]:''}"></div>
        </div>
        <div class="col-md-4"><label class="form-label">Gol. Darah</label>
            <select class="form-select" name="gol_darah">
                <option value="">—</option>
                ${['A','B','AB','O'].map(v=>`<option value="${v}" ${data?.gol_darah===v?'selected':''}>${v}</option>`).join('')}
            </select></div>
        <div class="col-md-4"><label class="form-label">Tinggi (cm)</label>
            <input type="number" class="form-control" name="tinggi" step="0.1" value="${data?.tinggi||''}"></div>
        <div class="col-md-4"><label class="form-label">Berat (kg)</label>
            <input type="number" class="form-control" name="berat" step="0.1" value="${data?.berat||''}"></div>
        <div class="col-md-3"><label class="form-label">Disabilitas</label>
            <select class="form-select" name="disabilitas">
                <option value="0" ${!data?.disabilitas?'selected':''}>Tidak</option>
                <option value="1" ${data?.disabilitas?'selected':''}>Ya</option>
            </select></div>
        <div class="col-md-3"><label class="form-label">Jenis Disabilitas</label>
            <select class="form-select" name="jenis_disabilitas">
                <option value="">—</option>
                ${['fisik','intelektual','mental','sensorik_netra','sensorik_rungu','ganda'].map(v=>`<option value="${v}" ${data?.jenis_disabilitas===v?'selected':''}>${v.replace('_',' ').toUpperCase()}</option>`).join('')}
            </select></div>
        <div class="col-md-6"><label class="form-label">No. Telepon</label>
            <input class="form-control" name="telp" value="${data?.telp||''}" placeholder="08xx..."></div>
        <div class="col-md-6"><label class="form-label">Domisili (Kab/Kota)</label>
            <select class="form-select" name="domisili_id">
                <option value="">— Pilih —</option>${kabOpts}
            </select></div>
        <div class="col-12"><label class="form-label">Alamat</label>
            <textarea class="form-control" name="alamat" rows="2">${data?.alamat||''}</textarea></div>
        <div class="col-md-6"><label class="form-label">Status</label>
            <select class="form-select" name="is_active">
                <option value="1" ${data?.is_active!==false?'selected':''}>Aktif</option>
                <option value="0" ${data?.is_active===false?'selected':''}>Non-Aktif</option>
            </select></div>
    </div>`;

    // Tab 1: Status Orang (multi-row)
    const t1 = document.getElementById('tabSection_1');
    const existingStatus = data?.status_list || [];
    const hideWriteUI = _isViewMode || isReadOnly;
    
    document.getElementById('tabSection_1').innerHTML = `
    <div class="d-flex justify-content-between align-items-center mb-3">
        <small class="text-muted">1 orang dapat memiliki lebih dari 1 status. Setiap status terhubung ke jenis, peran, dan cabor.</small>
        ${hideWriteUI ? '' : `
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addStatusRow()">
            <i class="bi bi-plus-lg me-1"></i>Tambah Status
        </button>`}
    </div>
    <div id="statusContainer">
        ${existingStatus.length ? existingStatus.map((s,i)=>buildStatusRow(s,i)).join('') : buildStatusRow(null,0)}
    </div>`;

    // Penghitung baris disetel ulang mengikuti jumlah baris yang baru dirender.
    // Tanpa ini, membuka ulang modal membuat "Tambah Status" memakai indeks yang
    // sudah terpakai sehingga id dan name-nya bertabrakan.
    statusRowCount = Math.max(existingStatus.length, 1);

    // Tab 2: Riwayat Event (read + tambah)
    const t2 = document.getElementById('tabSection_2');
    if (!data) {
        t2.innerHTML = `<div class="alert alert-info py-2"><i class="bi bi-info-circle me-2"></i>Simpan data orang terlebih dahulu sebelum menambahkan riwayat event.</div>`;
        return;
    }

    // Load riwayat
    let riwayat = [];
    try {
        const r = await fetch(`/api/v1/orang/${data.id}/riwayat`);
        riwayat = await r.json();
    } catch(e) {}

    // Riwayat Event mengikuti kebijakan event yang sama dengan modul Event:
    // menambah/menghapus butuh hak kelola event-nya (bukan sekadar hak atas
    // profil orang). Baris lain tampil dengan penanda baca saja.
    const adaEventKelolaan = (_eventsCache || []).length > 0;
    t2.innerHTML = `
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="text-muted small">Riwayat keikutsertaan & prestasi di event.</span>
        ${hideWriteUI ? '' : (adaEventKelolaan ? `
        <button type="button" class="btn btn-sm btn-outline-success" onclick="showRiwayatForm(${data.id})">
            <i class="bi bi-plus-lg me-1"></i>Tambah Riwayat
        </button>` : `<span class="small text-muted" title="Riwayat hanya dapat ditambahkan pada event yang Anda kelola">Tidak ada event yang dapat Anda kelola</span>`)}
    </div>
    <div id="riwayatContainer">
        ${riwayat.length===0 ? '<p class="text-center text-muted py-3">Belum ada riwayat event.</p>'
        : riwayat.map(r=>`
        <div class="riwayat-row mb-2">
            <div class="d-flex justify-content-between">
                <div>
                    <strong>${escHtml(r.event?.nama||'-')}</strong>
                    <span class="badge ms-2 ${r.medali==='emas'?'medali-emas':r.medali==='perak'?'medali-perak':r.medali==='perunggu'?'medali-perunggu':'bg-secondary'}">${r.medali||'-'}</span>
                    ${r.dapat_dikelola ? '' : '<span class="badge bg-light text-muted border ms-1" title="Riwayat ini tercatat pada event yang tidak Anda kelola">Baca saja</span>'}
                </div>
                ${(hideWriteUI || !r.dapat_dikelola) ? '' : `<button type="button" class="btn-action danger" onclick="deleteRiwayat(${r.id},${data.id})" title="Hapus"><i class="bi bi-trash"></i></button>`}
            </div>
            <small class="text-muted">${escHtml(r.cabor?.nama||'')} · ${escHtml(r.kategori||'')} · ${escHtml(r.prestasi||'')} · ${r.tanggal||''}</small>
        </div>`).join('')}
    </div>

    <div id="riwayatForm" class="mt-3 p-3 border rounded" style="display:none;background:#fffbf0">
        <h6 class="fw-semibold mb-3">Tambah Riwayat Event</h6>
        <div id="riwayatRows">
            ${buildRiwayatRow(0)}
        </div>
        <button type="button" class="btn btn-sm btn-outline-warning mt-2" onclick="addRiwayatRow()">
            <i class="bi bi-plus-lg me-1"></i>Tambah Baris
        </button>
        <div class="d-flex gap-2 mt-3">
            <button type="button" class="btn btn-sm btn-success" onclick="saveRiwayat(${data.id})">
                <i class="bi bi-check me-1"></i>Simpan Riwayat
            </button>
            <button type="button" class="btn btn-sm btn-light" onclick="tutupRiwayatForm()">Batal</button>
        </div>
    </div>`;

    // Baris riwayat selalu dibangun ulang mulai indeks 0, jadi penghitungnya
    // ikut disetel ulang agar "Tambah Baris" tidak memakai indeks yang sudah ada.
    riwayatRowCount = 1;
    segarkanWajibRiwayat();
}

function buildStatusRow(data, idx) {
    // Baris status tunduk pada cakupan akun: akun berdomain hanya menawarkan
    // domainnya, akun bercabor hanya cabornya. Backend tetap menolak nilai di
    // luar cakupan walau baris ini dimanipulasi dari peramban.
    const jenisTersedia = (_jenisCache||[]).filter(j => userJenisId === null || j.id == userJenisId);

    // Domain baris ini: nilai tersimpan, atau domain akun bila akun terkunci
    // pada satu domain. Peran dan cabor yang ditawarkan mengikuti domain itu,
    // supaya baris baru tidak menawarkan peran dari domain lain.
    const jenisBaris = data?.jenis_id ?? userJenisId;
    const tipeCabor = jenisBaris==1?'olahraga_prestasi':jenisBaris==2?'olahraga_masyarakat':null;
    const caborTersedia = (_caborCache||[])
        .filter(c => userCaborId === null || c.id == userCaborId)
        .filter(c => !tipeCabor || c.tipe === tipeCabor);

    const jenisOpts = jenisTersedia.map(j=>`<option value="${j.id}" ${(data?.jenis_id==j.id)||(userJenisId!==null)?'selected':''}>${j.nama}</option>`).join('');
    const peranOpts = (_peranCache||[]).filter(p=>jenisBaris==null||p.jenis_id==jenisBaris).map(p=>`<option value="${p.id}" ${data?.peran_id==p.id?'selected':''}>${p.nama}</option>`).join('');
    const caborOpts = caborTersedia.map(c=>`<option value="${c.id}" ${(data?.cabor_id==c.id)||(userCaborId!==null)?'selected':''}>${c.nama}</option>`).join('');
    const jenisTerkunci = userJenisId !== null;
    const caborTerkunci = userCaborId !== null;
    const skalaOpts = [
        {id:1,nama:'Daerah'},{id:2,nama:'Provinsi'},{id:3,nama:'Nasional'},{id:4,nama:'Internasional'}
    ].map(s=>`<option value="${s.id}" ${data?.skala_id==s.id?'selected':''}>${s.nama}</option>`).join('');

    return `
    <div class="status-row" id="statusRow_${idx}" data-idx="${idx}">
        ${idx>0?`<button type="button" class="remove-row" onclick="removeStatusRow(${idx})" title="Hapus"><i class="bi bi-x-circle"></i></button>`:''}
        <input type="hidden" name="status_id_${idx}" value="${data?.id||''}">
        <div class="row g-2">
            <div class="col-md-4">
                <label class="form-label form-label-sm">Jenis <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" name="s_jenis_${idx}" onchange="filterPeranCabor(this,${idx})" required ${jenisTerkunci?'disabled title="Dikunci sesuai cakupan akun Anda"':''}>
                    ${jenisTerkunci?'':'<option value="">— Pilih —</option>'}${jenisOpts}
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Peran <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" name="s_peran_${idx}" id="peranSel_${idx}" required>
                    <option value="">— Pilih —</option>${peranOpts}
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Cabor</label>
                <select class="form-select form-select-sm" name="s_cabor_${idx}" id="caborSel_${idx}" ${caborTerkunci?'disabled title="Dikunci sesuai cakupan akun Anda"':''}>
                    ${caborTerkunci?'':'<option value="">— Opsional —</option>'}${caborOpts}
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Skala</label>
                <select class="form-select form-select-sm" name="s_skala_${idx}">
                    <option value="">—</option>${skalaOpts}
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">ID Sitenor</label>
                <input class="form-control form-control-sm" name="s_sitenor_${idx}" value="${data?.id_sitenor||''}">
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Sertifikat Profesi</label>
                <input class="form-control form-control-sm" name="s_sertifikat_${idx}" value="${data?.sertifikat_profesi||''}">
            </div>
        </div>
    </div>`;
}

let statusRowCount = 1;
function addStatusRow() {
    document.getElementById('statusContainer').insertAdjacentHTML('beforeend', buildStatusRow(null, statusRowCount++));
}
function removeStatusRow(idx) {
    document.getElementById(`statusRow_${idx}`)?.remove();
}
function filterPeranCabor(jenisSelect, idx) {
    const jenisId = parseInt(jenisSelect.value);
    const peranEl = document.getElementById(`peranSel_${idx}`);
    const caborEl = document.getElementById(`caborSel_${idx}`);
    const filtered = (_peranCache||[]).filter(p=>p.jenis_id===jenisId);
    peranEl.innerHTML = '<option value="">— Pilih —</option>'+filtered.map(p=>`<option value="${p.id}">${p.nama}</option>`).join('');
    // Filter cabor menurut domain, lalu dipersempit lagi oleh cakupan akun.
    const tipe = jenisId===1?'olahraga_prestasi':jenisId===2?'olahraga_masyarakat':null;
    let filteredCabor = tipe ? (_caborCache||[]).filter(c=>c.tipe===tipe) : (_caborCache||[]);
    if (userCaborId !== null) filteredCabor = filteredCabor.filter(c=>c.id == userCaborId);
    const kosong = userCaborId !== null ? '' : '<option value="">— Opsional —</option>';
    // Domain tanpa cabang olahraga tidak menawarkan cabor sama sekali.
    if (!tipe && jenisId) filteredCabor = [];
    caborEl.innerHTML = kosong+filteredCabor.map(c=>`<option value="${c.id}" ${userCaborId!==null?'selected':''}>${c.nama}</option>`).join('');
}

// ═══════════════════════════════════════════════════════════
// RIWAYAT EVENT (dalam modal orang)
// ═══════════════════════════════════════════════════════════
let riwayatRowCount = 1;
// Hanya event yang boleh DIKELOLA akun (/api/v1/events/dapat-dikelola).
const eventOpts = () => (_eventsCache||[]).map(e=>`<option value="${e.id}">${escHtml(e.nama)}${e.tahun ? ' (' + e.tahun + ')' : ''}</option>`).join('');

function buildRiwayatRow(idx) {
    return `
    <div class="status-row mb-2" id="riwayatRow_${idx}">
        ${idx>0?`<button type="button" class="remove-row" onclick="document.getElementById('riwayatRow_${idx}').remove()" title="Hapus"><i class="bi bi-x-circle"></i></button>`:''}
        <div class="row g-2">
            <div class="col-md-6">
                <label class="form-label form-label-sm">Event <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm" name="rv_event_${idx}" onchange="filterRiwayatCabor(this,${idx})" required>
                    <option value="">— Pilih Event —</option>${eventOpts()}
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label form-label-sm">Cabor</label>
                <select class="form-select form-select-sm" name="rv_cabor_${idx}" id="rvCabor_${idx}">
                    <option value="">— Pilih Event dulu —</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Kategori / Nomor</label>
                <input class="form-control form-control-sm" name="rv_kategori_${idx}" placeholder="-60kg Putra, dll">
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Prestasi</label>
                <input class="form-control form-control-sm" name="rv_prestasi_${idx}" placeholder="Juara 1, dll">
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Medali</label>
                <select class="form-select form-select-sm" name="rv_medali_${idx}">
                    <option value="-">—</option>
                    <option value="emas">🥇 Emas</option>
                    <option value="perak">🥈 Perak</option>
                    <option value="perunggu">🥉 Perunggu</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label form-label-sm">Tanggal</label>
                <input type="date" class="form-control form-control-sm" name="rv_tanggal_${idx}">
            </div>
            <div class="col-md-8">
                <label class="form-label form-label-sm">Keterangan</label>
                <input class="form-control form-control-sm" name="rv_keterangan_${idx}">
            </div>
        </div>
    </div>`;
}

function addRiwayatRow() {
    document.getElementById('riwayatRows').insertAdjacentHTML('beforeend', buildRiwayatRow(riwayatRowCount++));
    segarkanWajibRiwayat();
}

// ═══════════════════════════════════════════════════════════
// WAJIB LINTAS TAB
// ═══════════════════════════════════════════════════════════
// Formulir riwayat event berada di dalam <form id="crudForm"> yang sama dengan
// tab Data Pribadi dan Status Orang, padahal ia punya tombol "Simpan Riwayat"
// sendiri dan isinya TIDAK ikut pada payload tombol Simpan utama.
//
// Akibatnya, `required` pada rv_event_0 membuat peramban menolak submit utama
// dengan "An invalid form control with name='rv_event_0' is not focusable",
// karena elemennya berada di tab tersembunyi. Validasi bawaan tidak dimatikan;
// yang diperbaiki adalah KAPAN `required` itu berlaku dan memastikan elemen
// yang salah benar-benar terlihat sebelum peramban memfokuskannya.

/** Field selain event pada satu baris riwayat. */
function _fieldRiwayatSelainEvent(row, idx) {
    return ['rv_cabor', 'rv_kategori', 'rv_prestasi', 'rv_tanggal', 'rv_keterangan']
        .map(n => row.querySelector(`[name="${n}_${idx}"]`))
        .filter(Boolean);
}

/** Baris riwayat dianggap terisi bila ada satu saja field yang bernilai. */
function riwayatBarisTerisi(row, idx) {
    const medali = row.querySelector(`[name="rv_medali_${idx}"]`);
    const medaliTerisi = medali && medali.value && medali.value !== '-';

    return medaliTerisi || _fieldRiwayatSelainEvent(row, idx).some(el => (el.value || '').trim() !== '');
}

/**
 * Menyetel `required` pada pilihan Event hanya bila barisnya memang sedang
 * diisi dan formulir riwayatnya terbuka. Baris placeholder yang seluruhnya
 * kosong tidak pernah menghalangi penyimpanan, dan tidak dikirim sebagai
 * riwayat baru.
 */
function segarkanWajibRiwayat() {
    const formRiwayat = document.getElementById('riwayatForm');
    const wadah = document.getElementById('riwayatRows');
    if (!wadah) return;

    const terbuka = !!formRiwayat && formRiwayat.style.display !== 'none';

    wadah.querySelectorAll('[id^="riwayatRow_"]').forEach(row => {
        const idx = row.id.split('_')[1];
        const eventEl = row.querySelector(`[name="rv_event_${idx}"]`);
        if (!eventEl) return;

        const perluEvent = terbuka && riwayatBarisTerisi(row, idx);
        eventEl.required = perluEvent;

        if (perluEvent && !eventEl.value) {
            eventEl.setCustomValidity('Baris riwayat ini sudah diisi. Pilih event-nya, atau kosongkan kembali baris tersebut.');
        } else {
            eventEl.setCustomValidity('');
        }
    });
}

/** Menampilkan tab yang memuat sebuah elemen agar dapat difokuskan. */
function tampilkanTabUntukElemen(el) {
    const seksi = el.closest?.('.tab-content-section');
    if (!seksi) return;

    const semua = Array.from(document.querySelectorAll('.tab-content-section'));
    const idx = semua.indexOf(seksi);
    if (idx >= 0 && !seksi.classList.contains('active')) switchTab(idx);

    // Sub-formulir riwayat bisa masih tersembunyi walau tabnya sudah aktif.
    const formRiwayat = el.closest?.('#riwayatForm');
    if (formRiwayat && formRiwayat.style.display === 'none') formRiwayat.style.display = 'block';
}

/**
 * Dipanggil sebelum validasi bawaan berjalan (klik tombol Simpan terjadi lebih
 * dulu daripada constraint validation). Tujuannya membuat elemen yang akan
 * ditolak peramban sudah terlihat, sehingga pesannya muncul di tempat yang
 * benar alih-alih gagal fokus.
 */
function siapkanValidasiSebelumSimpan() {
    segarkanWajibRiwayat();

    const form = document.getElementById('crudForm');
    const salah = form?.querySelector(':invalid');
    if (salah) tampilkanTabUntukElemen(salah);
}

async function filterRiwayatCabor(eventSelect, idx) {
    const eventId = eventSelect.value;
    const el = document.getElementById(`rvCabor_${idx}`);
    if (!eventId) { el.innerHTML='<option value="">— Pilih Event dulu —</option>'; return; }
    try {
        const r = await fetch(`/api/v1/events/${eventId}`);
        const data = await r.json();
        el.innerHTML = '<option value="">— Pilih Cabor —</option>' +
            (data.cabors||[]).map(c=>`<option value="${c.id}">${c.nama}</option>`).join('');
    } catch(e) {}
}

function showRiwayatForm(orangId) {
    document.getElementById('riwayatForm').style.display='block';
    segarkanWajibRiwayat();
}

/**
 * Menutup sub-formulir riwayat sekaligus melepas `required` yang tertinggal.
 * Tanpa ini, menutup formulir dengan baris setengah terisi akan meninggalkan
 * elemen wajib yang tersembunyi dan menggagalkan tombol Simpan utama.
 */
function tutupRiwayatForm() {
    const form = document.getElementById('riwayatForm');
    if (form) form.style.display = 'none';
    segarkanWajibRiwayat();
}

async function deleteRiwayat(riwayatId, orangId) {
    if (!confirm('Hapus riwayat ini?')) return;
    const r = await fetch(`/api/v1/riwayat-event/${riwayatId}`,{method:'DELETE',headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}});
    if (r.ok) { toast('success','Riwayat dihapus'); await buildOrangTabs({id:orangId}); }
    else { const j = await r.json().catch(()=>({})); toast('error', j.message || 'Gagal menghapus'); }
}

async function saveRiwayat(orangId) {
    const container = document.getElementById('riwayatRows');
    const rows = container.querySelectorAll('[id^="riwayatRow_"]');
    const items = [];

    for (const row of rows) {
        const idx = row.id.split('_')[1];
        const eventEl = row.querySelector(`[name="rv_event_${idx}"]`);
        const eventId = eventEl?.value;

        // Baris kosong seluruhnya memang dilewati — itu placeholder. Tetapi
        // baris yang sudah diisi sebagian tanpa event tidak boleh hilang diam-diam.
        if (!eventId) {
            if (riwayatBarisTerisi(row, idx)) {
                segarkanWajibRiwayat();
                tampilkanTabUntukElemen(eventEl);
                setTimeout(() => { try { eventEl.focus(); eventEl.reportValidity(); } catch (e) {} }, 0);
                toast('error', 'Ada baris riwayat yang sudah diisi tetapi belum memilih event.');
                return;
            }
            continue;
        }

        items.push({
            event_id:  eventId,
            cabor_id:  row.querySelector(`[name="rv_cabor_${idx}"]`)?.value || null,
            kategori:  row.querySelector(`[name="rv_kategori_${idx}"]`)?.value || null,
            prestasi:  row.querySelector(`[name="rv_prestasi_${idx}"]`)?.value || null,
            medali:    row.querySelector(`[name="rv_medali_${idx}"]`)?.value || null,
            tanggal:   row.querySelector(`[name="rv_tanggal_${idx}"]`)?.value || null,
            keterangan:row.querySelector(`[name="rv_keterangan_${idx}"]`)?.value || null,
        });
    }

    if (!items.length) { toast('error','Pilih minimal 1 event'); return; }

    const r = await fetch(`/api/v1/orang/${orangId}/riwayat`,{
        method:'POST',
        headers:{'X-CSRF-TOKEN':csrfToken,'Content-Type':'application/json','Accept':'application/json'},
        body:JSON.stringify({items})
    });
    const j = await r.json();
    if (r.ok) { toast('success',`${j.message}`); await buildOrangTabs({id:orangId}); }
    else toast('error',j.message||'Gagal menyimpan');
}

// ═══════════════════════════════════════════════════════════
// TAB PRASARANA
// ═══════════════════════════════════════════════════════════
const kategoriMap = {
    '1': ['Stadion (Sepak bola, atletik)', 'Indoor Arena / GOR (Multi-Sport seperti basket, voli, bulu tangkis)', 'Aquatic Center (Kolam renang, loncat indah)', 'Velodrome (Balap sepeda)', 'Sirkuit / Lintasan (Motor/mobil)', 'Lapangan Terbuka / Outdoor Court'],
    '2': ['Stadion (Sepak bola, atletik)', 'Indoor Arena / GOR (Multi-Sport seperti basket, voli, bulu tangkis)', 'Aquatic Center (Kolam renang, loncat indah)', 'Velodrome (Balap sepeda)', 'Sirkuit / Lintasan (Motor/mobil)', 'Lapangan Terbuka / Outdoor Court'],
    '3': ['Training Camp / Pusat Pelatihan', 'Gelanggang Pemuda / Youth Center', 'Creative Hub / Coworking Space Pemuda'],
    '4': ['Bumi Perkemahan (Buper)', 'Pusat Pendidikan dan Pelatihan (Pusdiklat)']
};

function updateKategoriOptions() {
    const jenisSelect = document.getElementById('pras_jenis_id');
    const katSelect = document.getElementById('pras_kategori');
    if(!jenisSelect || !katSelect) return;
    const jenisId = jenisSelect.value;
    const curVal = katSelect.dataset.current || ''; 
    katSelect.innerHTML = '<option value="">— Pilih Kategori —</option>';
    if (jenisId && kategoriMap[jenisId]) {
        kategoriMap[jenisId].forEach(k => {
            const selected = (k === curVal) ? 'selected' : '';
            katSelect.insertAdjacentHTML('beforeend', `<option value="${k}" ${selected}>${k}</option>`);
        });
    }
}

async function buildPrasaranaTabs(data) {
    const kabOpts = _kabKotaCache.map(k=>`<option value="${k.id}" ${data?.lokasi_id==k.id?'selected':''}>${k.name}</option>`).join('');

    // Tab 0: Info Dasar
    document.getElementById('tabSection_0').innerHTML = `
    <div class="row g-4">
        <div class="col-md-12">
            <label class="form-label fw-semibold text-primary"><i class="bi bi-building me-1"></i>Nama Prasarana <span class="text-danger">*</span></label>
            <input class="form-control form-control-lg shadow-sm" name="nama" required value="${data?.nama||''}">
        </div>
        <div class="col-md-4">
            <label class="form-label text-muted"><i class="bi bi-diagram-3 me-1"></i>Domain (Jenis) <span class="text-danger">*</span></label>
            <select class="form-select shadow-sm" name="jenis_id" id="pras_jenis_id" onchange="updateKategoriOptions()">
                <option value="">— Pilih Domain —</option>
                ${_jenisCache.map(j=>`<option value="${j.id}" ${data?.jenis_id==j.id?'selected':''}>${j.nama}</option>`).join('')}
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label text-muted"><i class="bi bi-tags me-1"></i>Kategori</label>
            <select class="form-select shadow-sm" name="kategori" id="pras_kategori" data-current="${data?.kategori||''}">
                <option value="">— Pilih Kategori —</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label text-muted"><i class="bi bi-star me-1"></i>Standar</label>
            <select class="form-select shadow-sm" name="standar">
                ${['Belum di Standarisasi','Regional','Nasional','Internasional'].map(s=>`<option value="${s}" ${data?.standar===s?'selected':''}>${s}</option>`).join('')}
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label text-muted"><i class="bi bi-person-badge me-1"></i>Pengelola</label>
            <select class="form-select shadow-sm" name="pengelola">
                <option value="">— Pilih —</option>
                ${['Pemerintah Kabupaten/Kota','Pemerintah Provinsi','Swasta','BUMN/BUMD','Kepolisian','Militer'].map(o=>`<option value="${o}" ${data?.pengelola===o?'selected':''}>${o}</option>`).join('')}
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label text-muted"><i class="bi bi-geo-alt me-1"></i>Lokasi (Kab/Kota)</label>
            <select class="form-select shadow-sm" name="lokasi_id"><option value="">— Pilih —</option>${kabOpts}</select>
        </div>
        <div class="col-md-4">
            <label class="form-label text-muted"><i class="bi bi-people me-1"></i>Kapasitas</label>
            <input type="number" class="form-control shadow-sm" name="kapasitas" value="${data?.kapasitas||''}" placeholder="Jumlah penonton">
        </div>
        <div class="col-md-6">
            <label class="form-label text-muted"><i class="bi bi-person me-1"></i>Narahubung</label>
            <input class="form-control shadow-sm" name="narahubung" value="${data?.narahubung||''}">
        </div>
        <div class="col-md-6">
            <label class="form-label text-muted"><i class="bi bi-telephone me-1"></i>Telepon Narahubung</label>
            <input class="form-control shadow-sm" name="telp_narahubung" value="${data?.telp_narahubung||''}">
        </div>
        <div class="col-12">
            <label class="form-label text-muted"><i class="bi bi-map me-1"></i>Alamat Lengkap</label>
            <textarea class="form-control shadow-sm" name="alamat" rows="2">${data?.alamat||''}</textarea>
        </div>
        <div class="col-12">
            <label class="form-label text-muted"><i class="bi bi-info-circle me-1"></i>Keterangan Tambahan</label>
            <textarea class="form-control shadow-sm" name="keterangan" rows="2">${data?.keterangan||''}</textarea>
        </div>
    </div>`;
    setTimeout(() => updateKategoriOptions(), 50);

    // Tab 1: Cabor (multi-select)
    const selectedCabors = (data?.cabors||[]).map(c=>c.id);
    document.getElementById('tabSection_1').innerHTML = `
    <div class="alert alert-info py-2 mb-3 small"><i class="bi bi-info-circle me-2"></i>Pilih cabang olahraga yang didukung oleh prasarana ini (bisa lebih dari satu).</div>
    <div class="d-flex flex-wrap gap-2" id="caborCheckList">
        ${(_caborCache||[]).map(c=>`
        <div>
            <input type="checkbox" class="btn-check" name="cabor_ids[]" value="${c.id}" id="cbCabor_${c.id}" ${selectedCabors.includes(c.id)?'checked':''}>
            <label class="btn btn-outline-primary rounded-pill btn-sm px-3" for="cbCabor_${c.id}">${c.nama}</label>
        </div>`).join('')}
    </div>`;

    const hideWriteUI = _isViewMode || isReadOnly;
    
    // Tab 2: Fasilitas (multi-row, struktur baru: nama, jumlah, kondisi, keterangan)
    const existFasilitas = data?.fasilitas || [];
    
    if (hideWriteUI) {
        document.getElementById('tabSection_2').innerHTML = `
        <div class="table-responsive">
            <table class="table table-bordered table-striped small">
                <thead class="table-light">
                    <tr><th>Nama Fasilitas</th><th>Jumlah</th><th>Kondisi</th><th>Keterangan</th></tr>
                </thead>
                <tbody>
                    ${existFasilitas.length ? existFasilitas.map(f=>`
                    <tr>
                        <td>${f.nama||'-'}</td>
                        <td>${f.jumlah||'-'}</td>
                        <td>${f.kondisi||'-'}</td>
                        <td>${f.keterangan||'-'}</td>
                    </tr>`).join('') : '<tr><td colspan="4" class="text-center text-muted">Tidak ada fasilitas</td></tr>'}
                </tbody>
            </table>
        </div>`;
    } else {
        document.getElementById('tabSection_2').innerHTML = `
        <div class="d-flex justify-content-between align-items-center mb-3">
            <small class="text-muted">Daftar fasilitas yang ada di dalam prasarana ini.</small>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="addFasilitasRow()">
                <i class="bi bi-plus-lg me-1"></i>Tambah Fasilitas
            </button>
        </div>
        <div id="fasilitasContainer">
            ${existFasilitas.length ? existFasilitas.map((f,i)=>buildFasilitasRow(f,i)).join('') : buildFasilitasRow(null,0)}
        </div>`;
    }

    // Tab 3: Foto (multi upload)
    const existFotos = data?.fotos || [];
    document.getElementById('tabSection_3').innerHTML = `
    ${hideWriteUI ? '' : `
    <div class="card bg-light border-0 mb-4 shadow-sm">
        <div class="card-body text-center py-4">
            <i class="bi bi-images text-muted fs-1 mb-2 d-block"></i>
            <h6 class="fw-semibold">Upload Foto Prasarana</h6>
            <p class="text-muted small mb-3">Bisa memilih lebih dari 1 foto sekaligus (Maks 2MB/foto)</p>
            <label class="btn btn-outline-primary px-4">
                <i class="bi bi-cloud-arrow-up me-2"></i>Pilih File
                <input type="file" class="d-none" id="fotoUpload" accept="image/*" multiple onchange="previewFotos(this)">
            </label>
        </div>
    </div>`}
    <div id="fotoPreviewList" class="row g-3">
        ${existFotos.map(f=>`
        <div class="col-6 col-md-4 col-lg-3">
            <div class="card border-0 shadow-sm h-100 overflow-hidden group">
                <img src="/storage/${f.foto}" class="card-img-top" style="height:140px; object-fit:cover;">
                ${hideWriteUI ? '' : `
                <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-2 shadow-sm rounded-circle" onclick="deleteFoto(${f.id})" style="width:30px;height:30px;padding:0;">
                    <i class="bi bi-trash"></i>
                </button>`}
            </div>
        </div>`).join('')}
        ${hideWriteUI && existFotos.length===0 ? '<div class="col-12 text-center text-muted py-4"><i class="bi bi-camera-fill fs-2 d-block mb-2 text-light"></i>Belum ada foto prasarana</div>' : ''}
    </div>`;

    // Tab 4: Peta
    document.getElementById('tabSection_4').innerHTML = `
    <p class="text-muted small">Klik pada peta untuk memilih lokasi koordinat prasarana.</p>
    <div class="row g-2 mb-2">
        <div class="col-md-5"><label class="form-label form-label-sm">Latitude</label>
            <input class="form-control form-control-sm" name="latitude" id="latInput" value="${data?.latitude||''}" placeholder="-7.xxxx" ${hideWriteUI?'readonly':''}></div>
        <div class="col-md-5"><label class="form-label form-label-sm">Longitude</label>
            <input class="form-control form-control-sm" name="longitude" id="lngInput" value="${data?.longitude||''}" placeholder="112.xxxx" ${hideWriteUI?'readonly':''}></div>
        ${hideWriteUI && data?.latitude && data?.longitude ? `
        <div class="col-md-2 d-flex align-items-end">
            <a href="https://www.google.com/maps?q=${data.latitude},${data.longitude}" target="_blank" class="btn btn-sm btn-outline-success w-100">
                <i class="bi bi-geo-alt me-1"></i> Buka G-Maps
            </a>
        </div>` : ''}
    </div>
    <div id="leafletMap" style="height:320px;border-radius:8px;border:1px solid #e2e8f0; ${hideWriteUI ? 'pointer-events: none;' : ''}"></div>`;
}

let fasilitasRowCount = 1;
function buildFasilitasRow(data, idx) {
    return `
    <div class="card border border-light shadow-sm mb-3 position-relative" id="fasRow_${idx}">
        ${idx>0?`<button type="button" class="btn btn-danger btn-sm position-absolute rounded-circle shadow-sm" style="top:-10px; right:-10px; width:28px; height:28px; padding:0; z-index:10;" onclick="document.getElementById('fasRow_${idx}').remove()" title="Hapus"><i class="bi bi-x"></i></button>`:''}
        <div class="card-body p-3">
            <input type="hidden" name="fas_id_${idx}" value="${data?.id||''}">
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small text-muted mb-1">Nama Fasilitas <span class="text-danger">*</span></label>
                    <input class="form-control form-control-sm shadow-sm" name="fas_nama_${idx}" required value="${data?.nama||''}" placeholder="Contoh: Lapangan Utama, Toilet, Tribun">
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted mb-1">Kondisi</label>
                    <select class="form-select form-select-sm shadow-sm" name="fas_kondisi_${idx}">
                        <option value="Baik" ${data?.kondisi==='Baik'?'selected':''}>🟢 Baik</option>
                        <option value="Rusak Ringan" ${data?.kondisi==='Rusak Ringan'?'selected':''}>🟡 Rusak Ringan</option>
                        <option value="Rusak Berat" ${data?.kondisi==='Rusak Berat'?'selected':''}>🔴 Rusak Berat</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1">Jumlah</label>
                    <input type="number" class="form-control form-control-sm shadow-sm" name="fas_jumlah_${idx}" value="${data?.jumlah||1}" min="1">
                </div>
                <div class="col-md-12 mt-2">
                    <input class="form-control form-control-sm shadow-sm border-0 bg-light" name="fas_keterangan_${idx}" value="${data?.keterangan||''}" placeholder="Catatan opsional tentang fasilitas ini...">
                </div>
            </div>
        </div>
    </div>`;
}
function addFasilitasRow() {
    document.getElementById('fasilitasContainer').insertAdjacentHTML('beforeend', buildFasilitasRow(null, fasilitasRowCount++));
}

function previewFotos(input) {
    const prev = document.getElementById('fotoPreviewList');
    // Jika tidak ada foto (berisi placeholder 'Belum ada foto'), hapus dulu isinya
    if (prev.innerHTML.includes('Belum ada foto')) prev.innerHTML = '';
    
    Array.from(input.files).forEach(file => {
        const url = URL.createObjectURL(file);
        prev.insertAdjacentHTML('beforeend', `
        <div class="col-6 col-md-4 col-lg-3">
            <div class="card border-0 shadow-sm h-100 overflow-hidden">
                <img src="${url}" class="card-img-top" style="height:140px; object-fit:cover;">
                <div class="card-footer p-2 text-truncate small text-muted bg-white border-0">${file.name}</div>
            </div>
        </div>`);
    });
}

async function deleteFoto(fotoId) {
    if (!confirm('Hapus foto ini?')) return;
    const r = await fetch(`/api/v1/prasarana/foto/${fotoId}`,{method:'DELETE',headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}});
    if (r.ok) toast('success','Foto dihapus');
    else toast('error','Gagal hapus foto');
}

function initLeaflet() {
    if (leafletMap) return;
    const lat = parseFloat(document.getElementById('latInput')?.value) || -7.25;
    const lng = parseFloat(document.getElementById('lngInput')?.value) || 112.75;
    leafletMap = L.map('leafletMap').setView([lat, lng], 10);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(leafletMap);
    if (lat !== -7.25) {
        leafletMarker = L.marker([lat, lng]).addTo(leafletMap);
    }
    leafletMap.on('click', e => {
        document.getElementById('latInput').value = e.latlng.lat.toFixed(6);
        document.getElementById('lngInput').value = e.latlng.lng.toFixed(6);
        if (leafletMarker) leafletMap.removeLayer(leafletMarker);
        leafletMarker = L.marker(e.latlng).addTo(leafletMap);
    });
    setTimeout(()=>leafletMap.invalidateSize(), 100);
}

// ═══════════════════════════════════════════════════════════
// TAB EVENT
// ═══════════════════════════════════════════════════════════
async function buildEventTabs(data) {
    const skalaOpts = [
        {id:1,nama:'Daerah'},{id:2,nama:'Provinsi'},{id:3,nama:'Nasional'},{id:4,nama:'Internasional'}
    ].map(s=>`<option value="${s.id}" ${data?.skala_id==s.id?'selected':''}>${s.nama}</option>`).join('');
    const jenisOpts = (_jenisCache||[]).map(j=>`<option value="${j.id}" ${data?.jenis_id==j.id?'selected':''}>${j.nama}</option>`).join('');

    // Tab 0: Info Event
    document.getElementById('tabSection_0').innerHTML = `
    <div class="row g-4">
        <div class="col-md-12">
            <label class="form-label fw-semibold"><i class="bi bi-bookmark-star me-1"></i>Nama Event <span class="text-danger">*</span></label>
            <input class="form-control form-control-lg shadow-sm" name="nama" required value="${data?.nama||''}">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-diagram-3 me-1"></i>Domain Sistem <span class="text-danger">*</span></label>
            <select class="form-select shadow-sm" name="jenis_id" id="evJenisId" onchange="onEventInfoChange()" required>
                <option value="">— Pilih Domain —</option>${jenisOpts}
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-tags me-1"></i>Jenis Event <span class="text-danger">*</span></label>
            <select class="form-select shadow-sm" name="jenis_event" id="evJenisEvent" onchange="onEventInfoChange()" required>
                <option value="single event" ${data?.jenis_event==='single event'?'selected':''}>Single Event (1 Cabor)</option>
                <option value="multi event" ${data?.jenis_event==='multi event'?'selected':''}>Multi Event (Banyak Cabor)</option>
                <option value="perlombaan" ${data?.jenis_event==='perlombaan'?'selected':''}>Perlombaan Khusus</option>
                <option value="pelatihan" ${data?.jenis_event==='pelatihan'?'selected':''}>Pelatihan</option>
            </select>
        </div>
        
        <div class="col-md-4">
            <label class="form-label fw-semibold"><i class="bi bi-globe me-1"></i>Skala Event</label>
            <select class="form-select" name="skala_id"><option value="">— Pilih Skala —</option>${skalaOpts}</select>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold"><i class="bi bi-toggle-on me-1"></i>Status</label>
            <select class="form-select" name="status">
                <option value="aktif" ${data?.status==='aktif'?'selected':''}>🟢 Aktif / Berlangsung</option>
                <option value="selesai" ${data?.status==='selesai'?'selected':''}>⚪ Selesai</option>
                <option value="dibatalkan" ${data?.status==='dibatalkan'?'selected':''}>🔴 Dibatalkan</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold"><i class="bi bi-person-wheelchair me-1"></i>Event Disabilitas</label>
            <select class="form-select" name="disabilitas">
                <option value="0" ${!data?.disabilitas?'selected':''}>Tidak</option>
                <option value="1" ${data?.disabilitas?'selected':''}>Ya</option>
            </select>
        </div>
        <div class="col-12"><hr class="my-2"></div>
        <div class="col-md-12">
            <label class="form-label fw-semibold"><i class="bi bi-building me-1"></i>Instansi Penyelenggara <span class="text-danger">*</span></label>
            <input class="form-control shadow-sm" name="penyelenggara" required value="${data?.penyelenggara||''}">
        </div>
        <div class="col-md-12">
            <label class="form-label fw-semibold"><i class="bi bi-geo-alt me-1"></i>Lokasi Kegiatan</label>
            <input class="form-control" name="lokasi_kegiatan" value="${data?.lokasi_kegiatan||''}" placeholder="Contoh: Stadion Utama, Gor Kota, dll">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-calendar-event me-1"></i>Tanggal Mulai</label>
            <input type="date" class="form-control shadow-sm" name="tanggal_mulai" value="${data?.tanggal_mulai||''}">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-calendar-check me-1"></i>Tanggal Selesai</label>
            <input type="date" class="form-control shadow-sm" name="tanggal_selesai" value="${data?.tanggal_selesai||''}">
        </div>
    </div>`;

    // Tab 1: Cabor Event
    const selectedCabors = (data?.cabors||[]).map(c=>Number(c.id));
    // Akun yang hanya boleh melihat event mendapat tampilan baca saja; server
    // tetap menolak perubahan walau formulir dipaksa tampil.
    const hideWriteUI = _isViewMode || isReadOnly || data?.dapat_dikelola === false;
    window._tempEventCabors = selectedCabors;
    // Nama cabor tersimpan disimpan juga, supaya cabor yang tidak ada di daftar
    // pilihan (mis. di luar tipe domain) tetap tampil dengan namanya.
    window._tempEventCaborNama = Object.fromEntries((data?.cabors||[]).map(c => [Number(c.id), c.nama]));
    // Cabor yang dipakai peserta tetapi belum tercatat pada daftar cabor event
    // (data historis). Tidak pernah ditambahkan otomatis.
    window._tempEventCaborHistoris = data?.cabor_riwayat_di_luar_daftar || [];
    window._tempEventHideWriteUI = hideWriteUI;
    setTimeout(() => onEventInfoChange(), 50);
}

/** Pilihan cabor yang sedang tercentang pada tab Cabor Event, bila sudah dirender. */
function caborEventTercentang() {
    const container = document.getElementById('tabSection_1');
    const input = container ? Array.from(container.querySelectorAll('input[name="cabor_ids[]"]')) : [];
    if (!input.length) return null;
    return input.filter(i => i.checked).map(i => Number(i.value));
}

function onEventInfoChange() {
    const jenisId = document.getElementById('evJenisId')?.value;
    const eventType = document.getElementById('evJenisEvent')?.value || 'multi event';
    const tipe = jenisId == 1 ? 'olahraga_prestasi' : jenisId == 2 ? 'olahraga_masyarakat' : null;

    // Akun bercabor hanya menawarkan cabornya sendiri; backend menolak cabor
    // lain pada daftar cabor kegiatan.
    const filteredCabor = (tipe ? (_caborCache||[]).filter(c=>c.tipe===tipe) : (_caborCache||[]))
        .filter(c => userCaborId === null || c.id == userCaborId);

    // Pilihan yang SEDANG tercentang dipertahankan saat tab dibangun ulang
    // (misalnya karena Jenis Event atau Domain diganti). Dulu tab selalu
    // dibangun ulang dari data awal sehingga centang baru pengguna hilang.
    const sedang = caborEventTercentang();
    const selectedCabors = (sedang ?? (window._tempEventCabors || [])).map(Number);
    window._tempEventCabors = selectedCabors;
    const hideWriteUI = window._tempEventHideWriteUI;
    const namaTersimpan = window._tempEventCaborNama || {};
    const namaCabor = id => (_caborCache||[]).find(c => Number(c.id) === Number(id))?.nama || namaTersimpan[id] || `Cabor #${id}`;

    const container = document.getElementById('tabSection_1');
    if (!container) return;

    // Cabor terpilih yang tidak ada di daftar pilihan domain ini tidak boleh
    // lenyap diam-diam dari payload: tetap ditampilkan tercentang dengan
    // keterangan, sehingga pengguna sendiri yang memutuskan melepasnya.
    const idPilihan = new Set(filteredCabor.map(c => Number(c.id)));
    const terpilihDiLuar = selectedCabors.filter(id => !idPilihan.has(id));
    // Cabor historis yang belum dicentang. Yang ada di daftar pilihan domain
    // diberi catatan pada kotaknya sendiri; sisanya diberi kotak di peringatan.
    // Satu cabor hanya punya satu kotak.
    const historis = (window._tempEventCaborHistoris || []).filter(h => !selectedCabors.includes(Number(h.id)));
    const historisPerId = Object.fromEntries(historis.map(h => [Number(h.id), h]));
    const historisDiLuarPilihan = historis.filter(h => !idPilihan.has(Number(h.id)));

    // Single event tetap memakai radio, kecuali data lama sudah berisi lebih
    // dari satu cabor — radio akan membuang cabor lain tanpa disadari.
    const isMulti = eventType !== 'single event' || selectedCabors.length > 1;

    let tab1HTML = '';
    if (hideWriteUI) {
        const selectedNames = selectedCabors
            .map(id => `<span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 py-2 me-2 mb-2 fs-6 border border-primary"><i class="bi bi-trophy me-1"></i>${escHtml(namaCabor(id))}</span>`);
        tab1HTML = selectedNames.length
            ? `<div class="d-flex flex-wrap gap-1 p-3">${selectedNames.join('')}</div>`
            : '<div class="text-center text-muted py-4">Tidak ada cabor terdaftar</div>';
    } else {
        const inputType = isMulti ? 'checkbox' : 'radio';
        const nameAttr = 'cabor_ids[]';
        const infoMsg = tipe
            ? (isMulti ? 'Pilih beberapa cabor yang dipertandingkan. Cabor yang sudah terdaftar tetap tercentang; lepas centang hanya bila memang ingin mengeluarkannya.' : 'Anda hanya dapat memilih 1 cabor (Single Event).')
            : 'Silakan pilih Domain Sistem (Prestasi/Masyarakat) di Tab Info Dasar terlebih dahulu.';

        const kotak = (id, nama, tercentang, catatan = '') => `
            <div class="col-md-4">
                <div class="form-check p-2 border rounded shadow-sm bg-white" style="cursor:pointer;" onclick="document.getElementById('evCabor_${id}').click()">
                    <input class="form-check-input ms-1 me-2" type="${inputType}" name="${nameAttr}" value="${id}" id="evCabor_${id}" ${tercentang?'checked':''} onclick="event.stopPropagation()">
                    <label class="form-check-label fw-medium" for="evCabor_${id}">${escHtml(nama)}</label>
                    ${catatan ? `<div class="small text-muted ms-4">${catatan}</div>` : ''}
                </div>
            </div>`;

        tab1HTML = `
        <div class="alert alert-${tipe?'info':'warning'} py-2 mb-4 d-flex align-items-center">
            <i class="bi bi-info-circle-fill me-2 fs-5"></i>
            <div>
                <strong>${tipe ? (tipe==='olahraga_prestasi'?'Olahraga Prestasi':'Olahraga Masyarakat') : 'Menunggu Domain Sistem'}</strong><br>
                <small>${infoMsg}</small>
            </div>
        </div>
        ${historis.length ? `
        <div class="alert alert-warning py-2 mb-3 small" id="caborHistorisInfo">
            <i class="bi bi-exclamation-triangle me-1"></i>
            <strong>Data historis tidak konsisten:</strong> cabor berikut dipakai peserta kegiatan ini tetapi belum tercatat pada daftar cabor event.
            Centang untuk menambahkannya secara eksplisit; tidak ada yang ditambahkan atau dihapus otomatis.
            <div class="mt-1">${historis.map(h => `<span class="badge bg-warning-subtle text-dark border me-1">${escHtml(h.nama || `Cabor #${h.id}`)} · ${h.jumlah_keikutsertaan} keikutsertaan</span>`).join('')}</div>
            ${historisDiLuarPilihan.length ? `<div class="row g-2 mt-1">
                ${historisDiLuarPilihan.map(h => kotak(h.id, h.nama || `Cabor #${h.id}`, false, `${h.jumlah_keikutsertaan} keikutsertaan`)).join('')}
            </div>` : ''}
        </div>` : ''}
        ${terpilihDiLuar.length ? `
        <div class="small text-muted mb-2">Cabor terpilih di luar daftar domain saat ini (tetap tersimpan kecuali Anda melepas centangnya):</div>
        <div class="row g-3 mb-3">${terpilihDiLuar.map(id => kotak(id, namaCabor(id), true, 'di luar daftar domain')).join('')}</div>` : ''}
        <div class="row g-3" id="eventCaborList">
            ${filteredCabor.map(c => kotak(c.id, c.nama, selectedCabors.includes(Number(c.id)),
                historisPerId[Number(c.id)] ? `<span class="text-warning-emphasis">dipakai ${historisPerId[Number(c.id)].jumlah_keikutsertaan} keikutsertaan, belum terdaftar</span>` : '')).join('')}
            ${filteredCabor.length===0 && tipe ? '<div class="col-12 text-muted text-center py-4"><i class="bi bi-inbox fs-1 d-block mb-2 text-black-50"></i>Belum ada data cabor di domain ini.</div>' : ''}
        </div>`;
    }

    container.innerHTML = tab1HTML;
}



async function onEventJenisChange() {
    const jenisId = parseInt(document.getElementById('evJenisId')?.value);
    const tipe = jenisId===1?'olahraga_prestasi':jenisId===2?'olahraga_masyarakat':null;
    const filteredCabor = tipe ? (_caborCache||[]).filter(c=>c.tipe===tipe) : (_caborCache||[]);
    document.getElementById('caborTabInfo').textContent = tipe?`(${tipe==='olahraga_prestasi'?'Olahraga Prestasi':'Olahraga Masyarakat'})`:'';
    const el = document.getElementById('eventCaborList');
    if (el) el.innerHTML = filteredCabor.map(c=>`
        <div class="col-md-4"><div class="form-check">
            <input class="form-check-input" type="checkbox" name="cabor_ids[]" value="${c.id}" id="evCabor_${c.id}">
            <label class="form-check-label small" for="evCabor_${c.id}">${c.nama}</label>
        </div></div>`).join('') || '<div class="col-12 text-muted text-center py-3">Tidak ada cabor</div>';
}

// ═══ FORM SUBMIT ════════════════════════════════════════
let isFormSubmitting = false;
let _invalidSedangDitangani = false;

// Klik tombol Simpan terjadi sebelum peramban menjalankan constraint
// validation, jadi di sinilah `required` pada baris riwayat disegarkan dan tab
// yang memuat elemen bermasalah dibuka lebih dulu.
document.getElementById('btnSave')?.addEventListener('click', siapkanValidasiSebelumSimpan);

// Mengisi salah satu field riwayat membuat pilihan Event-nya menjadi wajib,
// dan mengosongkannya kembali melepaskan kewajiban itu.
document.getElementById('formFields')?.addEventListener('input', function (e) {
    if (e.target?.name?.startsWith('rv_')) segarkanWajibRiwayat();
});
document.getElementById('formFields')?.addEventListener('change', function (e) {
    if (e.target?.name?.startsWith('rv_')) segarkanWajibRiwayat();
});

// Jaring pengaman untuk SELURUH tab, bukan hanya riwayat: begitu peramban
// menandai sebuah field wajib tidak valid, tabnya dibuka lalu fokus diarahkan
// ke sana. Tanpa ini, field wajib di tab mana pun yang sedang tersembunyi akan
// menggagalkan submit tanpa penjelasan yang dapat dilihat pengguna.
document.getElementById('crudForm')?.addEventListener('invalid', function (e) {
    const el = e.target;
    if (!el || _invalidSedangDitangani) return;

    // Peramban menentukan elemen mana yang dapat difokuskan pada saat yang sama
    // dengan pengiriman event ini, sehingga membuka tab di sini saja masih
    // menyisakan galat "is not focusable" di konsol. Karena itu gelembung
    // bawaannya ditahan, tabnya dibuka, lalu fokus dan pesan divalidasi ulang
    // setelah tata letaknya benar-benar diperbarui.
    _invalidSedangDitangani = true;
    e.preventDefault();
    tampilkanTabUntukElemen(el);

    requestAnimationFrame(() => {
        try {
            el.scrollIntoView({ block: 'center', behavior: 'auto' });
            el.focus({ preventScroll: true });
            el.reportValidity();
        } catch (err) { /* elemen mungkin sudah dilepas dari DOM */ }
        _invalidSedangDitangani = false;
    });
}, true);

document.getElementById('crudForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    if (isFormSubmitting) return;
    
    const cfg = PAGES[pageSlug];
    const formEl = this;
    const btnSave = document.getElementById('btnSave');

    isFormSubmitting = true;
    if (btnSave) {
        btnSave.disabled = true;
        btnSave.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Menyimpan...';
    }

    try {
        if (cfg.multiTab) {
            await submitMultiTabForm();
        } else {
            const hasFile = formEl.querySelector('input[type="file"]');
            if (hasFile) {
                const formData = new FormData(formEl);
                let url = editingId ? `${cfg.api}/${editingId}` : cfg.api;
                if (editingId) formData.append('_method', 'PUT');
                
                const r = await fetch(url, {
                    method: 'POST',
                    headers: {'X-CSRF-TOKEN':csrfToken, 'Accept':'application/json'},
                    body: formData
                });
                
                if (r.ok) {
                    bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
                    toast('success', editingId ? 'Data berhasil diperbarui' : 'Data berhasil ditambahkan');
                    reloadTable();
                } else {
                    const err = await r.json();
                    const msg = err.errors ? Object.values(err.errors).flat().join('<br>') : (err.message||'Gagal menyimpan');
                    Swal.fire({icon:'error',title:'Validasi Gagal',html:msg});
                }
            } else {
                const data = Object.fromEntries(new FormData(formEl));
                if (editingId && !data.password) delete data.password;
                await submitSimple(cfg.api, data);
            }
        }
    } catch (err) {
        Swal.fire({icon:'error',title:'Terjadi Kesalahan',text:'Gagal menghubungi server'});
    } finally {
        isFormSubmitting = false;
        if (btnSave) {
            btnSave.disabled = false;
            btnSave.innerHTML = '<i class="bi bi-check-lg me-1"></i>Simpan';
        }
    }
});

async function submitSimple(api, data) {
    const url = editingId ? `${api}/${editingId}` : api;
    const method = editingId ? 'PUT' : 'POST';
    const r = await fetch(url, {method, headers:{'X-CSRF-TOKEN':csrfToken,'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify(data)});
    if (r.ok) {
        bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
        toast('success', editingId?'Data berhasil diperbarui':'Data berhasil ditambahkan');
        reloadTable();
    } else {
        const err = await r.json();
        const msg = err.errors ? Object.values(err.errors).flat().join('<br>') : (err.message||'Gagal menyimpan');
        Swal.fire({icon:'error',title:'Validasi Gagal',html:msg});
    }
}

// ═══ CUSTOM TABS UNTUK USER ════════════════════════════════
async function buildUserTabs(data) {
    const isReadOnly = _isViewMode;

    // Tab 1: Info User
    const tab1 = document.getElementById('tabSection_0');
    const roles = (_rolesCache || []);
    const jenisOpts = _jenisCache || [];
    const caborOpts = _caborCache || [];
    const kabOpts = _kabKotaCache || [];
    const roleTerpilih = data?.roles?.[0]?.name || '';

    tab1.innerHTML = `
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                <input type="text" name="name" class="form-control" value="${escAttr(data?.name)}" required ${isReadOnly?'disabled':''}>
                <div class="invalid-feedback" data-feedback="name"></div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Username <span class="text-danger">*</span></label>
                <input type="text" name="username" class="form-control" value="${escAttr(data?.username)}" required ${isReadOnly?'disabled':''}>
                <div class="form-text">Huruf, angka, titik, garis bawah, dan strip.</div>
                <div class="invalid-feedback" data-feedback="username"></div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Email <small class="text-muted">(opsional)</small></label>
                <input type="email" name="email" class="form-control" value="${escAttr(data?.email)}" ${isReadOnly?'disabled':''}>
                <div class="form-text">Akun Admin Dispora Kab/Kota diminta melengkapi emailnya sendiri saat login pertama.</div>
                <div class="invalid-feedback" data-feedback="email"></div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Password ${data?'<small class="text-muted">(kosongkan bila tidak diubah)</small>':'<span class="text-danger">*</span>'}</label>
                <input type="password" name="password" class="form-control" autocomplete="new-password" ${isReadOnly?'disabled':''} ${!data?'required':''}>
                <div class="form-text">Minimal 8 karakter, memuat huruf, angka, dan simbol.</div>
                <div class="invalid-feedback" data-feedback="password"></div>
            </div>
            <div class="col-md-12">
                <hr>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Role Akses <span class="text-danger">*</span></label>
                <select name="role" id="userRole" class="form-select" required ${isReadOnly?'disabled':''}>
                    <option value="">-- Pilih Role --</option>
                    ${roles.map(r=>`<option value="${escAttr(r.name)}" ${roleTerpilih===r.name?'selected':''}>${escHtml(r.name)}</option>`).join('')}
                </select>
                <div class="invalid-feedback" data-feedback="role"></div>
            </div>
            <div class="col-md-6 mb-3 d-flex align-items-end">
                <div class="form-check form-switch ms-2">
                    <!-- Nilai selalu terkirim: tanpa input tersembunyi ini, switch yang
                         dimatikan tidak muncul di payload dan akun tidak pernah bisa
                         dinonaktifkan lewat formulir. -->
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" id="userActive" value="1" ${data ? (data.is_active ? 'checked' : '') : 'checked'} ${isReadOnly?'disabled':''}>
                    <label class="form-check-label" for="userActive">Status Aktif</label>
                </div>
            </div>

            <div class="col-12">
                <div class="alert alert-light border small mb-0" id="ringkasanCakupan"></div>
            </div>

            <!-- Dimensi cakupan, tampil menurut kebutuhan role -->
            <div class="col-md-4" id="wrapJenis" style="display:none;">
                <label class="form-label fw-bold text-primary">Domain / Bidang <span class="text-danger" id="wajibJenis" style="display:none;">*</span></label>
                <select name="jenis_id" id="userJenis" class="form-select" ${isReadOnly?'disabled':''}>
                    <option value="">-- Semua domain --</option>
                    ${jenisOpts.map(j=>`<option value="${j.id}" ${String(data?.jenis_id)===String(j.id)?'selected':''}>${escHtml(j.nama)}</option>`).join('')}
                </select>
                <div class="invalid-feedback" data-feedback="jenis_id"></div>
            </div>
            <div class="col-md-4" id="wrapKabKota" style="display:none;">
                <label class="form-label fw-bold text-success">Kab/Kota <span class="text-danger" id="wajibKab" style="display:none;">*</span></label>
                <select name="kab_kota_id" id="userKabKota" class="form-select select2-init" ${isReadOnly?'disabled':''}>
                    <option value="">-- Seluruh kab/kota --</option>
                    ${kabOpts.map(k=>`<option value="${k.id}" ${String(data?.kab_kota_id)===String(k.id)?'selected':''}>${escHtml(k.name)}</option>`).join('')}
                </select>
                <div class="invalid-feedback" data-feedback="kab_kota_id"></div>
            </div>
            <div class="col-md-4" id="wrapCabor" style="display:none;">
                <label class="form-label fw-bold text-warning">Cabor / Inorga <span class="text-danger" id="wajibCabor" style="display:none;">*</span></label>
                <select name="cabor_id" id="userCabor" class="form-select select2-init" ${isReadOnly?'disabled':''}>
                    <option value="">-- Seluruh cabor --</option>
                    ${caborOpts.map(c=>`<option value="${c.id}" ${String(data?.cabor_id)===String(c.id)?'selected':''}>${escHtml(c.nama)}</option>`).join('')}
                </select>
                <div class="invalid-feedback" data-feedback="cabor_id"></div>
            </div>

            <!-- Penugasan organisasi: hanya untuk role organisasi. Pilihan
                 dibatasi server pada domain, cabor, wilayah, dan tingkat akun. -->
            <div class="col-12" id="wrapPenugasan" style="display:none;">
                <label class="form-label fw-bold" for="cariOrganisasiPenugasan">Penugasan Organisasi</label>
                <div class="form-text mb-2">Organisasi yang boleh diubah dan dihapus akun ini. Hanya organisasi dalam domain, cabor, wilayah, dan tingkat akun yang ditawarkan; penugasan tidak memperluas cakupan data akun. Organisasi baru buatan akun ini otomatis ditugaskan kepadanya.</div>
                <div id="penugasanTerpilih" class="d-flex flex-wrap gap-1 mb-2"></div>
                ${isReadOnly ? '' : `
                <input type="search" class="form-control form-control-sm mb-2" id="cariOrganisasiPenugasan" placeholder="Cari nama organisasi...">
                <div id="hasilOrganisasiPenugasan" class="border rounded small" style="max-height:220px;overflow-y:auto"></div>`}
                <div class="invalid-feedback d-block" data-feedback="organisasi_ids"></div>
            </div>
        </div>
    `;

    // ── Penugasan organisasi ──────────────────────────────────────────
    window._penugasanMap = new Map((data?.organisasi_ditugaskan || []).map(o => [o.id, o.nama]));
    window._penugasanAktif = false;
    let _timerPenugasan = null;

    function tampilkanPenugasanTerpilih() {
        const el = document.getElementById('penugasanTerpilih');
        if (!el) return;
        const isi = Array.from(window._penugasanMap.entries()).map(([id, nama]) =>
            `<span class="badge bg-primary bg-opacity-10 text-primary border d-inline-flex align-items-center gap-1">${escHtml(nama)}${isReadOnly ? '' :
                `<button type="button" class="btn-close" style="font-size:.55rem" aria-label="Lepas ${escAttr(nama)}" data-lepas-org="${id}"></button>`}</span>`);
        el.innerHTML = isi.length ? isi.join('') : '<span class="text-muted small">Belum ada organisasi yang ditugaskan.</span>';
        el.querySelectorAll('[data-lepas-org]').forEach(b => b.addEventListener('click', () => {
            window._penugasanMap.delete(Number(b.dataset.lepasOrg));
            tampilkanPenugasanTerpilih();
            cariKandidatPenugasan();
        }));
    }

    async function cariKandidatPenugasan() {
        const hasil = document.getElementById('hasilOrganisasiPenugasan');
        if (!hasil || !window._penugasanAktif) return;
        const params = new URLSearchParams({
            role: roleEl.value || '',
            jenis_id: jenisEl.value || '',
            kab_kota_id: document.getElementById('userKabKota').value || '',
            cabor_id: caborEl.value || '',
            search: document.getElementById('cariOrganisasiPenugasan')?.value || '',
        });
        hasil.innerHTML = '<div class="p-2 text-muted">Memuat...</div>';
        try {
            const r = await fetch(`/api/v1/penugasan-organisasi/kandidat?${params}`, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            const j = await r.json();
            if (!r.ok) {
                hasil.innerHTML = `<div class="p-2 text-danger">${escHtml(j.message || 'Daftar organisasi tidak dapat dimuat.')}</div>`;
                return;
            }
            const daftar = j.data || [];
            hasil.innerHTML = daftar.length ? daftar.map(o => `
                <label class="d-flex align-items-start gap-2 px-2 py-1 border-bottom mb-0" style="cursor:pointer">
                    <input type="checkbox" class="form-check-input mt-1" data-pilih-org="${o.id}" data-nama="${escAttr(o.nama)}" ${window._penugasanMap.has(o.id) ? 'checked' : ''}>
                    <span><strong>${escHtml(o.nama)}</strong><br><span class="text-muted">${escHtml([o.bidang, o.cabor, o.kab_kota, o.skala].filter(Boolean).join(' · '))}</span></span>
                </label>`).join('')
                : '<div class="p-2 text-muted">Tidak ada organisasi yang sesuai cakupan akun ini. Lengkapi domain, cabor, atau wilayah terlebih dahulu.</div>';
            hasil.querySelectorAll('[data-pilih-org]').forEach(cb => cb.addEventListener('change', () => {
                const id = Number(cb.dataset.pilihOrg);
                cb.checked ? window._penugasanMap.set(id, cb.dataset.nama) : window._penugasanMap.delete(id);
                tampilkanPenugasanTerpilih();
            }));
        } catch (e) {
            hasil.innerHTML = '<div class="p-2 text-danger">Daftar organisasi tidak dapat dimuat.</div>';
        }
    }

    function segarkanPenugasan() {
        const r = roles.find(x => x.name === (roleEl.value || ''));
        window._penugasanAktif = !!(r && r.pakai_penugasan);
        document.getElementById('wrapPenugasan').style.display = window._penugasanAktif ? 'block' : 'none';
        tampilkanPenugasanTerpilih();
        clearTimeout(_timerPenugasan);
        _timerPenugasan = setTimeout(cariKandidatPenugasan, 250);
    }

    document.getElementById('cariOrganisasiPenugasan')?.addEventListener('input', () => {
        clearTimeout(_timerPenugasan);
        _timerPenugasan = setTimeout(cariKandidatPenugasan, 350);
    });

    const roleEl  = document.getElementById('userRole');
    const jenisEl = document.getElementById('userJenis');
    const caborEl = document.getElementById('userCabor');

    function cakupanRole(namaRole) {
        const r = roles.find(x => x.name === namaRole);
        // Role yang belum dipilih: ketiganya ditawarkan sebagai opsional agar
        // tidak ada dimensi yang tersembunyi tanpa sebab.
        return r ? r.cakupan : {jenis:'opsional', kab_kota:'opsional', cabor:'opsional'};
    }

    // Label dimensi yang tidak dipilih karena role menaunginya seluruhnya.
    // "Semua Bidang" bukan record domain: nilai yang terkirim tetap kosong dan
    // backend menentukannya dari role, bukan dari payload.
    const LABEL_SEMUA = { jenis: 'Semua Bidang', kab_kota: '—', cabor: '—' };
    const opsiAsli = new Map();

    function terapkanKebutuhan(wrapId, wajibId, selectEl, status, dimensi, c) {
        const wrap = document.getElementById(wrapId);
        const tanda = document.getElementById(wajibId);
        if (!opsiAsli.has(selectEl)) opsiAsli.set(selectEl, selectEl.innerHTML);

        // Nilai pilihan pengguna diingat supaya kembali bila role diganti lagi.
        if (!selectEl.dataset.dikunciRole) selectEl.dataset.nilaiDipilih = selectEl.value;

        wrap.style.display = 'block';
        tanda.style.display = status === 'wajib' ? 'inline' : 'none';

        if (status === 'semua' || status === 'tetap') {
            let label = LABEL_SEMUA[dimensi];
            let nilai = '';
            if (status === 'tetap') {
                nilai = String(c.nilai_tetap?.[dimensi] ?? '');
                const tmp = document.createElement('select');
                tmp.innerHTML = opsiAsli.get(selectEl);
                label = Array.from(tmp.options).find(o => o.value === nilai)?.text || nilai;
            }
            selectEl.innerHTML = `<option value="${escAttr(nilai)}" selected>${escHtml(label)}</option>`;
            selectEl.disabled = true;
            selectEl.required = false;
            selectEl.dataset.dikunciRole = '1';
            selectEl.title = status === 'tetap'
                ? 'Ditetapkan oleh role ini'
                : 'Role ini menaungi seluruh nilai; tidak perlu dipilih';
            return;
        }

        if (selectEl.dataset.dikunciRole) {
            selectEl.innerHTML = opsiAsli.get(selectEl);
            selectEl.value = selectEl.dataset.nilaiDipilih || '';
            delete selectEl.dataset.dikunciRole;
            selectEl.title = '';
        }
        selectEl.disabled = isReadOnly;
        selectEl.required = (status === 'wajib') && !isReadOnly;
    }

    function toggleScopes() {
        const c = cakupanRole(roleEl.value || '');

        terapkanKebutuhan('wrapJenis', 'wajibJenis', jenisEl, c.jenis, 'jenis', c);
        terapkanKebutuhan('wrapKabKota', 'wajibKab', document.getElementById('userKabKota'), c.kab_kota, 'kab_kota', c);
        terapkanKebutuhan('wrapCabor', 'wajibCabor', caborEl, c.cabor, 'cabor', c);

        // Daftar cabor mengikuti domain yang dipilih bila domainnya memang
        // mengenal cabor; tanpa domain, seluruh cabor ditawarkan. Cabor yang
        // dikunci role tidak disusun ulang.
        if (!caborEl.dataset.dikunciRole) {
            const jId = jenisEl.value || '';
            const tipeMap = { '1': 'olahraga_prestasi', '2': 'olahraga_masyarakat' };
            const nilaiCabor = caborEl.value;
            const daftar = tipeMap[jId] ? caborOpts.filter(c => c.tipe === tipeMap[jId]) : caborOpts;
            caborEl.innerHTML = '<option value="">-- Seluruh cabor --</option>' +
                daftar.map(c => `<option value="${c.id}" ${String(nilaiCabor)===String(c.id)?'selected':''}>${escHtml(c.nama)}</option>`).join('');
        }

        document.getElementById('ringkasanCakupan').innerHTML = ringkasanCakupan(roleEl.value || '', c);
        segarkanPenugasan();
    }

    function ringkasanCakupan(namaRole, c) {
        if (!namaRole) return 'Pilih role terlebih dahulu untuk melihat cakupan data yang akan diperoleh akun ini.';
        const r = roles.find(x => x.name === namaRole);
        if (r && r.superadmin) return '<strong>SuperAdmin</strong> — seluruh domain, wilayah, dan cabor, termasuk pengelolaan akun, role, dan tindakan reset keamanan.';
        const tetapJenis = () => {
            const j = (jenisOpts || []).find(x => String(x.id) === String(c.nilai_tetap?.jenis));
            return j ? j.nama : 'domain yang ditetapkan';
        };
        const bagian = [];
        bagian.push({
            wajib: 'hanya domain yang dipilih',
            opsional: 'domain yang dipilih bila diisi, seluruh domain bila dikosongkan',
            semua: '<strong>Semua Bidang</strong>',
            tetap: `hanya <strong>${escHtml(tetapJenis())}</strong> (ditetapkan role)`,
        }[c.jenis]);
        bagian.push({
            wajib: 'hanya kabupaten/kota yang dipilih',
            opsional: 'kabupaten/kota yang dipilih bila diisi, seluruh wilayah bila dikosongkan',
            semua: 'seluruh kabupaten/kota',
            tetap: 'wilayah yang ditetapkan role',
        }[c.kab_kota]);
        bagian.push({
            wajib: 'hanya cabor yang dipilih',
            opsional: 'cabor yang dipilih bila diisi, seluruh cabor bila dikosongkan',
            semua: 'seluruh cabor yang relevan',
            tetap: 'cabor yang ditetapkan role',
        }[c.cabor]);
        const baca = r && r.hanya_baca ? ' Role ini bersifat <strong>baca saja</strong>.' : '';
        const bukanAdmin = (c.jenis === 'semua')
            ? ' Cakupan lintas bidang <em>tidak</em> memberikan kewenangan mengelola akun, role, atau reset keamanan.'
            : '';
        return `<strong>${escHtml(namaRole)}</strong> — cakupan data: ${bagian.join('; ')}.${baca}${bukanAdmin}`;
    }

    if (roleEl)  roleEl.addEventListener('change', toggleScopes);
    // Wilayah dan cabor mengubah daftar organisasi yang sah ditugaskan.
    document.getElementById('userKabKota')?.addEventListener('change', segarkanPenugasan);
    caborEl?.addEventListener('change', segarkanPenugasan);
    if (jenisEl) jenisEl.addEventListener('change', toggleScopes);

    toggleScopes();
}

// ═══ DAFTAR ROLE (baca saja) ══════════════════════════════
// Batas fitur yang disengaja: role tidak dapat ditambah, diubah nama, atau
// dihapus dari sini, dan permission granular tidak ditampilkan sama sekali —
// tabel `permissions` kosong dan tidak ada pemeriksaan `can()` di backend,
// sehingga menampilkannya hanya menjanjikan pengaturan tanpa penegak.
// Yang ditampilkan adalah kewenangan yang benar-benar ditegakkan: route
// berpenjaga `role:...`, aturan baca-saja, dan cakupan data.

async function bukaDaftarRole() {
    let payload;
    try {
        const r = await fetch('/api/v1/roles', {
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            credentials: 'same-origin'
        });
        if (!r.ok) throw new Error('Daftar role tidak dapat dimuat.');
        payload = await r.json();
    } catch (e) {
        Swal.fire({icon: 'error', title: 'Gagal', text: e.message});
        return;
    }

    const roles = payload.data || [];
    const catatan = payload.catatan || {};

    const lencanaCakupan = (c) => {
        const peta = {jenis: 'Domain', kab_kota: 'Kab/Kota', cabor: 'Cabor'};
        const bagian = Object.entries(peta).map(([k, label]) => {
            if (c[k] === 'wajib') return `<span class="badge bg-danger-subtle text-danger border border-danger-subtle">${label}: wajib</span>`;
            if (c[k] === 'opsional') return `<span class="badge bg-light text-dark border">${label}: opsional</span>`;
            return `<span class="badge bg-light text-muted border">${label}: —</span>`;
        });
        return bagian.join(' ');
    };

    const baris = roles.map(r => `
        <tr>
            <td>
                <strong>${escHtml(r.name)}</strong>
                ${r.superadmin ? '<span class="badge bg-dark ms-1">SuperAdmin</span>' : ''}
                ${r.lintas_domain && !r.superadmin ? '<span class="badge bg-primary ms-1">Lintas domain</span>' : ''}
                ${r.hanya_baca ? '<span class="badge bg-secondary ms-1">Baca saja</span>' : ''}
            </td>
            <td class="text-center">${r.users_count}</td>
            <td>${lencanaCakupan(r.cakupan)}</td>
            <td>
                ${r.kewenangan_khusus.length
                    ? `<details><summary class="small text-primary" style="cursor:pointer">${r.kewenangan_khusus.length} endpoint khusus</summary>
                         <ul class="small mb-0 mt-1 ps-3">${r.kewenangan_khusus.map(k => `<li><code>${escHtml(k)}</code></li>`).join('')}</ul>
                       </details>`
                    : '<span class="text-muted small">Tidak ada endpoint yang dikhususkan untuk role ini</span>'}
            </td>
        </tr>`).join('');

    Swal.fire({
        title: 'Daftar Role dan Kewenangannya',
        width: '56rem',
        html: `
            <div class="text-start">
                <div class="alert alert-info small">
                    <div><strong>Batas fitur pengelolaan role.</strong></div>
                    <div>${escHtml(catatan.kelola_role || '')}</div>
                    <div class="mt-1">${escHtml(catatan.permission_granular || '')}</div>
                </div>
                <div class="table-responsive" style="max-height:52vh">
                    <table class="table table-sm table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Role</th>
                                <th class="text-center">Akun</th>
                                <th>Cakupan wajib</th>
                                <th>Kewenangan yang ditegakkan</th>
                            </tr>
                        </thead>
                        <tbody>${baris}</tbody>
                    </table>
                </div>
                <p class="small text-muted mb-0">
                    Penetapan role untuk sebuah akun dilakukan lewat tombol Edit pada daftar akun.
                </p>
            </div>`,
        confirmButtonText: 'Tutup'
    });
}

// ═══ TINDAKAN DUKUNGAN AKUN (SuperAdmin) ══════════════════
// Tombolnya hanya jalan pintas. Kewenangan, autentikasi ulang, pembatalan sesi,
// dan pencatatan audit seluruhnya dikerjakan server.

let _resetSedangBerjalan = false;

async function ambilAkun(id) {
    const r = await fetch(`/api/v1/users/${id}`, {
        headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        credentials: 'same-origin'
    });
    if (!r.ok) throw new Error('Akun tidak ditemukan atau sudah dihapus. Muat ulang daftar akun.');
    return r.json();
}

/**
 * Dialog konfirmasi yang menyebutkan akun sasaran secara jelas, lalu meminta
 * SuperAdmin mengautentikasi ulang dirinya.
 */
async function konfirmasiTindakanAkun(akun, judul, peringatanHtml, warna) {
    const hasil = await Swal.fire({
        title: judul,
        html: `
            <div class="text-start">
                <div class="alert alert-secondary py-2">
                    Akun sasaran:<br>
                    <strong>${escHtml(akun.name)}</strong><br>
                    <span class="text-muted">${escHtml(akun.username)}${akun.email ? ' · ' + escHtml(akun.email) : ''}</span>
                </div>
                ${peringatanHtml}
                <label class="form-label fw-bold mt-2">Alasan tindakan <span class="text-danger">*</span></label>
                <input id="swAlasan" class="form-control" placeholder="Contoh: permintaan lisan operator, terverifikasi via telepon">
                <label class="form-label fw-bold mt-3">Password Anda <span class="text-danger">*</span></label>
                <input id="swPassword" type="password" class="form-control" autocomplete="current-password">
                <label class="form-label fw-bold mt-3">Kode OTP Anda <span class="text-danger">*</span></label>
                <input id="swOtp" inputmode="numeric" maxlength="6" class="form-control" placeholder="6 angka">
            </div>`,
        icon: 'warning',
        confirmButtonColor: warna,
        showCancelButton: true,
        confirmButtonText: 'Lanjutkan',
        cancelButtonText: 'Batal',
        focusConfirm: false,
        preConfirm: () => {
            const alasan = document.getElementById('swAlasan').value.trim();
            const password = document.getElementById('swPassword').value;
            const otp = document.getElementById('swOtp').value.trim();
            if (!alasan) { Swal.showValidationMessage('Alasan tindakan wajib diisi.'); return false; }
            if (!password) { Swal.showValidationMessage('Password Anda wajib diisi.'); return false; }
            if (!/^\d{6}$/.test(otp)) { Swal.showValidationMessage('Kode OTP terdiri dari 6 angka.'); return false; }
            return {alasan, password, otp};
        }
    });

    return hasil.isConfirmed ? hasil.value : null;
}

async function kirimTindakanAkun(url, akun, isian) {
    const r = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            current_password: isian.password,
            one_time_password: isian.otp,
            alasan: isian.alasan,
            // Server menolak bila username sasaran sudah berubah sejak dialog
            // ini dibuka.
            konfirmasi_username: akun.username
        })
    });

    const body = await r.json().catch(() => ({}));

    if (!r.ok) {
        const pesan = body.errors
            ? Object.values(body.errors).flat().join('\n')
            : (body.message || 'Tindakan gagal diproses.');
        throw new Error(pesan);
    }

    return body;
}

async function resetMfaAkun(id) {
    if (_resetSedangBerjalan) return;
    try {
        const akun = await ambilAkun(id);
        const isian = await konfirmasiTindakanAkun(
            akun,
            'Reset MFA akun ini?',
            `<div class="alert alert-warning py-2 small mb-0">
                Secret MFA dan seluruh recovery code akun ini dihapus, dan sesi serta token lamanya dibatalkan.
                Password dan email <strong>tidak</strong> berubah. Pemiliknya wajib memasang MFA baru pada login berikutnya.
             </div>`,
            '#d97706'
        );
        if (!isian) return;

        _resetSedangBerjalan = true;
        const hasil = await kirimTindakanAkun(`/admin/users/${id}/reset-mfa`, akun, isian);
        await Swal.fire({icon: 'success', title: 'Selesai', text: hasil.message});
        reloadTable();
    } catch (e) {
        Swal.fire({icon: 'error', title: 'Gagal', text: e.message});
    } finally {
        _resetSedangBerjalan = false;
    }
}

async function resetPasswordAkun(id) {
    if (_resetSedangBerjalan) return;
    try {
        const akun = await ambilAkun(id);
        const isian = await konfirmasiTindakanAkun(
            akun,
            'Reset password akun ini?',
            `<div class="alert alert-warning py-2 small mb-0">
                Password sementara acak dibuat untuk akun ini dan hanya ditampilkan sekali.
                Sesi serta token lamanya dibatalkan, dan pemiliknya wajib mengganti password sebelum membuka fitur pendataan.
                MFA <strong>tidak</strong> ikut direset.
             </div>`,
            '#dc2626'
        );
        if (!isian) return;

        _resetSedangBerjalan = true;
        const hasil = await kirimTindakanAkun(`/admin/users/${id}/reset-password`, akun, isian);

        await Swal.fire({
            icon: 'success',
            title: 'Password sementara dibuat',
            html: `
                <p class="text-start small">${escHtml(hasil.message)}</p>
                <div class="input-group">
                    <input id="pwSementara" class="form-control text-center fw-bold" readonly value="${escAttr(hasil.password_sementara)}">
                    <button class="btn btn-outline-secondary" type="button" onclick="salinPasswordSementara()">Salin</button>
                </div>
                <p class="text-danger small mt-2 mb-0">Password ini tidak dapat ditampilkan ulang. Sampaikan melalui kanal tepercaya, jangan lewat pesan terbuka.</p>`,
            confirmButtonText: 'Sudah saya catat'
        });

        reloadTable();
    } catch (e) {
        Swal.fire({icon: 'error', title: 'Gagal', text: e.message});
    } finally {
        _resetSedangBerjalan = false;
    }
}

function salinPasswordSementara() {
    const el = document.getElementById('pwSementara');
    if (!el) return;
    el.select();
    navigator.clipboard?.writeText(el.value);
}

function escHtml(t) {
    return String(t ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function escAttr(t) {
    return escHtml(t ?? '');
}

/** Menempelkan pesan galat validasi pada field yang bermasalah. */
function tampilkanGalatField(errors) {
    document.querySelectorAll('#crudForm .is-invalid').forEach(el => el.classList.remove('is-invalid'));
    document.querySelectorAll('#crudForm [data-feedback]').forEach(el => el.textContent = '');

    let pertama = null;
    Object.entries(errors || {}).forEach(([field, pesan]) => {
        const teks = Array.isArray(pesan) ? pesan.join(' ') : String(pesan);
        const input = document.querySelector(`#crudForm [name="${field}"]:not([type="hidden"])`);
        const box = document.querySelector(`#crudForm [data-feedback="${field}"]`);
        if (box) box.textContent = teks;
        if (input) {
            input.classList.add('is-invalid');
            if (!pertama) pertama = input;
        }
    });

    if (pertama) pertama.focus();
    return !!pertama;
}

async function buildOperatorTabs(data) {
    const isRO = _isViewMode;
    const tab0 = document.getElementById('tabSection_0');
    const skalaOpts = _skalaCache || [];
    const caborOpts = _caborCache || [];
    const kabOpts = _kabKotaCache || [];
    
    // Daftar role dibaca dari tabel `roles` (id sungguhan), sama seperti
    // halaman User & Role.
    const rolesOpts = _rolesCache || [];

    tab0.innerHTML = `
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-bold">NIK <span class="text-danger">*</span></label>
                <input type="text" name="nik" class="form-control" value="${data?.nik||''}" required maxlength="16" pattern="[0-9]{16}" title="NIK harus 16 digit angka" ${isRO?'disabled':''}>
                <small class="text-muted">16 digit angka</small>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                <input type="text" name="nama" class="form-control" value="${data?.nama||''}" required ${isRO?'disabled':''}>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">NIP <small class="text-muted">(Opsional)</small></label>
                <input type="text" name="nip" class="form-control" value="${data?.nip||''}" maxlength="18" ${isRO?'disabled':''}>
                <small class="text-muted">Maks 18 karakter</small>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Jabatan <span class="text-danger">*</span></label>
                <input type="text" name="jabatan" class="form-control" value="${data?.jabatan||''}" required ${isRO?'disabled':''}>
            </div>
            <div class="col-md-12"><hr></div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Role <span class="text-danger">*</span></label>
                <select name="role_id" id="opRole" class="form-select" required ${isRO?'disabled':''}>
                    <option value="">-- Pilih Role --</option>
                    ${rolesOpts.map(r=>`<option value="${r.id}" ${String(data?.role_id)===String(r.id)?'selected':''}>${escHtml(r.name)}</option>`).join('')}
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Skala <span class="text-danger">*</span></label>
                <select name="skala_id" id="opSkala" class="form-select" required ${isRO?'disabled':''}>
                    <option value="">-- Pilih Skala --</option>
                    ${skalaOpts.map(s=>`<option value="${s.id}" ${data?.skala_id===s.id?'selected':''}>${s.nama}</option>`).join('')}
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Cabor <small class="text-muted">(Opsional)</small></label>
                <select name="cabor_id" class="form-select" ${isRO?'disabled':''}>
                    <option value="">-- Tidak Ada --</option>
                    ${caborOpts.map(c=>`<option value="${c.id}" ${data?.cabor_id===c.id?'selected':''}>${c.nama}</option>`).join('')}
                </select>
            </div>
            <div class="col-md-6" id="wrapOpKabKota" style="display:none;">
                <label class="form-label fw-bold text-success">Kab/Kota <span class="text-danger">*</span></label>
                <select name="kabkota_id" id="opKabKota" class="form-select" ${isRO?'disabled':''}>
                    <option value="">-- Pilih Kab/Kota --</option>
                    ${kabOpts.map(k=>`<option value="${k.id}" ${data?.kabkota_id===k.id?'selected':''}>${k.name}</option>`).join('')}
                </select>
            </div>
            <div class="col-md-12"><hr></div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Email <small class="text-muted">(Opsional)</small></label>
                <input type="email" name="email" class="form-control" value="${data?.email||''}" ${isRO?'disabled':''}>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">No. Telepon <small class="text-muted">(Opsional)</small></label>
                <input type="text" name="no_telp" class="form-control" value="${data?.no_telp||''}" maxlength="20" ${isRO?'disabled':''}>
            </div>
        </div>
    `;

    // Fetch role IDs from API (Spatie roles table)
    try {
        const resp = await fetch('/api/v1/peran?all', {headers:{'Accept':'application/json','X-CSRF-TOKEN':csrfToken}});
    } catch(e) {}

    // Set role_id values by fetching roles from roles table
    const roleSelect = document.getElementById('opRole');
    if (roleSelect) {
        try {
            // Fetch Spatie roles
            const rr = await fetch('/api/v1/public/peran', {headers:{'Accept':'application/json'}}).catch(()=>null);
        } catch(e) {}
        // We need to populate role_id correctly — use data-attribute approach
        // Fetch roles table to get IDs
        // Since roles table is from Spatie, we'll query users endpoint or rely on known IDs
        // Actually, just set value from data.role_id for options
        roleSelect.querySelectorAll('option[data-role-name]').forEach(async (opt, idx) => {
            // For now, set the value based on index — we'll fix this with actual role IDs
        });
    }

    // Actually, let's fetch the Spatie roles to populate IDs correctly
    try {
        const rolesResp = await fetch('/api/v1/operators?per_page=1', {headers:{'Accept':'application/json','X-CSRF-TOKEN':csrfToken}});
    } catch(e) {}
    
    // Simple approach: Load roles from a dedicated endpoint or use Spatie role names
    // We'll use a workaround: fetch all roles via the existing API structure
    // The role_id in operators references roles.id from Spatie
    // Let's populate via a simple fetch
    try {
        const rolesRaw = await fetch('/api/v1/skala', {headers:{'Accept':'application/json','X-CSRF-TOKEN':csrfToken}});
        // Actually, we need the roles table data. Let's add inline from existing PAGES config
    } catch(e) {}

    // Populate role_id select with actual role IDs from Spatie by fetching roles from DB
    // We'll enhance this: build role options with ID
    if (roleSelect) {
        try {
            const rrr = await fetch('/api/v1/roles', {headers:{'Accept':'application/json','X-CSRF-TOKEN':csrfToken}}).catch(()=>null);
            if (rrr && rrr.ok) {
                const rolesData = await rrr.json();
                const allRoles = rolesData.data || rolesData;
                roleSelect.innerHTML = '<option value="">-- Pilih Role --</option>' +
                    allRoles.map(r => `<option value="${r.id}" ${data?.role_id===r.id?'selected':''}>${r.name}</option>`).join('');
            }
        } catch(e) {
            // Fallback: use role name options with manual mapping
        }
    }

    // Conditional Kab/Kota based on Skala
    const skalaEl = document.getElementById('opSkala');
    const wrapOpKab = document.getElementById('wrapOpKabKota');
    function toggleOpKabKota() {
        const selectedSkala = skalaEl?.options[skalaEl.selectedIndex]?.text || '';
        const isDaerah = selectedSkala.toLowerCase() === 'daerah';
        if (wrapOpKab) wrapOpKab.style.display = isDaerah ? 'block' : 'none';
    }
    if (skalaEl) skalaEl.addEventListener('change', toggleOpKabKota);
    toggleOpKabKota();
}

async function submitMultiTabForm() {
    const formEl = document.getElementById('crudForm');

    if (pageSlug === 'orang') {
        const formData = new FormData();
        ['nik','nama','tgl_lahir','gender','gol_darah','tinggi','berat','disabilitas','jenis_disabilitas','telp','alamat','domisili_id','is_active']
            .forEach(k=>{ const el=formEl.querySelector(`[name="${k}"]`); if(el && el.value) formData.append(k, el.value); });
            
        const fotoEl = formEl.querySelector('[name="foto"]');
        if (fotoEl && fotoEl.files.length > 0) formData.append('foto', fotoEl.files[0]);

        const statusRows = document.querySelectorAll('[id^="statusRow_"]');
        const statusItems = [];
        statusRows.forEach(row => {
            const rowIdx = row.dataset.idx;
            const jenisId = row.querySelector(`[name="s_jenis_${rowIdx}"]`)?.value;
            const peranId = row.querySelector(`[name="s_peran_${rowIdx}"]`)?.value;
            const id = row.querySelector(`[name="status_id_${rowIdx}"]`)?.value;
            if (!jenisId || !peranId) return;
            
            statusItems.push({
                jenis_id:   jenisId,
                peran_id:   peranId,
                cabor_id:   row.querySelector(`[name="s_cabor_${rowIdx}"]`)?.value || null,
                skala_id:   row.querySelector(`[name="s_skala_${rowIdx}"]`)?.value || null,
                id_sitenor: row.querySelector(`[name="s_sitenor_${rowIdx}"]`)?.value || null,
                sertifikat_profesi: row.querySelector(`[name="s_sertifikat_${rowIdx}"]`)?.value || null,
                is_active: true,
                id: id ? parseInt(id) : null
            });
        });
        
        // Orang BARU disimpan bersama status awalnya dalam satu permintaan dan
        // satu transaksi, supaya tidak pernah ada orang tanpa status yang
        // hilang dari pandangan pembuatnya (atau terlihat oleh akun lain).
        // Saat MENGUBAH, status tetap disimpan lewat endpoint batch khusus
        // beserta otorisasi jenis/cabor-nya sendiri.
        if (!editingId) {
            formData.append('status_items', JSON.stringify(statusItems.map(({id, is_active, ...isi}) => isi)));
        }

        if (editingId) formData.append('_method', 'PUT');

        const api = '/api/v1/orang';
        const r = await fetch(editingId?`${api}/${editingId}`:api, {
            method: 'POST',
            headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'},
            body: formData
        });

        if (!r.ok) { const e=await r.json(); Swal.fire({icon:'error',title:'Gagal',html:e.errors?Object.values(e.errors).flat().join('<br>'):e.message}); return; }
        const saved = await r.json();

        const orangId = editingId || saved?.id;

        // Batch kosong tidak dikirim: endpoint menolaknya, dan mengirim daftar
        // kosong berarti menghapus status yang sudah ada hanya karena tabnya
        // tidak diisi.
        if (editingId && orangId && statusItems.length) {
            const rs = await fetch(`/api/v1/orang/${orangId}/status/batch`, {
                method: 'POST',
                headers: {'X-CSRF-TOKEN':csrfToken,'Content-Type':'application/json','Accept':'application/json'},
                body: JSON.stringify({ items: statusItems })
            });

            if (!rs.ok) {
                const e = await rs.json().catch(()=>({}));
                // Data pribadinya sudah tersimpan, jadi pesannya harus jujur:
                // yang gagal hanya bagian statusnya.
                Swal.fire({
                    icon: 'warning',
                    title: 'Data orang tersimpan, status gagal',
                    html: e.errors ? Object.values(e.errors).flat().join('<br>') : (e.message || 'Status orang gagal disimpan.')
                });
                reloadTable();
                return;
            }
        }

        bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
        toast('success', editingId?'Data orang diperbarui':'Orang berhasil ditambahkan');
        reloadTable();

    } else if (pageSlug === 'prasarana') {
        const formData = new FormData(formEl);
        const data = {};
        ['nama','lokasi_id','alamat','pengelola','kapasitas','narahubung','telp_narahubung','keterangan','latitude','longitude','jenis_id','kategori','standar']
            .forEach(k=>{ const v=formData.get(k); if(v!==null) data[k]=v; });
        data.cabor_ids = formData.getAll('cabor_ids[]').map(Number).filter(Boolean);

        // Fasilitas
        const fasRows = document.querySelectorAll('[id^="fasRow_"]');
        const fasilitas = [];
        fasRows.forEach(row=>{
            const idx=row.id.split('_')[1];
            const nama=row.querySelector(`[name="fas_nama_${idx}"]`)?.value;
            if(!nama) return;
            fasilitas.push({
                id:       row.querySelector(`[name="fas_id_${idx}"]`)?.value||null,
                nama,
                jumlah:   parseInt(row.querySelector(`[name="fas_jumlah_${idx}"]`)?.value)||1,
                kondisi:  row.querySelector(`[name="fas_kondisi_${idx}"]`)?.value||'Baik',
                keterangan:row.querySelector(`[name="fas_keterangan_${idx}"]`)?.value||null,
            });
        });
        data.fasilitas = fasilitas;

        const api='/api/v1/prasarana';
        const r=await fetch(editingId?`${api}/${editingId}`:api,{
            method:editingId?'PUT':'POST',
            headers:{'X-CSRF-TOKEN':csrfToken,'Content-Type':'application/json','Accept':'application/json'},
            body:JSON.stringify(data)
        });

        if (r.ok) {
            const saved = await r.json();
            // Upload foto jika ada
            const fotoFiles = document.getElementById('fotoUpload')?.files;
            if (fotoFiles?.length) {
                const fd=new FormData();
                Array.from(fotoFiles).forEach(f=>fd.append('fotos[]',f));
                await fetch(`/api/v1/prasarana/${saved.id}/foto`,{method:'POST',headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'},body:fd});
            }
            bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
            toast('success',editingId?'Prasarana diperbarui':'Prasarana berhasil ditambahkan');
            reloadTable();
        } else {
            const e=await r.json();
            Swal.fire({icon:'error',title:'Gagal',html:e.errors?Object.values(e.errors).flat().join('<br>'):e.message});
        }

    } else if (pageSlug === 'events') {
        const formData = new FormData(formEl);
        const data = {};
        ['kab_kota_id','nama','jenis_id','jenis_event','skala_id','penyelenggara','lokasi_kegiatan','tanggal_mulai','tanggal_selesai','status','disabilitas']
            .forEach(k=>{ const v=formData.get(k); if(v) data[k]=v; });
        data.cabor_ids = formData.getAll('cabor_ids[]').map(Number).filter(Boolean);

        const api='/api/v1/events';
        const r=await fetch(editingId?`${api}/${editingId}`:api,{
            method:editingId?'PUT':'POST',
            headers:{'X-CSRF-TOKEN':csrfToken,'Content-Type':'application/json','Accept':'application/json'},
            body:JSON.stringify(data)
        });
        if (r.ok) {
            bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
            toast('success',editingId?'Event diperbarui':'Event berhasil dibuat');
            reloadTable();
        } else {
            const e=await r.json();
            Swal.fire({icon:'error',title:'Gagal',html:e.errors?Object.values(e.errors).flat().join('<br>'):e.message});
        }
    } else if (pageSlug === 'sarana') {
        const formData = new FormData(formEl);
        if (editingId) formData.append('_method', 'PUT');

        const api = '/api/v1/sarana';
        const url = editingId ? `${api}/${editingId}` : api;

        const r = await fetch(url, {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json'},
            body: formData
        });

        if (r.ok) {
            bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
            toast('success', editingId ? 'Sarana diperbarui' : 'Sarana berhasil ditambahkan');
            reloadTable();
        } else {
            const e = await r.json();
            Swal.fire({icon: 'error',title: 'Gagal Menyimpan',html: e.errors ? Object.values(e.errors).flat().join('<br>') : (e.message || 'Gagal menyimpan')});
        }
    } else if (pageSlug === 'organisasi') {
        const formData = new FormData(formEl);
        if (editingId) formData.append('_method', 'PUT');

        const api = '/api/v1/organisasi';
        const url = editingId ? `${api}/${editingId}` : api;

        const r = await fetch(url, {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json'},
            body: formData
        });

        if (r.ok) {
            bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
            toast('success', editingId ? 'Organisasi diperbarui' : 'Organisasi berhasil ditambahkan');
            reloadTable();
        } else {
            const e = await r.json();
            Swal.fire({icon: 'error',title: 'Gagal Menyimpan',html: e.errors ? Object.values(e.errors).flat().join('<br>') : (e.message || 'Gagal menyimpan')});
        }
    } else if (pageSlug === 'users') {
        const fd = new FormData(formEl);
        const data = Object.fromEntries(fd);

        // Switch "Status Aktif" mengirim dua nilai (hidden 0 + checkbox 1);
        // yang benar adalah yang terakhir, jadi dibaca eksplisit di sini.
        // Tanpa ini, switch yang dimatikan tidak pernah sampai ke server dan
        // akun tidak dapat dinonaktifkan.
        data.is_active = fd.getAll('is_active').pop() === '1';

        // Penugasan organisasi dikirim utuh bagi role organisasi; role lain
        // mengirim daftar kosong sehingga penugasan lamanya dilepas.
        data.organisasi_ids = window._penugasanAktif ? Array.from((window._penugasanMap || new Map()).keys()) : [];

        if (editingId && !data.password) delete data.password;

        // Ketiga dimensi cakupan selalu dikirim. String kosong dinormalkan
        // menjadi NULL oleh backend, dan dimensi yang tidak dipakai role
        // dikosongkan di sana juga — bukan ditebak dari potongan nama role
        // seperti sebelumnya, yang membuat Admin Bidang Provinsi tidak pernah
        // dapat diberi domain.
        ['jenis_id', 'kab_kota_id', 'cabor_id'].forEach(k => {
            if (!(k in data)) data[k] = '';
        });

        const api = '/api/v1/users';
        const url = editingId ? `${api}/${editingId}` : api;

        const r = await fetch(url, {
            method: editingId ? 'PUT' : 'POST',
            headers: {'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify(data)
        });

        if (r.ok) {
            bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
            toast('success', editingId ? 'User diperbarui' : 'User berhasil ditambahkan');
            reloadTable();
        } else {
            const e = await r.json().catch(() => ({}));
            // Pesan ditempelkan pada field yang bermasalah; dialog hanya dipakai
            // bila galatnya tidak menunjuk field mana pun.
            const adaField = tampilkanGalatField(e.errors);
            if (!adaField) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Menyimpan',
                    html: e.errors ? Object.values(e.errors).flat().join('<br>') : (e.message || 'Gagal menyimpan')
                });
            }
        }
    } else if (pageSlug === 'operators') {
        const data = Object.fromEntries(new FormData(formEl));

        // Clean empty optional fields
        if (!data.cabor_id) delete data.cabor_id;
        if (!data.user_id) delete data.user_id;
        
        // Check skala — if not Daerah, remove kabkota_id
        const skalaEl = document.getElementById('opSkala');
        const selectedSkala = skalaEl?.options[skalaEl.selectedIndex]?.text || '';
        if (selectedSkala.toLowerCase() !== 'daerah') delete data.kabkota_id;

        const api = '/api/v1/operators';
        const url = editingId ? `${api}/${editingId}` : api;
        
        const r = await fetch(url, {
            method: editingId ? 'PUT' : 'POST',
            headers: {'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify(data)
        });

        if (r.ok) {
            bootstrap.Modal.getInstance(document.getElementById('formModal'))?.hide();
            toast('success', editingId ? 'Operator diperbarui' : 'Operator berhasil ditambahkan');
            reloadTable();
        } else {
            const e = await r.json();
            Swal.fire({icon: 'error',title: 'Gagal Menyimpan',html: e.errors ? Object.values(e.errors).flat().join('<br>') : (e.message || 'Gagal menyimpan')});
        }
    }
}

// ═══ VIEW ROW (read-only detail) ═════════════════════════
/**
 * Detail katalog prasarana: informasi umum venue dengan kolom yang sama
 * dengan detail publik (tanpa narahubung/telepon/dokumen internal). Dipakai
 * untuk baris di luar cakupan kelola akun; tidak ada tombol tulis di sini.
 */
async function bukaDetailKatalogPrasarana(id) {
    let d;
    try {
        const r = await fetch(`/api/v1/prasarana/katalog/${id}`, {headers:{'Accept':'application/json'}});
        if (!r.ok) throw new Error();
        d = await r.json();
    } catch (e) { toast('error', 'Detail prasarana gagal dimuat'); return; }

    const baris = (label, nilai) => (nilai === null || nilai === undefined || nilai === '') ? ''
        : `<tr><th class="text-muted fw-normal small pe-3" style="width:38%">${escHtml(label)}</th><td>${escHtml(String(nilai))}</td></tr>`;
    const cabor = (d.cabors||[]).map(c => `<span class="badge bg-success bg-opacity-10 text-success me-1 mb-1">${escHtml(c.nama)}</span>`).join('') || '<span class="text-muted">-</span>';
    const fasilitas = (d.fasilitas||[]).length
        ? `<ul class="small mb-0 ps-3">${d.fasilitas.map(f => `<li>${escHtml(f.nama)}${f.jumlah ? ' (' + escHtml(String(f.jumlah)) + ')' : ''}${f.kondisi ? ' — ' + escHtml(f.kondisi) : ''}</li>`).join('')}</ul>`
        : '<span class="text-muted small">Belum ada data fasilitas</span>';
    const foto = (d.fotos||[]).slice(0, 6).map(f => `<img src="${escAttr(f.url)}" alt="${escAttr(f.deskripsi || d.nama)}" class="rounded border me-1 mb-1" style="width:96px;height:72px;object-fit:cover" loading="lazy">`).join('');
    const peta = (d.latitude !== null && d.longitude !== null)
        ? `<a class="small" href="https://www.openstreetmap.org/?mlat=${encodeURIComponent(d.latitude)}&mlon=${encodeURIComponent(d.longitude)}#map=16/${encodeURIComponent(d.latitude)}/${encodeURIComponent(d.longitude)}" target="_blank" rel="noopener"><i class="bi bi-geo-alt me-1"></i>Lihat di peta</a>` : '';

    Swal.fire({
        title: escHtml(d.nama),
        width: 720,
        showCloseButton: true,
        confirmButtonText: 'Tutup',
        html: `
            <div class="text-start">
                <div class="alert alert-light border small py-2"><i class="bi bi-eye me-1"></i>Katalog baca saja — informasi umum venue.
                    ${d.dapat_dikelola ? '' : 'Prasarana ini berada di luar cakupan kelola akun Anda.'}</div>
                ${foto ? `<div class="mb-2">${foto}</div>` : ''}
                <table class="table table-sm mb-2"><tbody>
                    ${baris('Lokasi', d.lokasi)}${baris('Bidang', d.bidang)}${baris('Kategori', d.kategori)}
                    ${baris('Standar', d.standar)}${baris('Pengelola', d.pengelola)}${baris('Kapasitas', d.kapasitas)}
                    ${baris('Alamat', d.alamat)}${baris('Keterangan', d.keterangan)}
                </tbody></table>
                <div class="mb-2"><div class="small text-muted mb-1">Cabang olahraga terkait</div>${cabor}</div>
                <div class="mb-2"><div class="small text-muted mb-1">Fasilitas</div>${fasilitas}</div>
                ${peta}
            </div>`
    });
}

async function viewRow(id) {
    const cfg = PAGES[pageSlug];
    try {
        const r = await fetch(`${cfg.api}/${id}`, {headers:{'Accept':'application/json','X-CSRF-TOKEN':csrfToken}});
        if (!r.ok) throw new Error('Gagal memuat data');
        const data = await r.json();
        editingId = null;
        _isViewMode = true;
        const header = document.querySelector('#formModal .modal-header');
        header.className = 'modal-header text-white bg-info bg-gradient';
        
        // Custom View for Orang, Prasarana, & Sarana
        if (pageSlug === 'orang') {
            await buildOrangReportView(data);
            new bootstrap.Modal(document.getElementById('formModal')).show();
        } else if (pageSlug === 'prasarana') {
            await buildPrasaranaReportView(data);
            new bootstrap.Modal(document.getElementById('formModal')).show();
        } else if (pageSlug === 'sarana') {
            await buildSaranaReportView(data);
            new bootstrap.Modal(document.getElementById('formModal')).show();
        } else if (pageSlug === 'users') {
            await buildUserTabs(data);
            new bootstrap.Modal(document.getElementById('formModal')).show();
        } else if (pageSlug === 'operators') {
            await buildOperatorTabs(data);
            new bootstrap.Modal(document.getElementById('formModal')).show();
        } else if (pageSlug === 'organisasi') {
            await buildOrganisasiReportView(data);
            new bootstrap.Modal(document.getElementById('formModal')).show();
        } else if (pageSlug === 'events') {
            await buildEventReportView(data);
            new bootstrap.Modal(document.getElementById('formModal')).show();
        } else if (cfg.multiTab) {
            await editRow(id);
        } else {
            editingId = id;
            await editRow(id);
        }
        setTimeout(() => {
            document.querySelectorAll('#formFields input, #formFields select, #formFields textarea').forEach(el => el.disabled = true);
            document.getElementById('btnSave').style.display = 'none';
            document.getElementById('formModalTitle').innerHTML = '<i class="bi bi-eye me-2"></i>Detail Data';
            
            // Hide action buttons in view mode
            document.querySelectorAll('#formFields .btn-outline-primary, #formFields .btn-outline-success, #formFields .btn-outline-warning, #formFields .btn-action.danger, #formFields .remove-row').forEach(el => el.style.display = 'none');
            
            // Hide file upload forms
            document.querySelectorAll('#formFields input[type="file"]').forEach(el => {
                const parent = el.closest('.mb-3');
                if (parent) parent.style.display = 'none';
                else el.style.display = 'none';
            });
            
            _isViewMode = false;
        }, 300);
    } catch(e) {
        toast('error', e.message);
    }
}

// ═══ IMPORT MODAL ════════════════════════════════════════
function openImportModal() {
    const cfg = PAGES[pageSlug];
    // Reset modal steps
    document.getElementById('importStep1').style.display = '';
    document.getElementById('importStep2').style.display = 'none';
    document.getElementById('importStep3').style.display = 'none';
    document.getElementById('btnDoImport').style.display = '';
    document.getElementById('importFile').value = '';

    // Build reference data buttons
    const refGroup = document.getElementById('importRefBtnGroup');
    const refContainer = document.getElementById('importRefButtons');
    refGroup.innerHTML = '';
    if (cfg.refData && cfg.refData.length) {
        refContainer.style.display = '';
        cfg.refData.forEach(ref => {
            refGroup.insertAdjacentHTML('beforeend',
                `<button type="button" class="btn btn-outline-dark btn-sm" onclick="showRefData('${ref.label}','${ref.cache}','${ref.nameField}')">
                    <i class="bi bi-table me-1"></i>${ref.label}
                </button>`);
        });
    } else {
        refContainer.style.display = 'none';
    }

    new bootstrap.Modal(document.getElementById('importModal')).show();
}

function downloadTemplate() {
    const typeMap = {
        orang:'orang', prasarana:'prasarana', events:'events', organisasi:'organisasi', sarana:'sarana',
        sekolah:'sekolah', ekstrakurikuler:'ekstrakurikuler', 'master-jenis-ekstrakurikuler':'master-jenis-ekstrakurikuler'
    };
    const type = typeMap[pageSlug];
    if (!type) { toast('error','Template tidak tersedia'); return; }
    window.location.href = `/api/v1/template/${type}`;
}

function showRefData(label, cacheName, nameField) {
    const cache = window[cacheName];
    if (!cache || !cache.length) { toast('info','Data referensi belum dimuat'); return; }
    document.getElementById('refDataTitle').innerHTML = `<i class="bi bi-book me-2"></i>Referensi: ${label}`;
    const tbody = document.getElementById('refDataBody');
    tbody.innerHTML = cache.map(item =>
        `<tr><td>${item.id}</td><td>${item[nameField] || item.nama || item.name || '-'}</td></tr>`
    ).join('');
    new bootstrap.Modal(document.getElementById('refDataModal')).show();
}

async function doImport() {
    const file = document.getElementById('importFile').files[0];
    if (!file) { toast('error','Pilih file Excel terlebih dahulu'); return; }

    const typeMap = {
        orang:'orang', prasarana:'prasarana', events:'events', organisasi:'organisasi', sarana:'sarana',
        sekolah:'sekolah', ekstrakurikuler:'ekstrakurikuler', 'master-jenis-ekstrakurikuler':'master-jenis-ekstrakurikuler'
    };
    const type = typeMap[pageSlug];
    if (!type) { toast('error','Import tidak tersedia untuk halaman ini'); return; }

    // Show progress
    document.getElementById('importStep1').style.display = 'none';
    document.getElementById('importStep2').style.display = '';
    document.getElementById('btnDoImport').style.display = 'none';
    const progressBar = document.getElementById('importProgressBar');
    const progressText = document.getElementById('importProgressText');
    progressBar.style.width = '30%';
    progressText.textContent = 'Mengupload file...';

    const fd = new FormData();
    fd.append('file', file);

    try {
        progressBar.style.width = '60%';
        progressText.textContent = 'Memproses data...';

        const r = await fetch(`/api/v1/import/${type}`, {
            method:'POST', headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}, body:fd
        });
        const j = await r.json();

        progressBar.style.width = '100%';

        // Show results
        document.getElementById('importStep2').style.display = 'none';
        document.getElementById('importStep3').style.display = '';

        const summary = document.getElementById('importResultSummary');
        const detail = document.getElementById('importResultDetail');

        if (r.ok) {
            summary.innerHTML = `
                <div class="alert alert-${j.gagal > 0 ? 'warning' : 'success'} py-3">
                    <h6 class="mb-2"><i class="bi bi-check-circle me-1"></i>Import Selesai!</h6>
                    <div class="d-flex gap-4">
                        <div><strong class="fs-4 text-success">${j.berhasil}</strong><br><small>Berhasil</small></div>
                        <div><strong class="fs-4 text-danger">${j.gagal}</strong><br><small>Gagal</small></div>
                        <div><strong class="fs-4 text-primary">${j.total}</strong><br><small>Total</small></div>
                    </div>
                </div>`;

            if (j.detail_gagal && j.detail_gagal.length) {
                detail.innerHTML = `
                    <div class="alert alert-danger py-2 mb-2"><strong><i class="bi bi-exclamation-triangle me-1"></i>Detail Data Gagal</strong></div>
                    <table class="table table-sm table-bordered">
                        <thead class="table-danger"><tr><th style="width:50px">No</th><th style="width:60px">Baris</th><th>Data</th><th>Alasan</th></tr></thead>
                        <tbody>${j.detail_gagal.map((g,i) =>
                            `<tr><td>${i+1}</td><td>${g.baris}</td><td class="small">${Object.entries(g.data||{}).map(([k,v])=>`${k}: ${v||'-'}`).join(', ')}</td><td class="text-danger small">${g.alasan}</td></tr>`
                        ).join('')}</tbody>
                    </table>`;
            }
            reloadTable();
        } else {
            summary.innerHTML = `<div class="alert alert-danger py-3"><h6><i class="bi bi-x-circle me-1"></i>Error</h6>${j.message||'Terjadi kesalahan'}</div>`;
        }
    } catch(e) {
        document.getElementById('importStep2').style.display = 'none';
        document.getElementById('importStep3').style.display = '';
        document.getElementById('importResultSummary').innerHTML = `<div class="alert alert-danger">Error: ${e.message}</div>`;
    }
}

// ═══ EXPORT MODAL ════════════════════════════════════════
function openExportModal() {
    const cfg = PAGES[pageSlug];
    const container = document.getElementById('exportFilterFields');
    container.innerHTML = '';

    // Build export filter fields from page's filter config
    if (cfg.filters && cfg.filters.length) {
        cfg.filters.forEach(f => {
            // Dimensi yang terkunci cakupan akun hanya menawarkan nilai akun;
            // ekspor tetap disaring backend walau kunci ini dilewati.
            const nilaiKunci = kunciCakupan(f.name);
            const terkunci = nilaiKunci !== null && nilaiKunci !== undefined;
            let options = '';
            if (f.options) {
                options = f.options.map(o => `<option value="${o.v}">${o.l}</option>`).join('');
            } else if (f.cache && window[f.cache]) {
                options = window[f.cache]
                    .filter(item => !terkunci || String(item[f.optionKey||'id']) === String(nilaiKunci))
                    .map(item => `<option value="${item[f.optionKey||'id']}" ${terkunci?'selected':''}>${item[f.optionLabel||'nama']}</option>`)
                    .join('');
            }
            container.insertAdjacentHTML('beforeend', `
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">${f.label}</label>
                    <select class="form-select form-select-sm" id="export_${f.name}" ${terkunci?'disabled title="Dikunci sesuai cakupan akun Anda"':''}>
                        ${terkunci?'':'<option value="">— Semua —</option>'}${options}
                    </select>
                </div>`);
        });
    } else {
        container.innerHTML = '<p class="text-muted small">Tidak ada filter. Semua data akan di-export.</p>';
    }

    new bootstrap.Modal(document.getElementById('exportModal')).show();
}

function doExport() {
    const cfg = PAGES[pageSlug];
    const typeMap = {
        orang:'orang', prasarana:'prasarana', events:'events', organisasi:'organisasi',
        informasi:'informasi', pengumuman:'pengumuman', users:'users', 'log-sistem':'log-sistem'
    };
    const type = typeMap[pageSlug];
    if (!type) { toast('error','Export tidak tersedia'); return; }

    const params = new URLSearchParams();
    if (cfg.filters) {
        cfg.filters.forEach(f => {
            const el = document.getElementById(`export_${f.name}`);
            if (el && el.value) params.set(f.name, el.value);
        });
    }

    window.location.href = `/api/v1/export/${type}?${params}`;
    bootstrap.Modal.getInstance(document.getElementById('exportModal'))?.hide();
    toast('success', 'Download dimulai...');
}

// ═══ CUSTOM VIEW UNTUK DATA ORANG (CV STYLE) ══════════════
async function buildOrangReportView(data) {
    document.getElementById('modalTabs').style.setProperty('display','none','important');
    const container = document.getElementById('formFields');
    container.className = "modal-body py-4 bg-light";
    document.getElementById('btnSave').style.display = 'none';

    // Data List
    const statusList = data.status_list || data.statusList || [];
    const riwayatList = data.riwayat_event || data.riwayatEvent || [];

    // Tentukan badge status aktif
    const badgeAktif = data.is_active 
        ? '<span class="badge bg-success bg-opacity-10 text-success border border-success"><i class="bi bi-check-circle me-1"></i>Aktif</span>'
        : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger"><i class="bi bi-x-circle me-1"></i>Non-Aktif</span>';

    // Format Tanggal
    let tglLahirStr = '-';
    if (data.tgl_lahir) {
        const d = new Date(data.tgl_lahir);
        tglLahirStr = d.toLocaleDateString('id-ID', {day:'numeric', month:'long', year:'numeric'});
    }

    let html = `
    <!-- HEADER PROFIL -->
    <div class="card border-0 shadow-sm mb-4 overflow-hidden">
        <div class="card-body p-4 position-relative">
            <div class="position-absolute top-0 end-0 p-3">${badgeAktif}</div>
            <div class="d-flex flex-column flex-md-row align-items-center gap-4">
                <img src="${data.foto ? '/storage/' + data.foto : '/img/avatar-placeholder.svg'}"
                     class="img-thumbnail rounded-circle shadow-sm" 
                     style="width: 130px; height: 130px; object-fit: cover;">
                <div class="text-center text-md-start">
                    <h4 class="fw-bold mb-1">${data.nama || '-'}</h4>
                    <p class="text-muted mb-2"><i class="bi bi-upc-scan me-1"></i> NIK: ${data.nik || '-'}</p>
                    <div class="d-flex flex-wrap gap-2 justify-content-center justify-content-md-start">
                        ${data.sportif_id ? `<span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2"><i class="bi bi-fingerprint me-1"></i>ID: ${data.sportif_id}</span>` : ''}
                        <span class="badge bg-secondary bg-opacity-10 text-secondary px-3 py-2"><i class="bi bi-geo-alt me-1"></i>${data.domisili?.name || '-'}</span>
                        ${data.disabilitas ? `<span class="badge bg-warning bg-opacity-10 text-warning px-3 py-2"><i class="bi bi-person-wheelchair me-1"></i>Difabel: ${(data.jenis_disabilitas||'').replace('_',' ')}</span>` : ''}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- DATA PRIBADI -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-person-lines-fill me-2"></i>Informasi Pribadi</h6>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Gender</label>
                    <span class="fw-medium">${data.gender==='L'?'Laki-laki':data.gender==='P'?'Perempuan':'-'}</span>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Tanggal Lahir</label>
                    <span class="fw-medium">${tglLahirStr}</span>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Golongan Darah</label>
                    <span class="fw-medium">${data.gol_darah||'-'}</span>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">No. Telp</label>
                    <span class="fw-medium">${data.telp||'-'}</span>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Tinggi / Berat</label>
                    <span class="fw-medium">${data.tinggi?data.tinggi+' cm':'-'} / ${data.berat?data.berat+' kg':'-'}</span>
                </div>
                <div class="col-12">
                    <label class="small text-muted d-block mb-1">Alamat Domisili</label>
                    <span class="fw-medium">${data.alamat||'-'}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- STATUS OLAHRAGA -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="mb-0 fw-bold text-success"><i class="bi bi-tag-fill me-2"></i>Status Orang</h6>
        </div>
        <div class="card-body p-0">
            ${statusList.length ? `
            <div class="table-responsive">
                <table class="table table-hover table-striped mb-0 align-middle">
                    <thead class="table-light text-muted small">
                        <tr>
                            <th class="ps-4">Domain</th>
                            <th>Peran</th>
                            <th>Cabor / Organisasi</th>
                            <th>Skala / Sertifikasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${statusList.map(s => `
                        <tr>
                            <td class="ps-4"><span class="fw-medium">${s.jenis?.nama||'-'}</span></td>
                            <td><span class="badge bg-success bg-opacity-10 text-success">${s.peran?.nama||'-'}</span></td>
                            <td>
                                <div>${s.cabor?.nama||'-'}</div>
                                ${s.sitenor_id?`<small class="text-muted">Sitenor: ${s.sitenor_id}</small>`:''}
                            </td>
                            <td>
                                <div>${s.skala?.nama||'-'}</div>
                                ${s.sertifikat_profesi?`<small class="text-muted"><i class="bi bi-award me-1"></i>${s.sertifikat_profesi}</small>`:''}
                            </td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </div>` : '<div class="p-4 text-center text-muted">Belum ada status olahraga terdaftar.</div>'}
        </div>
    </div>

    <!-- RIWAYAT EVENT -->
    <div class="card border-0 shadow-sm mb-2">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="mb-0 fw-bold text-warning"><i class="bi bi-trophy-fill me-2"></i>Riwayat Event & Prestasi</h6>
        </div>
        <div class="card-body p-0">
            ${riwayatList.length ? `
            <div class="list-group list-group-flush rounded-bottom">
                ${riwayatList.map(r => `
                <div class="list-group-item p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <h6 class="fw-bold mb-1">${r.event?.nama||'Event Tidak Diketahui'}</h6>
                            <div class="text-muted small mb-2">
                                <i class="bi bi-calendar-event me-1"></i>${r.tanggal ? new Date(r.tanggal).toLocaleDateString('id-ID', {day:'numeric', month:'long', year:'numeric'}) : '-'} 
                                <span class="mx-2">•</span> 
                                <i class="bi bi-geo-alt me-1"></i>${r.event?.lokasi_kegiatan||'-'}
                            </div>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <span class="badge bg-light text-dark border"><i class="bi bi-tag me-1"></i>${r.cabor?.nama||'-'}</span>
                                ${r.kategori?`<span class="badge bg-light text-dark border">${r.kategori}</span>`:''}
                                ${r.prestasi?`<span class="badge bg-light text-dark border text-capitalize">${r.prestasi}</span>`:''}
                                ${r.medali?`<span class="badge border ${r.medali==='emas'?'bg-warning text-dark border-warning':r.medali==='perak'?'bg-secondary text-white border-secondary':r.medali==='perunggu'?'bg-orange text-white border-orange':'bg-light text-dark'}">${r.medali.toUpperCase()}</span>`:''}
                            </div>
                        </div>
                    </div>
                </div>`).join('')}
            </div>` : '<div class="p-4 text-center text-muted">Belum ada riwayat event.</div>'}
        </div>
    </div>
    `;

    container.innerHTML = html;
}

// ═══ CUSTOM VIEW UNTUK DATA PRASARANA (PROFIL LENGKAP) ══════════════
async function buildPrasaranaReportView(data) {
    document.getElementById('modalTabs').style.setProperty('display','none','important');
    const container = document.getElementById('formFields');
    container.className = "modal-body py-4 bg-light";
    document.getElementById('btnSave').style.display = 'none';

    const fotos = data.fotos || [];
    const fasilitas = data.fasilitas || [];
    const cabors = data.cabors || [];

    // Galeri Foto
    let galleryHtml = '';
    if (fotos.length > 0) {
        galleryHtml = `
        <div class="row g-2 mb-4">
            ${fotos.slice(0,4).map((f, i) => `
                <div class="${fotos.length===1 ? 'col-12' : (i===0 ? 'col-md-8' : 'col-md-4')}">
                    <img src="/storage/${f.foto}" class="w-100 rounded shadow-sm" style="height:${fotos.length===1?'300px':'200px'}; object-fit:cover;">
                </div>
            `).join('')}
        </div>`;
    }

    // Google Maps Button Location
    let gmapBtn = '';
    const hasCoords = data.latitude && data.longitude;
    const gmapUrl = hasCoords ? `https://www.google.com/maps?q=${data.latitude},${data.longitude}` : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(data.nama + ' ' + (data.lokasi?.name || data.alamat || ''))}`;
    
    gmapBtn = `
    <div class="mt-2 mt-md-0 ms-md-auto">
        <a href="${gmapUrl}" target="_blank" class="btn ${hasCoords ? 'btn-success text-white shadow-sm' : 'btn-secondary text-white shadow-sm'}">
            <i class="bi bi-geo-alt me-1"></i> Buka di Google Maps
        </a>
    </div>`;

    let html = `
    ${galleryHtml}

    <!-- HEADER PRASARANA -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4 text-center text-md-start">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                <div>
                    <h3 class="fw-bold mb-2">${data.nama || '-'}</h3>
                    <div class="text-muted mb-3"><i class="bi bi-geo-fill me-1"></i>${data.lokasi?.name || data.alamat || 'Lokasi tidak diketahui'}</div>
                    <div class="d-flex flex-wrap justify-content-center justify-content-md-start gap-2">
                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary px-3 py-2"><i class="bi bi-diagram-3 me-1"></i>${data.jenis?.nama || '-'}</span>
                        ${data.kategori ? `<span class="badge bg-info bg-opacity-10 text-info border border-info px-3 py-2"><i class="bi bi-tags me-1"></i>${data.kategori}</span>` : ''}
                        <span class="badge bg-secondary bg-opacity-10 text-secondary border px-3 py-2"><i class="bi bi-star me-1"></i>Standar: ${data.standar || 'Belum di Standarisasi'}</span>
                    </div>
                </div>
                ${gmapBtn}
            </div>
        </div>
    </div>

    <!-- DETAIL INFORMASI -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-info-square me-2"></i>Informasi Detail</h6>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Pengelola</label>
                    <span class="fw-medium">${data.pengelola||'-'}</span>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Kapasitas Penonton</label>
                    <span class="fw-medium">${data.kapasitas ? data.kapasitas.toLocaleString('id-ID') : '-'}</span>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Narahubung</label>
                    <span class="fw-medium">${data.narahubung||'-'}</span>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label class="small text-muted d-block mb-1">Telp Narahubung</label>
                    <span class="fw-medium">${data.telp_narahubung||'-'}</span>
                </div>
                <div class="col-12">
                    <label class="small text-muted d-block mb-1">Alamat Lengkap</label>
                    <span class="fw-medium">${data.alamat||'-'}</span>
                </div>
                ${data.keterangan ? `
                <div class="col-12">
                    <label class="small text-muted d-block mb-1">Keterangan Tambahan</label>
                    <span class="fw-medium">${data.keterangan}</span>
                </div>` : ''}
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- CABANG OLAHRAGA -->
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-success"><i class="bi bi-dribbble me-2"></i>Cabang Olahraga</h6>
                </div>
                <div class="card-body">
                    ${cabors.length ? `
                    <div class="d-flex flex-wrap gap-2">
                        ${cabors.map(c => `<span class="badge bg-light text-dark border"><i class="bi bi-check-lg text-success me-1"></i>${c.nama}</span>`).join('')}
                    </div>` : '<p class="text-muted small text-center my-3">Tidak ada data cabor.</p>'}
                </div>
            </div>
        </div>
        
        <!-- FASILITAS -->
        <div class="col-md-8">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-warning"><i class="bi bi-list-check me-2"></i>Daftar Fasilitas</h6>
                </div>
                <div class="card-body p-0">
                    ${fasilitas.length ? `
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-light small text-muted">
                                <tr>
                                    <th class="ps-4">Nama Fasilitas</th>
                                    <th>Jml</th>
                                    <th>Kondisi</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${fasilitas.map(f => `
                                <tr>
                                    <td class="ps-4 fw-medium">${f.nama||'-'}</td>
                                    <td>${f.jumlah||'-'}</td>
                                    <td>
                                        <span class="badge ${f.kondisi==='Baik'?'bg-success':f.kondisi==='Rusak Ringan'?'bg-warning text-dark':'bg-danger'} bg-opacity-10 ${f.kondisi==='Baik'?'text-success':f.kondisi==='Rusak Ringan'?'text-warning':'text-danger'}">
                                            ${f.kondisi||'-'}
                                        </span>
                                    </td>
                                    <td class="small text-muted">${f.keterangan||'-'}</td>
                                </tr>`).join('')}
                            </tbody>
                        </table>
                    </div>` : '<p class="text-muted small text-center my-4">Tidak ada data fasilitas.</p>'}
                </div>
            </div>
        </div>
    </div>
    
    <!-- PETA LOKASI -->
    ${data.latitude && data.longitude ? `
    <div class="card border-0 shadow-sm mb-2">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-danger"><i class="bi bi-map-fill me-2"></i>Peta Lokasi</h6>
            <span class="badge bg-light text-muted border">${data.latitude}, ${data.longitude}</span>
        </div>
        <div class="card-body p-0">
            <div id="viewLeafletMap" style="height:350px; background:#e9ecef;" class="w-100 rounded-bottom"></div>
        </div>
    </div>` : ''}
    `;

    container.innerHTML = html;

    // Inisialisasi Peta Leaflet untuk View (ReadOnly)
    if (data.latitude && data.longitude) {
        setTimeout(() => {
            const mapContainer = document.getElementById('viewLeafletMap');
            if(mapContainer) {
                const map = L.map(mapContainer, {
                    center: [data.latitude, data.longitude],
                    zoom: 15,
                    dragging: false,
                    scrollWheelZoom: false,
                    zoomControl: false
                });
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(map);
                L.marker([data.latitude, data.longitude]).addTo(map)
                 .bindPopup(`<b>${data.nama}</b><br>${data.alamat||''}`).openPopup();
            }
        }, 300); // Tunggu modal merender DOM
    }
}

// Close autocomplete on outside click
document.addEventListener('click', e => {
    document.querySelectorAll('.autocomplete-results').forEach(el => {
        if (!el.contains(e.target)) el.style.display='none';
    });
});

// ═══ CUSTOM TABS UNTUK ORGANISASI ════════════════════════════════
async function buildOrganisasiTabs(data) {
    const isReadOnly = _isViewMode;
    const hideWriteUI = isReadOnly;
    
    // Cache Options
    const jenisOpts = (_jenisCache||[]).map(j=>`<option value="${j.id}" ${data?.jenis_id==j.id?'selected':''}>${j.nama}</option>`).join('');
    const skalaOpts = [
        {id:1,nama:'Daerah'},{id:2,nama:'Provinsi'},{id:3,nama:'Nasional'},{id:4,nama:'Internasional'}
    ].map(s=>`<option value="${s.id}" ${data?.skala_id==s.id?'selected':''}>${s.nama}</option>`).join('');
    
    let kabKotaOpts = '';
    if(window._kabKotaCache) {
        kabKotaOpts = window._kabKotaCache.map(k=>`<option value="${k.id}" ${data?.kab_kota_id==k.id?'selected':''}>${k.name}</option>`).join('');
    }

    // Tab 0: Info Dasar
    document.getElementById('tabSection_0').innerHTML = `
    <div class="row g-4">
        <div class="col-md-8">
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-semibold">Nama Organisasi <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="nama" value="${data?.nama||''}" required ${isReadOnly?'readonly':''}>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Jenis Organisasi <span class="text-danger">*</span></label>
                    <select class="form-select" name="jenis_id" id="orgJenis" required onchange="segarkanCaborOrganisasi()" ${isReadOnly?'disabled':''}>
                        <option value="">— Pilih Jenis —</option>
                        ${jenisOpts}
                    </select>
                </div>
                <div class="col-md-6" id="wrapOrgCabor" style="display:none">
                    <label class="form-label fw-semibold">Cabang Olahraga <small class="text-muted">(opsional)</small></label>
                    <select class="form-select" name="cabor_id" id="orgCabor" ${isReadOnly?'disabled':''}>
                        <option value="">— Tanpa cabor —</option>
                    </select>
                    <div class="form-text">Hanya untuk organisasi Olahraga Prestasi dan Olahraga Masyarakat.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Skala Organisasi</label>
                    <select class="form-select" name="skala_id" ${isReadOnly?'disabled':''}>
                        <option value="">— Pilih Skala —</option>
                        ${skalaOpts}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Kabupaten/Kota</label>
                    <select class="form-select" name="kab_kota_id" ${isReadOnly?'disabled':''}>
                        <option value="">— Pilih Kab/Kota —</option>
                        ${kabKotaOpts}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Status Operasional</label>
                    <select class="form-select" name="status" ${isReadOnly?'disabled':''}>
                        <option value="Aktif" ${data?.status==='Aktif'?'selected':''}>Aktif</option>
                        <option value="Non-Aktif" ${data?.status==='Non-Aktif'?'selected':''}>Non-Aktif</option>
                        <option value="Dalam Pengawasan" ${data?.status==='Dalam Pengawasan'?'selected':''}>Dalam Pengawasan</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border border-light shadow-sm">
                <div class="card-header bg-light py-2">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-image me-2"></i>Logo Organisasi</h6>
                </div>
                <div class="card-body text-center">
                    <img id="organisasiLogoPreview" src="${data?.logo ? '/storage/'+data.logo : '/img/logo-placeholder.svg'}" class="img-fluid rounded mb-3" style="max-height: 180px; object-fit: contain;">
                    ${!hideWriteUI ? `
                    <input type="file" name="logo" id="organisasiLogoInput" class="form-control form-control-sm" accept="image/*" onchange="previewOrganisasiLogo(this)">
                    <small class="text-muted d-block mt-2">Format: JPG, PNG, WEBP (Max 2MB)</small>
                    ` : ''}
                </div>
            </div>
        </div>
    </div>`;

    window._orgCaborAwal = data?.cabor_id ?? '';
    segarkanCaborOrganisasi();

    // Tab 1: Info Tambahan
    document.getElementById('tabSection_1').innerHTML = `
    <div class="row g-3">
        <div class="col-12">
            <label class="form-label fw-semibold">Alamat Lengkap</label>
            <textarea class="form-control" name="alamat" rows="2" ${isReadOnly?'readonly':''}>${data?.alamat||''}</textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Email Organisasi</label>
            <input type="email" class="form-control" name="email" value="${data?.email||''}" ${isReadOnly?'readonly':''}>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Telepon Kantor</label>
            <input type="text" class="form-control" name="telp" value="${data?.telp||''}" ${isReadOnly?'readonly':''}>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Narahubung (CP)</label>
            <input type="text" class="form-control" name="narahubung" value="${data?.narahubung||''}" ${isReadOnly?'readonly':''}>
        </div>
        <div class="col-12 mt-4">
            <h6 class="fw-bold border-bottom pb-2"><i class="bi bi-file-earmark-text me-2"></i>Legalitas / SK Pendirian</h6>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Nomor SK Pendirian</label>
            <input type="text" class="form-control" name="sk_pendirian" value="${data?.sk_pendirian||''}" ${isReadOnly?'readonly':''}>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Tanggal SK Pendirian</label>
            <input type="date" class="form-control" name="tgl_sk_pendirian" value="${data?.tgl_sk_pendirian||''}" ${isReadOnly?'readonly':''}>
        </div>
    </div>`;

    // Tab 2: Peta (Leaflet)
    document.getElementById('tabSection_2').innerHTML = `
    <p class="text-muted small">Klik pada peta untuk menentukan koordinat letak kantor/sekretariat organisasi.</p>
    <div class="row g-2 mb-2">
        <div class="col-md-5"><label class="form-label form-label-sm">Latitude</label>
            <input class="form-control form-control-sm" name="latitude" id="latInput" value="${data?.latitude||''}" placeholder="-7.xxxx" ${hideWriteUI?'readonly':''}></div>
        <div class="col-md-5"><label class="form-label form-label-sm">Longitude</label>
            <input class="form-control form-control-sm" name="longitude" id="lngInput" value="${data?.longitude||''}" placeholder="112.xxxx" ${hideWriteUI?'readonly':''}></div>
        ${!hideWriteUI ? `
        <div class="col-md-2 d-flex align-items-end">
            <button type="button" class="btn btn-secondary btn-sm w-100" onclick="updateMapFromInput()">Set Peta</button>
        </div>` : ''}
    </div>
    <div id="mapContainer" style="height:400px; width:100%; border-radius:8px; z-index:1;"></div>
    `;
}

/**
 * Pilihan cabor organisasi mengikuti domainnya.
 *
 * Hanya Olahraga Prestasi dan Olahraga Masyarakat yang memakai cabor. Bila
 * domain diganti ke domain lain, cabor yang sebelumnya terpasang dilepas
 * disertai pemberitahuan — tidak ditinggalkan diam-diam — dan backend tetap
 * menolak kombinasi domain–cabor yang tidak sah.
 */
function segarkanCaborOrganisasi() {
    const jenisEl = document.getElementById('orgJenis');
    const caborEl = document.getElementById('orgCabor');
    const wrap = document.getElementById('wrapOrgCabor');
    if (!jenisEl || !caborEl || !wrap) return;

    const jenisId = parseInt(jenisEl.value);
    const tipe = jenisId===1?'olahraga_prestasi':jenisId===2?'olahraga_masyarakat':null;
    const nilai = caborEl.value || String(window._orgCaborAwal ?? '');

    document.querySelector('[data-cabor-dilepas]')?.remove();

    if (!tipe) {
        caborEl.innerHTML = '<option value="">— Tanpa cabor —</option>';
        caborEl.value = '';
        wrap.style.display = 'none';
        if (nilai && jenisEl.value) {
            window._orgCaborAwal = '';
            jenisEl.closest('.col-md-6')?.insertAdjacentHTML('beforeend',
                '<div class="form-text text-warning cabor-dilepas" data-cabor-dilepas>Cabor sebelumnya dilepas karena domain ini tidak memakai cabang olahraga.</div>');
        }
        return;
    }

    wrap.style.display = '';
    let daftar = (_caborCache||[]).filter(c => c.tipe === tipe);
    if (userCaborId !== null) daftar = daftar.filter(c => c.id == userCaborId);
    caborEl.innerHTML = (userCaborId !== null ? '' : '<option value="">— Tanpa cabor —</option>')
        + daftar.map(c => `<option value="${c.id}" ${(String(c.id)===String(nilai) || userCaborId!==null)?'selected':''}>${escHtml(c.nama)}</option>`).join('');
}

function previewOrganisasiLogo(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => document.getElementById('organisasiLogoPreview').src = e.target.result;
        reader.readAsDataURL(input.files[0]);
    }
}

// ═══ CUSTOM TABS UNTUK SARANA ════════════════════════════════
function buildSaranaTabs(data) {
    const isReadOnly = _isViewMode;
    
    // Tab 1: Info Dasar
    const jenisOpts = (_jenisCache||[]).map(j=>`<option value="${j.id}" ${data?.jenis_id==j.id?'selected':''}>${j.nama}</option>`).join('');
    const caborOpts = (_caborCache||[]).map(c=>`<option value="${c.id}" ${data?.cabor_id==c.id?'selected':''}>${c.nama}</option>`).join('');

    document.getElementById('tabSection_0').innerHTML = `
    <div class="row g-4">
        <div class="col-md-8">
            <label class="form-label fw-semibold"><i class="bi bi-box-seam me-1"></i>Nama Barang <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="nama_barang" value="${data?.nama_barang||''}" required>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold"><i class="bi bi-upc-scan me-1"></i>Kode Inventaris</label>
            <input type="text" class="form-control" name="kode_inventaris" value="${data?.kode_inventaris||''}">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-diagram-3 me-1"></i>Domain (Jenis)</label>
            <select class="form-select" name="jenis_id">
                <option value="">— Pilih Domain —</option>
                ${jenisOpts}
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-dribbble me-1"></i>Cabor (Opsional)</label>
            <select class="form-select" name="cabor_id">
                <option value="">— Pilih Cabor —</option>
                ${caborOpts}
            </select>
        </div>
    </div>`;

    // Tab 2: Spesifikasi
    document.getElementById('tabSection_1').innerHTML = `
    <div class="row g-4">
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-123 me-1"></i>Jumlah</label>
            <input type="number" class="form-control" name="jumlah" value="${data?.jumlah||''}">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-tag me-1"></i>Satuan (buah, set, dll)</label>
            <input type="text" class="form-control" name="satuan" value="${data?.satuan||''}">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-calendar me-1"></i>Tahun Pengadaan</label>
            <input type="number" class="form-control" name="tahun_pengadaan" value="${data?.tahun_pengadaan||''}" placeholder="Contoh: 2024">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-cash-coin me-1"></i>Sumber Dana</label>
            <input type="text" class="form-control" name="sumber_dana" value="${data?.sumber_dana||''}">
        </div>
        <div class="col-12">
            <label class="form-label fw-semibold"><i class="bi bi-card-text me-1"></i>Spesifikasi Lengkap</label>
            <textarea class="form-control" name="spesifikasi" rows="4">${data?.spesifikasi||''}</textarea>
        </div>
    </div>`;

    // Tab 3: Lokasi & Status
    const prasaranaOpts = (_prasaranaCache||[]).map(p=>`<option value="${p.id}" ${data?.lokasi_barang==p.id?'selected':''}>${p.nama}</option>`).join('');
    const kabOpts = (_kabKotaCache||[]).map(k=>`<option value="${k.id}" ${data?.kab_kota_id==k.id?'selected':''}>${k.name}</option>`).join('');

    const posisiAset = data?.posisi_aset || 'internal_dinas';
    const sKondisi = data?.kondisi || 'baik';
    const sStatus = data?.status || 'tersedia';

    document.getElementById('tabSection_2').innerHTML = `
    <div class="row g-4">
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-heart-pulse me-1"></i>Kondisi</label>
            <select class="form-select" name="kondisi">
                <option value="baik" ${sKondisi=='baik'?'selected':''}>🟢 Baik</option>
                <option value="rusak_ringan" ${sKondisi=='rusak_ringan'?'selected':''}>🟡 Rusak Ringan</option>
                <option value="rusak_berat" ${sKondisi=='rusak_berat'?'selected':''}>🔴 Rusak Berat</option>
                <option value="butuh_perbaikan" ${sKondisi=='butuh_perbaikan'?'selected':''}>🛠️ Butuh Perbaikan</option>
                <option value="dalam_perbaikan" ${sKondisi=='dalam_perbaikan'?'selected':''}>🏗️ Dalam Perbaikan</option>
                <option value="tidak_layak" ${sKondisi=='tidak_layak'?'selected':''}>❌ Tidak Layak</option>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-shield-check me-1"></i>Status</label>
            <select class="form-select" name="status">
                <option value="tersedia" ${sStatus=='tersedia'?'selected':''}>Tersedia</option>
                <option value="dipakai" ${sStatus=='dipakai'?'selected':''}>Dipakai</option>
                <option value="dipinjam" ${sStatus=='dipinjam'?'selected':''}>Dipinjam</option>
                <option value="dipelihara" ${sStatus=='dipelihara'?'selected':''}>Dipelihara</option>
                <option value="hilang" ${sStatus=='hilang'?'selected':''}>Hilang</option>
                <option value="rusak_total" ${sStatus=='rusak_total'?'selected':''}>Rusak Total</option>
                <option value="dijual" ${sStatus=='dijual'?'selected':''}>Dijual</option>
                <option value="dimusnahkan" ${sStatus=='dimusnahkan'?'selected':''}>Dimusnahkan</option>
            </select>
        </div>
        <div class="col-12"><hr class="my-2"></div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-geo-alt me-1"></i>Posisi Aset</label>
            <select class="form-select" name="posisi_aset" id="saranaPosisi" onchange="toggleSaranaLokasi()">
                <option value="internal_dinas" ${posisiAset=='internal_dinas'?'selected':''}>Internal Dinas</option>
                <option value="prasarana" ${posisiAset=='prasarana'?'selected':''}>Prasarana</option>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold"><i class="bi bi-pin-map me-1"></i>Kab/Kota Asal</label>
            <select class="form-select" name="kab_kota_id">
                <option value="">— Pilih Kab/Kota —</option>
                ${kabOpts}
            </select>
        </div>
        
        <div class="col-12" id="wrapSaranaPrasarana" style="display:${posisiAset=='prasarana'?'block':'none'}">
            <div class="card bg-light border-0">
                <div class="card-body">
                    <label class="form-label fw-semibold"><i class="bi bi-building me-1"></i>Pilih Prasarana</label>
                    <select class="form-select" name="lokasi_barang">
                        <option value="">— Pilih Prasarana —</option>
                        ${prasaranaOpts}
                    </select>
                    <small class="text-muted mt-1 d-block">Tentukan prasarana tempat barang ini berada.</small>
                </div>
            </div>
        </div>
        <div class="col-12" id="wrapSaranaKeterangan" style="display:${posisiAset=='internal_dinas'?'block':'none'}">
            <div class="card bg-light border-0">
                <div class="card-body">
                    <label class="form-label fw-semibold"><i class="bi bi-door-open me-1"></i>Keterangan Ruangan/Gudang</label>
                    <input type="text" class="form-control" name="keterangan_lokasi" value="${data?.keterangan_lokasi||''}" placeholder="Contoh: Gudang Bawah, Ruang Rapat, dll">
                </div>
            </div>
        </div>
    </div>`;

    // Tab 4: Foto
    document.getElementById('tabSection_3').innerHTML = `
    <div class="row g-4">
        <div class="col-12">
            <label class="form-label fw-semibold"><i class="bi bi-cloud-upload me-1"></i>Upload Foto Barang Baru</label>
            <div class="p-4 border border-2 border-dashed rounded text-center" style="background:#f8f9fa;">
                <input type="file" class="form-control form-control-sm mx-auto" name="foto_barang" accept="image/*" style="max-width:300px;">
                <div class="mt-2 text-muted small">Format: JPG, PNG, WEBP (Maks 2MB).<br>Akan otomatis dikonversi ke WebP untuk menghemat penyimpanan.</div>
            </div>
        </div>
        ${data?.foto_barang ? `
        <div class="col-12">
            <label class="form-label fw-semibold text-muted">Foto Saat Ini</label>
            <div>
                <img src="/storage/${data.foto_barang}" class="img-thumbnail shadow-sm rounded" style="max-height: 250px; object-fit: cover;">
            </div>
        </div>
        ` : '<div class="col-12 text-center text-muted small"><i class="bi bi-image" style="font-size:2rem; opacity:0.5;"></i><br>Belum ada foto.</div>'}
    </div>`;
}

function toggleSaranaLokasi() {
    const v = document.getElementById('saranaPosisi').value;
    document.getElementById('wrapSaranaPrasarana').style.display = (v === 'prasarana' ? 'block' : 'none');
    document.getElementById('wrapSaranaKeterangan').style.display = (v === 'internal_dinas' ? 'block' : 'none');
}

// ═══ CUSTOM VIEW UNTUK DATA SARANA (PROFIL LENGKAP) ══════════════
async function buildSaranaReportView(data) {
    document.getElementById('modalTabs').style.setProperty('display','none','important');
    const container = document.getElementById('formFields');
    container.className = "modal-body py-4 bg-light";
    document.getElementById('btnSave').style.display = 'none';

    let photoHtml = '';
    if (data.foto_barang) {
        photoHtml = `
        <div class="mb-4 text-center">
            <img src="/storage/${data.foto_barang}" class="img-fluid rounded shadow-sm w-100" style="max-height: 400px; object-fit: cover;">
        </div>`;
    }

    const kondisiMap = {
        'baik': '<span class="badge bg-success bg-opacity-10 text-success border border-success">🟢 Baik</span>',
        'rusak_ringan': '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning">🟡 Rusak Ringan</span>',
        'rusak_berat': '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger">🔴 Rusak Berat</span>',
        'butuh_perbaikan': '<span class="badge bg-warning bg-opacity-10 text-dark border">🛠️ Butuh Perbaikan</span>',
        'dalam_perbaikan': '<span class="badge bg-info bg-opacity-10 text-info border">🏗️ Dalam Perbaikan</span>',
        'tidak_layak': '<span class="badge bg-dark bg-opacity-10 text-dark border">❌ Tidak Layak</span>'
    };

    const statusMap = {
        'tersedia': 'Tersedia', 'dipakai': 'Dipakai', 'dipinjam': 'Dipinjam',
        'dipelihara': 'Dipelihara', 'hilang': 'Hilang', 'rusak_total': 'Rusak Total',
        'dijual': 'Dijual', 'dimusnahkan': 'Dimusnahkan'
    };

    const lokasiString = data.posisi_aset === 'prasarana' 
        ? `<i class="bi bi-building me-1"></i>Prasarana: <strong>${data.prasarana?.nama || '-'}</strong>` 
        : `<i class="bi bi-door-open me-1"></i>Dinas: <strong>${data.keterangan_lokasi || 'Internal Dinas'}</strong>`;

    let html = `
    ${photoHtml}

    <!-- HEADER SARANA -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <div class="row align-items-center">
                <div class="col-md-8 text-center text-md-start">
                    <h3 class="fw-bold mb-1">${data.nama_barang || '-'}</h3>
                    <div class="text-muted mb-3"><i class="bi bi-upc-scan me-1"></i>Kode: ${data.kode_inventaris || '-'}</div>
                    <div class="d-flex flex-wrap justify-content-center justify-content-md-start gap-2">
                        ${data.jenis ? `<span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 border"><i class="bi bi-diagram-3 me-1"></i>${data.jenis.nama}</span>` : ''}
                        ${data.cabor ? `<span class="badge bg-info bg-opacity-10 text-info px-3 py-2 border"><i class="bi bi-dribbble me-1"></i>${data.cabor.nama}</span>` : ''}
                    </div>
                </div>
                <div class="col-md-4 text-center text-md-end mt-3 mt-md-0 border-start-md">
                    <div class="d-flex flex-column gap-2 align-items-center align-items-md-end">
                        <div>${kondisiMap[data.kondisi] || '-'}</div>
                        <span class="badge bg-secondary px-3 py-2">Status: ${statusMap[data.status] || data.status || '-'}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- DETAIL SPESIFIKASI -->
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-list-task me-2"></i>Spesifikasi & Pengadaan</h6>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item px-4 py-3 d-flex justify-content-between">
                            <span class="text-muted small">Jumlah / Satuan</span>
                            <span class="fw-medium">${data.jumlah||'-'} ${data.satuan||''}</span>
                        </li>
                        <li class="list-group-item px-4 py-3 d-flex justify-content-between">
                            <span class="text-muted small">Tahun Pengadaan</span>
                            <span class="fw-medium">${data.tahun_pengadaan||'-'}</span>
                        </li>
                        <li class="list-group-item px-4 py-3 d-flex justify-content-between">
                            <span class="text-muted small">Sumber Dana</span>
                            <span class="fw-medium">${data.sumber_dana||'-'}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- LOKASI -->
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-danger"><i class="bi bi-geo-alt me-2"></i>Posisi Lokasi Aset</h6>
                </div>
                <div class="card-body">
                    <div class="p-3 bg-light rounded border mb-3">
                        ${lokasiString}
                    </div>
                    <div class="text-muted small">
                        <i class="bi bi-pin-map me-1"></i>Wilayah: <strong class="text-dark">${data.kab_kota?.name || '-'}</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- SPESIFIKASI TEXTAREA -->
    ${data.spesifikasi ? `
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-card-text me-2"></i>Spesifikasi Lengkap</h6>
        </div>
        <div class="card-body">
            <p class="mb-0 text-muted" style="white-space: pre-wrap;">${data.spesifikasi}</p>
        </div>
    </div>` : ''}
    `;

    container.innerHTML = html;
}

// ═══ CUSTOM VIEW UNTUK EVENT ════════════════════════════════
async function buildEventReportView(data) {
    document.getElementById('modalTabs').style.display = 'none';
    const container = document.getElementById('formFields');
    
    // Status Badge Logic
    let statusBadge = '';
    if(data.status === 'aktif') statusBadge = '<span class="badge bg-success px-3 py-2 rounded-pill shadow-sm"><i class="bi bi-play-circle-fill me-1"></i>Aktif / Berlangsung</span>';
    else if(data.status === 'selesai') statusBadge = '<span class="badge bg-secondary px-3 py-2 rounded-pill shadow-sm"><i class="bi bi-check-circle-fill me-1"></i>Selesai</span>';
    else if(data.status === 'dibatalkan') statusBadge = '<span class="badge bg-danger px-3 py-2 rounded-pill shadow-sm"><i class="bi bi-x-circle-fill me-1"></i>Dibatalkan</span>';
    else statusBadge = '<span class="badge bg-dark px-3 py-2 rounded-pill shadow-sm">Belum Ditentukan</span>';

    // Format Dates
    const dtOptions = {day:'numeric', month:'long', year:'numeric'};
    const dateStart = data.tanggal_mulai ? new Date(data.tanggal_mulai).toLocaleDateString('id-ID', dtOptions) : '-';
    const dateEnd = data.tanggal_selesai ? new Date(data.tanggal_selesai).toLocaleDateString('id-ID', dtOptions) : '-';
    
    // Cabors
    const caborsHtml = (data.cabors || []).length > 0
        ? data.cabors.map(c => `<span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 py-2 me-2 mb-2 border border-primary"><i class="bi bi-trophy me-1"></i>${c.nama}</span>`).join('')
        : '<span class="text-muted"><i class="bi bi-exclamation-circle me-1"></i>Belum ada cabor yang dipilih</span>';

    // Mode kegiatan dihitung server (App\Support\ModeKegiatan) dan dikirim pada
    // payload event. Cadangan netral dipakai bila respons lama belum memuatnya,
    // supaya modal tidak pernah mengklaim kegiatan ini berlomba medali.
    const mode = data.mode || {
        mode: 'umum', adalah_pelatihan: false, adalah_kompetisi: false,
        cabor_berlaku: true, medali_berlaku: false,
        label_pengelompokan: 'Nomor / Kategori', judul_peserta: 'Peserta Kegiatan'
    };

    const ctaKeterangan = mode.adalah_pelatihan
        ? 'Kelola daftar peserta pelatihan beserta subkegiatannya di halaman khusus, termasuk penambahan peserta secara massal.'
        : (mode.medali_berlaku
            ? 'Kelola peserta dalam jumlah besar dan hitung klasemen medali otomatis di halaman khusus.'
            : 'Kelola daftar peserta dan hasil kegiatan di halaman khusus, termasuk penambahan peserta secara massal.');

    const html = `
    <!-- HEADER -->
    <div class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);">
        <div class="card-body p-4 text-white position-relative overflow-hidden">
            <i class="bi bi-calendar2-star text-white position-absolute opacity-25" style="font-size: 8rem; right: -20px; top: -20px; transform: rotate(-15deg);"></i>
            <div class="position-relative z-1">
                <div class="d-flex align-items-center mb-2">
                    <span class="badge bg-white text-primary fw-bold me-2 px-3 py-2 rounded-pill shadow-sm">${(data.jenis_event || 'Event').toUpperCase()}</span>
                    ${statusBadge}
                    ${data.disabilitas ? '<span class="badge bg-warning text-dark px-3 py-2 rounded-pill shadow-sm ms-2"><i class="bi bi-person-wheelchair me-1"></i>Disabilitas</span>' : ''}
                </div>
                <h2 class="fw-bold mb-1">${data.nama}</h2>
                <h6 class="text-white-50 mb-0"><i class="bi bi-building me-1"></i>Penyelenggara: ${data.penyelenggara || '-'}</h6>
            </div>
        </div>
    </div>

    <!-- DETAIL CARD -->
    <div class="row g-4 mb-4">
        <!-- Info Kiri -->
        <div class="col-md-6">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-info-circle me-2"></i>Informasi Pelaksanaan</h6>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0">
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Domain Sistem</div>
                            <div class="fw-medium text-dark"><i class="bi bi-diagram-3 me-2 text-primary"></i>${data.jenis?.nama || '-'}</div>
                        </li>
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Skala Event</div>
                            <div class="fw-medium text-dark"><i class="bi bi-globe me-2 text-primary"></i>${data.skala?.nama || 'Belum Ditentukan'}</div>
                        </li>
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Lokasi Kegiatan</div>
                            <div class="fw-medium text-dark"><i class="bi bi-geo-alt me-2 text-danger"></i>${data.lokasi_kegiatan || '-'}</div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        
        <!-- Info Kanan -->
        <div class="col-md-6">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-calendar-range me-2"></i>Jadwal Kegiatan</h6>
                </div>
                <div class="card-body d-flex flex-column justify-content-center">
                    <div class="d-flex align-items-center mb-4 bg-light p-3 rounded border">
                        <div class="bg-primary text-white rounded p-3 me-3 text-center" style="width: 70px;">
                            <i class="bi bi-calendar-event fs-3 d-block mb-1"></i>
                            <span class="small fw-bold">Mulai</span>
                        </div>
                        <div>
                            <div class="fw-bold fs-5 text-dark">${dateStart}</div>
                        </div>
                    </div>
                    
                    <div class="d-flex align-items-center bg-light p-3 rounded border">
                        <div class="bg-success text-white rounded p-3 me-3 text-center" style="width: 70px;">
                            <i class="bi bi-calendar-check fs-3 d-block mb-1"></i>
                            <span class="small fw-bold">Selesai</span>
                        </div>
                        <div>
                            <div class="fw-bold fs-5 text-dark">${dateEnd}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    ${mode.cabor_berlaku ? `
    <!-- CABOR -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-trophy me-2 text-warning"></i>${mode.adalah_pelatihan ? 'Cabang Olahraga Terkait' : 'Cabang Olahraga yang Dipertandingkan'}</h6>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap">
                ${caborsHtml}
            </div>
        </div>
    </div>
    ` : ''}

    <!-- CTA KELOLA PESERTA -->
    <div class="card border-0 shadow-sm ${data.dapat_dikelola === false ? 'bg-secondary' : 'bg-success'} bg-gradient text-white">
        <div class="card-body p-4 text-center">
            <i class="bi bi-people-fill fs-1 d-block mb-2 text-white-50"></i>
            <h4 class="fw-bold mb-2">${mode.judul_peserta}</h4>
            <p class="mb-3 text-white-50">${data.dapat_dikelola === false
                ? 'Anda dapat melihat daftar peserta kegiatan ini dalam mode baca saja. Pengelolaan peserta, nomor/kategori, dan hasil dilakukan pembuat event atau SuperAdmin.'
                : ctaKeterangan}</p>
            <a href="/admin/events/${data.id}/peserta" class="btn btn-light btn-lg fw-bold ${data.dapat_dikelola === false ? 'text-secondary' : 'text-success'} rounded-pill px-5 shadow-sm">
                <i class="bi bi-box-arrow-up-right me-2"></i>${data.dapat_dikelola === false ? 'Lihat Peserta (baca saja)' : 'Buka Halaman Peserta'}
            </a>
        </div>
    </div>
    `;

    container.innerHTML = html;
}

// ═══ CUSTOM VIEW UNTUK ORGANISASI ════════════════════════════════
async function buildOrganisasiReportView(data) {
    document.getElementById('modalTabs').style.display = 'none';
    const container = document.getElementById('formFields');
    
    // Status Badge
    let statusBadge = '';
    if(data.status === 'Aktif') statusBadge = '<span class="badge bg-success px-3 py-2 rounded-pill shadow-sm"><i class="bi bi-check-circle-fill me-1"></i>Aktif</span>';
    else if(data.status === 'Non-Aktif') statusBadge = '<span class="badge bg-danger px-3 py-2 rounded-pill shadow-sm"><i class="bi bi-x-circle-fill me-1"></i>Non-Aktif</span>';
    else if(data.status === 'Dalam Pengawasan') statusBadge = '<span class="badge bg-warning text-dark px-3 py-2 rounded-pill shadow-sm"><i class="bi bi-exclamation-triangle-fill me-1"></i>Dalam Pengawasan</span>';
    else statusBadge = '<span class="badge bg-secondary px-3 py-2 rounded-pill shadow-sm">Belum Ditentukan</span>';

    // Logo
    const logoSrc = data.logo ? `/storage/${data.logo}` : '/img/logo-placeholder.svg';
    const dtOptions = {day:'numeric', month:'long', year:'numeric'};
    const tglPendirian = data.tgl_sk_pendirian ? new Date(data.tgl_sk_pendirian).toLocaleDateString('id-ID', dtOptions) : '-';

    const html = `
    <!-- HEADER -->
    <div class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #1f4037 0%, #99f2c8 100%);">
        <div class="card-body p-4 position-relative overflow-hidden">
            <i class="bi bi-building position-absolute opacity-25" style="font-size: 8rem; right: -20px; top: -20px; color: white; transform: rotate(-15deg);"></i>
            <div class="row align-items-center position-relative z-1">
                <div class="col-auto">
                    <img src="${logoSrc}" class="rounded shadow bg-white p-1" style="width: 100px; height: 100px; object-fit: contain;">
                </div>
                <div class="col text-white">
                    <div class="d-flex align-items-center mb-2">
                        <span class="badge bg-white text-success fw-bold me-2 px-3 py-2 rounded-pill shadow-sm">${(data.jenis?.nama || 'Organisasi').toUpperCase()}</span>
                        ${statusBadge}
                    </div>
                    <h2 class="fw-bold mb-1" style="text-shadow: 1px 1px 2px rgba(0,0,0,0.3);">${data.nama}</h2>
                    <h6 class="mb-0" style="text-shadow: 1px 1px 2px rgba(0,0,0,0.3);"><i class="bi bi-geo-alt me-1"></i>${data.kabKota?.name || 'Provinsi Jawa Timur'}</h6>
                </div>
            </div>
        </div>
    </div>

    <!-- DETAIL CARD -->
    <div class="row g-4 mb-4">
        <!-- Info Kiri -->
        <div class="col-md-6">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-info-circle me-2"></i>Informasi Umum</h6>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0">
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Domain Sistem</div>
                            <div class="fw-medium text-dark"><i class="bi bi-diagram-3 me-2 text-primary"></i>${data.jenis?.nama || '-'}</div>
                        </li>
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Cabang Olahraga</div>
                            <div class="fw-medium text-dark"><i class="bi bi-trophy me-2 text-primary"></i>${data.cabor?.nama ? escHtml(data.cabor.nama) : '—'}</div>
                        </li>
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Skala Organisasi</div>
                            <div class="fw-medium text-dark"><i class="bi bi-globe me-2 text-primary"></i>${data.skala?.nama || 'Belum Ditentukan'}</div>
                        </li>
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Alamat Lengkap</div>
                            <div class="fw-medium text-dark"><i class="bi bi-geo-alt me-2 text-danger"></i>${data.alamat || '-'}</div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        
        <!-- Info Kanan -->
        <div class="col-md-6">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-telephone-forward me-2"></i>Kontak & Legalitas</h6>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0">
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Email / Telepon</div>
                            <div class="fw-medium text-dark"><i class="bi bi-envelope me-2 text-primary"></i>${data.email || '-'} <br> <i class="bi bi-telephone me-2 text-success mt-1"></i>${data.telp || '-'}</div>
                        </li>
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">Narahubung (CP)</div>
                            <div class="fw-medium text-dark"><i class="bi bi-person-lines-fill me-2 text-info"></i>${data.narahubung || '-'}</div>
                        </li>
                        <li class="mb-3">
                            <div class="text-muted small text-uppercase fw-semibold mb-1">SK Pendirian</div>
                            <div class="fw-medium text-dark"><i class="bi bi-file-earmark-text me-2 text-secondary"></i>${data.sk_pendirian || '-'} <br><small class="text-muted ms-4">Tgl: ${tglPendirian}</small></div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    
    <!-- CTA KELOLA PENGURUS -->
    <div class="card border-0 shadow-sm bg-primary bg-gradient text-white">
        <div class="card-body p-4 text-center">
            <i class="bi bi-diagram-3-fill fs-1 d-block mb-2 text-white-50"></i>
            <h4 class="fw-bold mb-2">Manajemen Pengurus Organisasi</h4>
            <p class="mb-3 text-white-50">Kelola riwayat kepengurusan (Ketua, Sekretaris, Bendahara) dari periode ke periode pada halaman khusus ini.</p>
            <a href="/admin/organisasi/${data.id}/pengurus" class="btn btn-light btn-lg fw-bold text-primary rounded-pill px-5 shadow-sm">
                <i class="bi bi-box-arrow-up-right me-2"></i>Buka Halaman Pengurus
            </a>
        </div>
    </div>
    `;

    container.innerHTML = html;
}
</script>
@endpush
