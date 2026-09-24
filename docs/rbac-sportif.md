# RBAC SPORTIF — Aturan Akses Final

Status: siap UAT lokal (24 September 2026, putaran UAT kedua). Belum
di-commit, di-push, atau di-deploy. Dokumen ini tidak memuat kredensial maupun
data pribadi.

Empat hal dipisahkan dengan tegas dan tidak boleh saling menggantikan:

| Konsep | Pertanyaan | Bagian |
|---|---|---|
| Cakupan data operasional | data mana yang terjangkau akun di modul operasional | 2, 9 |
| Katalog prasarana | informasi umum venue apa yang boleh dibaca lintas cakupan | 10 |
| Kalender/detail publik | kegiatan mana yang boleh ditelusuri siapa pun | 11 |
| Hak pengelolaan event dan riwayat | siapa yang boleh menulis event, peserta, nomor, hasil | 12 |

## 1. Sumber kebenaran di kode

| Pertanyaan | Berkas |
|---|---|
| Data mana yang terjangkau akun (domain, wilayah, cabor) | `app/Support/AccessScope.php` (`KEBIJAKAN_ROLE`) |
| Tindakan apa yang boleh per modul | `app/Support/KewenanganModul.php` |
| Siapa yang boleh mengelola event dan keikutsertaannya | `app/Support/KewenanganEvent.php` |
| Organisasi mana yang dikelola role organisasi | `app/Support/PenugasanOrganisasi.php` + tabel `organisasi_user` |
| Penyaring baca pada model | `app/Traits/TenancyScope.php` |
| Penjagaan nilai tulis (payload) | `app/Traits/MenjagaCakupan.php` |
| Angka dasbor | `app/Support/StatistikDasbor.php` |

Nama role mengikuti tabel `roles` (seeder), misalnya "Admin Koni Provinsi",
bukan singkatan. Role berawalan `Kepala`/`Ketua` selalu baca-saja pada data
operasional (middleware `readonly`).

ID domain dipatok setelah diverifikasi pada master: Olahraga Prestasi = 1,
Olahraga Masyarakat = 2, Kepramukaan = 4. Tes menjaga kecocokan ID dengan nama
pada seeder.

## 2. Matriks cakupan data

Mode: **semua** (role menaungi seluruh nilai; kolom akun diabaikan), **wajib**
(kosong → akun ditahan 403 dengan alasan), **opsional** (berlaku bila diisi),
**tetap** (ditetapkan role).

| Role | Domain | Wilayah | Cabor |
|---|---|---|---|
| SuperAdmin | semua | semua | semua |
| Admin Dispora Provinsi | semua | semua | semua |
| Admin Bidang Provinsi | wajib (1 bidang) | semua | semua |
| Admin Dispora Kab/Kota | **Semua Bidang** | wajib | semua |
| Kepala Dinas Kab/Kota | **Semua Bidang** | wajib | semua |
| Admin Koni Provinsi | tetap: Olahraga Prestasi | semua | semua |
| Admin Koni Kab/Kota | tetap: Olahraga Prestasi | wajib | semua |
| Admin Kwarda | tetap: Kepramukaan | semua | tidak berlaku |
| Admin Kwarcab | tetap: Kepramukaan | wajib | tidak berlaku |
| Admin Pengprov | wajib | opsional | wajib |
| Ketua Pengprov Cabor / Ketua Pengcab Cabor | opsional | opsional | wajib |
| Admin OKP | opsional | wajib | opsional |
| Role lain | opsional | opsional | opsional |

- "Semua Bidang" adalah kewenangan dari role. Tidak ada record domain bernama
  itu, dan payload tidak dapat memintanya.
- Akun lama Dispora/Kadispora Kab/Kota dengan wilayah valid dan domain kosong
  dianggap lengkap. Data akun tidak diubah secara massal.
- Pada Data Orang, domain dan cabor harus cocok pada **baris status yang
  sama**. Orang tanpa status tidak terlihat oleh akun berdomain/bercabor. Orang
  baru selalu disimpan bersama status awalnya dalam satu transaksi.
- Cakupan baca yang luas tidak memberi hak tulis tambahan. User & Role serta
  reset MFA/password tetap khusus SuperAdmin.

## 3. Matriks tindakan per modul

| Modul | Membuka halaman | Menulis |
|---|---|---|
| Master (`master/jenis`, `peran`, `cabor`, `kab-kota`, `skala`, `jenis-ekstrakurikuler`) | SuperAdmin, Admin Dispora Provinsi, Admin Bidang Provinsi (hanya bidangnya), Kepala Dinas Provinsi; role lain 403 | SuperAdmin, Admin Dispora Provinsi |
| Referensi dropdown (GET `/api/v1/jenis`, `peran`, `cabor`, `kab-kota`, `skala`) | semua akun; akun satu domain hanya menerima domain, peran, dan cabor domainnya | — |
| Prasarana (termasuk foto, fasilitas, impor) | semua akun: **katalog baca saja lintas cakupan** (bagian 10); detail internal dan ekspor sesuai cakupan | SuperAdmin, Admin Dispora Provinsi, Admin Bidang Provinsi, Admin Dispora Kab/Kota, Admin Koni Provinsi, Admin Koni Kab/Kota, Admin Kwarda, Admin Kwarcab, dalam cakupan masing-masing |
| Organisasi (termasuk logo, pengurus, relasi cabor) | semua akun sesuai cakupan | lihat bagian 4 |
| Impor Organisasi | — | pengelola penuh saja (bagian 4) |
| Operator | SuperAdmin, Admin Dispora Provinsi | SuperAdmin, Admin Dispora Provinsi |
| User & Role, Log Sistem, reset akun | SuperAdmin | SuperAdmin |
| Event (manajemen, peserta, nomor, hasil) | sesuai cakupan (bagian 9) | pengelola sah saja (bagian 12) |
| Riwayat Event pada Data Orang | sesuai cakupan orang | hak kelola event **dan** kewenangan atas orang (bagian 12) |
| Kalender Event | semua akun, lintas cakupan, hanya kegiatan terpublikasi (bagian 11) | — (tidak ada tombol kelola) |

## 4. Organisasi dan penugasan

**Pengelola penuh**: SuperAdmin, Admin Dispora Provinsi, Admin Bidang
Provinsi, Admin Dispora Kab/Kota, Admin Koni Provinsi, dan Admin Koni Kab/Kota.
Mereka boleh membuat, mengubah, dan menghapus seluruh organisasi dalam
cakupannya.

**Role organisasi** (lewat penugasan): Admin Pengprov, Admin Inorga Provinsi,
Admin Inorga Kab/Kota, Admin Kormi Provinsi, Admin NPCI Provinsi, Admin
Kwarda, Admin Kwarcab, Admin OKP.

- Penugasan disimpan pada tabel `organisasi_user` (banyak-ke-banyak), sehingga
  satu akun dapat menaungi beberapa organisasi.
- Hanya SuperAdmin yang dapat mengubah penugasan, melalui formulir User & Role
  (bagian "Penugasan Organisasi", lengkap dengan pencarian).
- Organisasi yang ditugaskan harus terjangkau cakupan **akun penerima**
  (domain, cabor, wilayah) dan sesuai tingkatnya. Role organisasi tingkat
  kab/kota (Admin Inorga Kab/Kota, Admin Kwarcab, Admin OKP) hanya menerima
  organisasi berskala Daerah atau tanpa skala. Role organisasi tingkat
  provinsi tidak menerima organisasi berskala Daerah.
- Penugasan tidak pernah memperluas cakupan data. Organisasi lama tidak
  ditugaskan otomatis berdasarkan nama, cabor, atau dugaan kepemilikan.
- Role organisasi boleh **membuat** organisasi baru dalam cakupannya.
  Organisasi itu otomatis ditugaskan kepada pembuatnya dalam transaksi yang
  sama.
- **Mengubah/menghapus** (termasuk logo, pengurus, dan cabor) hanya untuk
  organisasi yang ditugaskan dan masih dalam cakupan. Organisasi lain
  ditolak 403 dengan petunjuk untuk menghubungi SuperAdmin.
- Endpoint organisasi mengabaikan kolom penugasan pada payload.
- Hak diperiksa ulang setiap permintaan, sehingga pencabutan penugasan atau
  perubahan cakupan langsung berlaku. Bila role atau cakupan akun berubah
  tanpa daftar penugasan baru, penugasan yang tidak lagi sah dilepas dan
  dilaporkan pada respons (`penugasan_dilepas`).
- Role Kepala/Ketua tetap baca-saja walau memiliki penugasan.

Cabor organisasi bersifat opsional dan hanya untuk Olahraga Prestasi/Olahraga
Masyarakat, dengan tipe cabor yang sesuai domain. Berganti domain tanpa
melepas cabor ditolak 422.

## 5. Dasbor

- Setiap kartu menghitung orang unik. Total bukan penjumlahan kartu.
- Kartu Olahraga Prestasi: Total Insan Olahraga, Atlet, Pelatih, Wasit/Juri,
  Manajer Keolahragaan, Tenaga Medis Olahraga, Sport Scientist, Organisasi.
- Tenaga Medis Olahraga dan Sport Scientist dihitung lintas cabor hanya
  sebagai angka agregat, tanpa tautan bagi akun bercabor. Detail pribadi tetap
  mengikuti cakupan.
- Top 10 Cabor menghitung atlet unik, tanpa tautan "Lihat Semua". Bagian ini
  tersembunyi bagi akun bercabor maupun akun tanpa akses Olahraga Prestasi.
- Dasbor tidak memakai cache.

## 6. Migrasi dan urutannya

| Urutan | Migrasi | Isi | Status lokal |
|---|---|---|---|
| 1 | `2026_09_23_090000_add_must_change_password_to_users_table` | wajib ganti password | sudah diterapkan |
| 2 | `2026_09_23_090100_add_nama_manual_to_pengurus_organisasi_table` | nama pengurus manual | sudah diterapkan |
| 3 | `2026_09_23_140000_add_cabor_id_to_organisasi_table` | `organisasi.cabor_id` nullable, FK `nullOnDelete` | sudah diterapkan |
| 4 | `2026_09_23_150000_create_organisasi_user_table` | pivot penugasan, unik (user, organisasi) | sudah diterapkan |

Migrasi 3 dan 4 diuji pada salinan penuh hasil restore di MariaDB 10.4.32 dan
pada MySQL 8.0.46 terisolasi: naik → turun → naik, data lama utuh, dan akun
tidak berubah.

Terapkan selalu per berkas dengan `php artisan migrate --path=...`. Migrasi
`2026_09_09_014051_invalidate_legacy_plaintext_google2fa_secrets` masih
pending dan **tidak** boleh ikut berjalan tanpa keputusan tersendiri, karena
ia mengosongkan secret MFA berformat lama.

Seeder: `PeranMasterSeeder` (dipanggil `DatabaseSeeder`) idempoten dan memuat
tiga peran Olahraga Prestasi tambahan tanpa menggandakan. Jangan
menjalankannya pada basis data operasional.

## 7. Langkah UAT singkat

Putaran 23 September 2026:

| # | Akun | URL | Harapan |
|---|---|---|---|
| 1 | Admin Dispora Kab/Kota | `/admin` | Masuk tanpa 403; kartu dan Top 10 hanya wilayahnya; pemilih bidang tersedia |
| 2 | Admin Pengprov | `/admin/orang` | Filter Domain dan Cabor terkunci; tambah orang tanpa status ditolak dengan pesan |
| 3 | SuperAdmin | `/admin/users` | Edit akun Pengprov → bagian Penugasan Organisasi hanya menawarkan organisasi cabornya; simpan penugasan |
| 4 | Admin Pengprov | `/admin/organisasi` | Muncul petunjuk penugasan; tombol ubah/hapus hanya pada organisasi yang ditugaskan; organisasi baru buatannya langsung bisa diubah |
| 5 | Admin Pengprov | `/admin/organisasi/{id}/pengurus` | Organisasi yang ditugaskan dapat ditulis; organisasi lain baca-saja |
| 6 | SuperAdmin | `/admin/users` | Cabut penugasan → akun Pengprov langsung ditolak saat mengubah |
| 7 | Admin Kwarcab | `/admin/prasarana` | Katalog seluruh prasarana terbaca; ubah/hapus hanya pada prasarana Kepramukaan wilayahnya |
| 8 | Admin Bidang Provinsi | `/admin/master/peran` | Terbuka, baca-saja, hanya peran bidangnya |
| 9 | Admin Dispora Kab/Kota | `/admin/master/cabor` | 403 |
| 10 | Akun wajib ganti password | `/admin/pengaturan` | Halaman terbuka tanpa 403 |

Putaran 24 September 2026 (prioritas):

| # | Akun | URL | Langkah | Harapan |
|---|---|---|---|---|
| A | Admin Pengprov | `/admin/orang`, `/admin/events` | Pilih Gender/Status, lalu klik **Reset** | Domain dan Cabor tetap terkunci pada nilai akun; data tetap hanya cabor akun; total tidak bertambah |
| B | Admin Dispora Kab/Kota | `/admin/orang`, `/admin/organisasi`, `/admin/events` | Pilih domain lalu **Reset** | Wilayah tetap terkunci; event Provinsi milik wilayah lain yang tidak diikuti warganya tidak muncul |
| C | SuperAdmin | `/admin/events` → Edit POPDA JATIM XIV → Cabor Event | Centang satu cabor baru, Simpan | Tersimpan; cabor lama tetap; peringatan "Data historis tidak konsisten" menampilkan Petanque/Senam/Sepak Takraw tanpa dicentang otomatis |
| D | SuperAdmin | idem | Buka lalu Simpan tanpa perubahan; lalu simpan setelah mengubah Nama saja | Tidak ada cabor yang hilang |
| E | SuperAdmin | idem | Lepas centang cabor terdaftar yang dipakai peserta | Ditolak dengan nama cabornya; nama/field lain yang ikut diubah tidak tersimpan |
| F | Admin Dispora Kab/Kota | `/admin/events` | Buka event buatan akun lain | Label "Baca saja"; modal tampil sebagai detail; halaman peserta tanpa tombol Tambah/Edit/Hapus |
| G | Admin Dispora Kab/Kota | `/admin/orang` → Riwayat Event | Buka atlet yang punya riwayat event provinsi | Riwayat terbaca dengan label "Baca saja"; dropdown tambah hanya event buatan akun |
| H | Admin Pengprov | `/admin/prasarana` | Telusuri wilayah/cabor lain, klik ikon mata, lalu Reset | Informasi umum terbaca tanpa narahubung/telepon; tidak ada tombol ubah/hapus; Reset kembali ke seluruh katalog |
| I | Admin Dispora Kab/Kota | `/admin/prasarana` | Pilih "Hak Kelola: Yang dapat saya kelola" | Hanya prasarana wilayahnya, dengan tombol ubah/hapus |
| J | Akun mana pun | `/admin/events/calendar` | Pilih domain/cabor/wilayah lain, klik kegiatan, lalu Reset | Kegiatan lintas cakupan tampil; klik membuka detail umum (bukan halaman manajemen); Reset kembali ke semua |
| K | Admin Dispora Provinsi | halaman peserta event buatan akun lain | Tombol "Terapkan koreksi kontingen" | Hanya kontingen yang berubah; mengubah medali ditolak |

## 8. Batasan yang masih ada

- Uji peramban 24 September 2026 dijalankan di Chromium headless atas HTML
  halaman yang dirender Laravel untuk akun sintetis di basis data uji, dengan
  respons API hasil rekaman backend yang sama. Klik Reset, kunci dropdown,
  centang cabor, dan payload simpan teramati di peramban; login, MFA, dan
  Turnstile TIDAK dilalui (tidak ada login otomatis). Uji langsung dengan akun
  asli tetap dilakukan manual (bagian 7).
- Tabel `events` tidak memiliki kolom deskripsi, sehingga detail umum kalender
  tidak menampilkan deskripsi.
- Impor Organisasi hanya untuk pengelola penuh. Role organisasi menambah
  organisasi lewat formulir agar penugasannya tercatat.
- Aturan tingkat organisasi memakai kolom skala. Organisasi tanpa skala
  diterima pada kedua tingkat.
- Skema `operators.nik` (UNIQUE pada TEXT) tidak dapat dibuat di MySQL 8.
  Masalah ini sudah lama dan tidak terkait migrasi di atas.
- Peran Sport Scientist pada basis data lokal tersimpan terpotong
  ("...Keolahragaa"). Data itu tidak diubah; seeder dan dasbor mencocokkannya
  lewat awalan.
- Kartu dasbor "Prasarana" tetap menghitung prasarana dalam cakupan akun,
  bukan seluruh katalog.

## 9. Cakupan data operasional dan Reset Filter

- Cakupan akun (domain, wilayah, cabor) **ditentukan server** pada setiap
  permintaan lewat TenancyScope/AccessScope. Penyaring pada layar hanya
  mempersempit cakupan itu.
- Reset hanya menghapus penyaring tambahan pengguna. Dimensi yang terkunci
  cakupan tetap ditampilkan sesuai akun dan ikut terkirim.
- Permintaan tanpa parameter, parameter kosong, parameter konteks publik
  buatan klien (`publik=1`, `konteks=publik`, dst.), maupun ID di luar cakupan
  tidak pernah melebarkan hasil. Nilai tidak valid (`jenis_id=semua`, larik)
  ditolak 422 pada Orang, Event, Prasarana, Organisasi, dan Sarana — tidak
  pernah ditafsirkan sebagai "semua".
- Daftar, total, detail berdasarkan ID, pencarian/autocomplete, ekspor, dan
  angka dasbor memakai himpunan yang sama.
- **Event operasional (keputusan 24 September 2026):** akun berwilayah melihat
  event wilayahnya sendiri, ditambah event yang benar-benar diikuti wilayahnya
  (ada keikutsertaan berkontingen wilayah itu atau peserta berdomisili di sana).
  Skala Provinsi/Nasional, multi-event, atau jumlah cabor tidak lagi membuka
  event wilayah lain secara otomatis. Domain dan cabor tetap berlaku; akun
  bercabor melihat event multi-cabor yang daftar cabornya memuat cabor akun.
  `jenis_event`, skala, dan daftar cabor adalah tiga hal berbeda.
- Status persetujuan pada modul operasional: event dibatalkan hanya terlihat
  oleh pembuatnya; event belum disetujui hanya oleh pembuatnya, SuperAdmin,
  Admin Dispora Provinsi, dan Kepala Dinas Provinsi. Aturan ini kini berlaku
  juga pada detail berdasarkan ID, daftar peserta, ekspor, dan angka dasbor
  (sebelumnya hanya pada daftar).
- Ekspor peserta event hanya mengisi NIK untuk peserta dalam cakupan akun dan
  dibatasi cabor akun.

## 10. Katalog prasarana baca saja

- Endpoint: `GET /api/v1/prasarana/katalog` dan `/api/v1/prasarana/katalog/{id}`
  (akun yang masuk). Halaman `/admin/prasarana` memakai katalog ini sebagai
  daftar.
- Isi: seluruh prasarana yang layak tampil menurut kebijakan publik yang sudah
  ada (sama dengan halaman `/prasarana` publik). Kolom eksplisit: nama, foto,
  lokasi, bidang, kategori, standar, pengelola, kapasitas, alamat, keterangan,
  koordinat, cabang olahraga terkait, fasilitas. Narahubung, telepon
  narahubung, dan kolom internal tidak pernah dikirim; model utuh tidak
  dikirim.
- Penyaring katalog tidak dikunci cakupan dan Reset kembali ke seluruh
  katalog. Penyaring "Hak Kelola: Yang dapat saya kelola" mempersempit ke
  cakupan tulis akun.
- Hak tulis tidak berubah: setiap baris membawa `dapat_dikelola` (role
  pengelola prasarana, bukan baca-saja, dan prasarana dalam cakupan akun).
  Endpoint tulis (`PUT/DELETE prasarana`, fasilitas, foto) dan detail internal
  `GET /api/v1/prasarana/{id}` tetap ter-scope — prasarana di luar cakupan
  menghasilkan 404. TenancyScope tidak dilepas secara global; pelepasan hanya
  pada query katalog dan hasilnya selalu disusun ulang kolom per kolom.
- Ekspor prasarana tetap data internal dalam cakupan akun.

## 11. Kalender dan detail publik

- `GET /api/v1/public/events` (kalender) lintas domain/cabor/wilayah bagi
  pengunjung maupun akun yang masuk, hanya kegiatan `approval_status =
  approved`. Draft/pending/ditolak tidak pernah tampil, termasuk bagi akun yang
  masuk. Status pelaksanaan dibedakan dari persetujuan: kegiatan selesai tetap
  tampil sebagai riwayat, kegiatan dibatalkan tampil berlabel "Dibatalkan".
- Penyaring kalender (domain, cabor, wilayah penyelenggara, jenis kegiatan,
  rentang tanggal) adalah penelusuran informasi publik — pengecualian eksplisit
  khusus kalender, bukan perubahan cakupan operasional. Reset kembali ke
  seluruh kegiatan terpublikasi.
- Klik kegiatan membuka `GET /api/v1/public/events/{id}`: nama, domain, jenis
  kegiatan, tanggal, lokasi, wilayah, skala, penyelenggara, cabor (bila
  relevan), status pelaksanaan, jumlah keikutsertaan, dan rekap medali hanya
  untuk kegiatan berbasis medali (pelatihan tanpa narasi medali). Tautan
  "Halaman publik kegiatan" menuju `/agenda/{id}` yang sudah ada. Tidak ada
  tombol pengelolaan.
- `GET /api/v1/public/events/{id}/riwayat` kini memakai method publik
  tersendiri (sebelumnya memakai method admin `riwayat`, sehingga event pending
  pun terbuka): hanya kegiatan terpublikasi, kolom nama peserta, cabor,
  kontingen, kategori, prestasi, medali. Tanpa NIK, kontak, keterangan
  internal, flag kewenangan, atau objek peserta.
- Parameter/konteks kalender pada endpoint operasional tidak berpengaruh.

## 12. Hak pengelolaan event dan riwayat

Satu kebijakan: `App\Support\KewenanganEvent`, dipakai manajemen event,
halaman peserta, Riwayat Event pada Data Orang, dan impor.

- **Melihat ≠ mengelola.** Pengelola sah sebuah event hanyalah pembuatnya
  yang masih memegang cakupan atas event itu (event masih terlihat oleh
  akunnya, cakupan wajib lengkap, bukan role Kepala/Ketua), ditambah
  kewenangan khusus SuperAdmin. Cakupan lintas wilayah (mis. Admin Dispora
  Provinsi) tidak memberi hak kelola.
- Nonpengelola yang boleh melihat mendapat tampilan baca saja (label "Baca
  saja", modal detail, halaman peserta tanpa tombol tulis) dan backend menolak
  403 untuk: ubah/hapus event, daftar cabor, peserta tunggal/massal,
  nomor/kategori, hasil/medali, hapus peserta, serta log perubahan event.
- **Riwayat Event (keikutsertaan)**: tambah/edit/hapus memerlukan hak kelola
  event DAN kewenangan atas orangnya. Hak mengedit profil orang tidak cukup.
  Pemindahan riwayat memerlukan hak kelola event asal dan tujuan. `event_id`
  diperiksa ulang; `orang_id` pada payload diabaikan. Satu item terlarang
  membatalkan seluruh permintaan.
- Dropdown tambah riwayat pada Data Orang memakai
  `GET /api/v1/events/dapat-dikelola` (hanya event yang dikelola). Riwayat lain
  tetap terbaca (dibatasi cabor akun) dengan penanda baca saja.
- **Koreksi kontingen (dipertahankan):**
  - Pengajuan tiket: seperti sebelumnya. Untuk data lama tanpa kontingen,
    Admin Dispora Kab/Kota mana pun boleh MENGAJUKAN koreksi pada kegiatan
    multi-kontingen terpublikasi berskala di atas Daerah walau kegiatan itu
    tidak lagi tampil di daftar operasionalnya. Pengajuan tidak memberi hak
    mengubah data.
  - Penerapan koreksi: Admin Dispora Provinsi boleh mengubah **hanya**
    kontingen (`kab_kota_id`) keikutsertaan yang pesertanya terjangkau, tanpa
    menjadi pengelola event. Permintaan yang ikut mengubah field lain ditolak
    403. Tombolnya ada di halaman peserta ("Terapkan koreksi kontingen").
- Alur persetujuan event (approve/reject oleh SuperAdmin dan Admin Dispora
  Provinsi) tidak berubah.
- Impor Event kini mencatat pembuat, wilayah akun, dan status pending untuk
  event berskala di atas Daerah buatan akun kab/kota — sama dengan formulir.

### Daftar cabor event

- `cabor_ids` tidak dikirim → daftar cabor dibiarkan (simpan Info Event).
  `cabor_ids` dikirim (termasuk `[]`) → itulah daftar yang dikehendaki.
- Yang ditolak hanyalah **mengeluarkan** cabor yang saat ini terdaftar dan
  masih dipakai keikutsertaan. Pemeriksaan dan penyimpanan berjalan dalam satu
  transaksi setelah baris event dikunci (titik serialisasi yang sama dengan
  tambah/edit peserta); permintaan yang ditolak tidak menyimpan apa pun.
- Akar masalah UAT: data historis — keikutsertaan pada cabor yang tidak pernah
  tercatat di `cabor_event` — dulu dianggap "dikeluarkan" pada setiap
  penyimpanan. Kini data itu dilaporkan kepada pengelola lewat detail event
  (`cabor_riwayat_di_luar_daftar`) dan tab Cabor Event (peringatan "Data
  historis tidak konsisten"), dan hanya masuk daftar bila dicentang eksplisit.
- Laporan baca-saja: `php artisan sportif:periksa-cabor-event-historis`. Pada
  basis data lokal (24 September 2026) terdapat 31 kombinasi event–cabor pada 5
  event (POPDA JATIM XIV, PON 2024, PORPROV IX, PORPROV VIII, BLITARIAN OPEN
  II). Tidak ada perbaikan massal.
- Formulir tidak lagi membangun ulang tab Cabor Event dari data awal (centang
  baru bertahan saat Jenis Event/Domain diganti), cabor terpilih di luar daftar
  domain tetap tampil tercentang, dan event "single event" dengan lebih dari
  satu cabor lama memakai kotak centang agar tidak ada cabor yang terbuang.
