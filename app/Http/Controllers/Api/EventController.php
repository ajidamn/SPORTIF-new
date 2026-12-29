<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cabor;
use App\Models\Event;
use App\Models\LogSistem;
use App\Models\Orang;
use App\Models\RiwayatEvent;
use App\Models\User;
use App\Models\EventEditLog;
use App\Support\KewenanganEvent;
use App\Support\ModeKegiatan;
use App\Traits\KontingenRiwayatPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Notification;
use Maatwebsite\Excel\Facades\Excel;
use App\Notifications\EventApprovalNeededNotification;
use App\Notifications\EventApprovedNotification;
use App\Notifications\EventRejectedNotification;
use App\Notifications\EventCreatedNotification;

class EventController extends Controller
{
    use KontingenRiwayatPolicy;
    use \App\Traits\MenjagaCakupan;
    use \App\Traits\KeikutsertaanEventPolicy;

    // ── CRUD Event ───────────────────────────────────────────

    /**
     * Daftar event OPERASIONAL.
     *
     * Cakupan akun (domain, wilayah, cabor) diterapkan TenancyScope pada setiap
     * permintaan, dan status persetujuan/pembatalan oleh
     * KewenanganEvent::terapkanVisibilitasOperasional. Penyaring pada query
     * string hanya mempersempit hasil itu: parameter yang dihilangkan,
     * dikosongkan, atau dimanipulasi tidak pernah melebarkannya, dan nilai yang
     * tidak valid ditolak 422 — tidak pernah jatuh ke "seluruh data".
     *
     * Kalender umum memakai publicIndex, bukan endpoint ini.
     */
    public function index(Request $request)
    {
        $request->validate([
            'search'      => 'nullable|string|max:100',
            'jenis_id'    => 'nullable|integer',
            'skala_id'    => 'nullable|integer',
            'cabor_id'    => 'nullable|integer',
            'kab_kota_id' => 'nullable|integer',
            'jenis_event' => 'nullable|in:single event,multi event,pelatihan,perlombaan',
            'status'      => 'nullable|in:aktif,selesai,dibatalkan',
            'tahun'       => 'nullable|integer',
            'disabilitas' => 'nullable|in:0,1,true,false',
            'kelolaan'    => 'nullable|in:0,1',
            'per_page'    => 'nullable|integer|min:1|max:100',
        ]);

        $query = Event::with(['jenis', 'skala', 'cabors']);
        $user = auth()->user();

        KewenanganEvent::terapkanVisibilitasOperasional($query, $user);

        if ($request->filled('search')) {
            $kata = $request->search;
            $query->where(function($q) use ($kata) {
                $q->where('nama', 'like', "%{$kata}%")
                  ->orWhere('penyelenggara', 'like', "%{$kata}%");
            });
        }
        if ($request->filled('jenis_id'))    $query->where('events.jenis_id', (int) $request->jenis_id);
        if ($request->filled('skala_id'))    $query->where('events.skala_id', (int) $request->skala_id);
        if ($request->filled('kab_kota_id')) $query->where('events.kab_kota_id', (int) $request->kab_kota_id);
        if ($request->filled('cabor_id')) {
            $query->whereHas('cabors', fn ($q) => $q->where('cabors.id', (int) $request->cabor_id));
        }
        if ($request->filled('jenis_event')) $query->where('jenis_event', $request->jenis_event);
        if ($request->filled('status'))      $query->where('events.status', $request->status);
        if ($request->filled('tahun'))       $query->where('tahun', (int) $request->tahun);
        if ($request->filled('disabilitas')) $query->where('disabilitas', in_array($request->disabilitas, ['1', 'true'], true));

        // "Hanya yang saya kelola" — mempersempit, tidak pernah melebarkan.
        if ($request->input('kelolaan') === '1') {
            $query->whereIn('events.id', KewenanganEvent::queryDapatDikelola($user)->select('events.id'));
        }

        $halaman = $query->latest()->paginate((int) $request->input('per_page', 15));

        // Tanda hak kelola per baris, supaya antarmuka menampilkan mode baca
        // saja untuk event yang hanya boleh dilihat. Penegakan tetap di
        // update/destroy dan endpoint peserta. Baris sudah lolos cakupan dan
        // visibilitas akun, jadi cukup memeriksa pembuat dan role.
        $kelolaSemua = $user && KewenanganEvent::bolehKelolaSemua($user);
        $bolehKelolaSendiri = $user && KewenanganEvent::bolehKelolaMilikSendiri($user);
        $halaman->getCollection()->each(function (Event $e) use ($user, $kelolaSemua, $bolehKelolaSendiri) {
            $e->setAttribute('dapat_dikelola', $kelolaSemua
                || ($bolehKelolaSendiri && (int) $e->created_by === (int) $user->id));
        });

        return response()->json($halaman);
    }

    /**
     * Event yang boleh dikelola akun, untuk dropdown penambahan riwayat pada
     * Data Orang. Tidak pernah menawarkan event yang hanya boleh dilihat.
     */
    public function dapatDikelola(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:100']);

        $q = KewenanganEvent::queryDapatDikelola($request->user())
            ->when($request->filled('search'), fn ($w) => $w->where('nama', 'like', '%' . $request->search . '%'))
            ->orderByDesc('tanggal_mulai')
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'nama', 'tahun', 'jenis_event', 'jenis_id', 'status']);

        return response()->json($q->map(fn ($e) => [
            'id'          => $e->id,
            'nama'        => $e->nama,
            'tahun'       => $e->tahun,
            'jenis_event' => $e->jenis_event,
            'status'      => $e->status,
        ])->values());
    }

    /**
     * Event pada route model binding sudah tersaring cakupan; di sini status
     * persetujuan/pembatalan ikut ditegakkan agar detail berdasarkan ID
     * konsisten dengan daftar.
     */
    private function pastikanTerlihatOperasional(Event $event): void
    {
        if (! KewenanganEvent::terlihat(auth()->user(), (int) $event->id)) {
            abort(404);
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'kab_kota_id'     => 'nullable|exists:kab_kota,id',
            'jenis_id'        => 'required|exists:jenis,id',
            'nama'            => 'required|string|max:255',
            'tahun'           => 'nullable|integer|min:2000|max:2099',
            'skala_id'        => 'nullable|exists:skala,id',
            'jenis_event'     => 'required|in:single event,multi event,pelatihan,perlombaan',
            'penyelenggara'   => 'required|string|max:255',
            'lokasi_kegiatan' => 'nullable|string|max:255',
            'tanggal_mulai'   => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'status'          => 'in:aktif,selesai,dibatalkan',
            'disabilitas'     => 'nullable|boolean',
            'cabor_ids'       => 'nullable|array',
            'cabor_ids.*'     => 'exists:cabors,id',
            'dokumen_pendukung' => 'nullable|file|max:5120',
            'kapasitas_peserta' => 'nullable|integer|min:1',
        ]);

        $user = auth()->user();
        // Domain, wilayah, dan cabor kegiatan harus berada dalam cakupan akun,
        // termasuk bila dikirim langsung ke API.
        $data = $this->terapkanCakupan($data, ['kab_kota_id' => 'wilayah', 'jenis_id' => 'jenis']);
        $this->pastikanCaborEventDalamCakupan($data['cabor_ids'] ?? []);

        // Duplicate prevention
        $namaUpper = mb_strtoupper(trim($data['nama']));
        $duplicate = Event::whereRaw('UPPER(nama) = ?', [$namaUpper])
            ->where('jenis_id', $data['jenis_id'])
            ->where('tahun', $data['tahun'] ?? null)
            ->where('kab_kota_id', $data['kab_kota_id'] ?? null)
            ->first();

        if ($duplicate) {
            return response()->json([
                'message' => "Event dengan nama \"{$data['nama']}\" pada tahun yang sama dan domain yang sama sudah ada.",
                'existing_event' => $duplicate->only('id', 'nama', 'tahun', 'status')
            ], 422);
        }

        $data['created_by'] = $user ? $user->id : null;

        if ($user && $user->kab_kota_id && isset($data['skala_id'])) {
            $skala = \App\Models\Skala::find($data['skala_id']);
            if ($skala && $skala->nama !== 'Daerah') {
                $data['approval_status'] = 'pending';
            }
        }

        if ($request->hasFile('dokumen_pendukung')) {
            $data['dokumen_pendukung'] = $request->file('dokumen_pendukung')->store('events/dokumen', 'public');
        }

        DB::beginTransaction();
        try {
            $event = Event::create($data);

            if (!empty($data['cabor_ids'])) {
                $event->cabors()->sync($data['cabor_ids']);
            }

            EventEditLog::create([
                'event_id'   => $event->id,
                'user_id'    => auth()->id(),
                'action'     => 'create',
                'changes'    => json_encode($event->toArray()),
                'ip_address' => $request->ip(),
            ]);

            LogSistem::catat('CREATE', 'Event', "Menambah event: {$event->nama}", null, $event->toArray());
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            // Berkas diunggah sebelum transaksi dibuka, jadi ia tidak ikut
            // dibatalkan rollback. Dibersihkan di sini supaya kegagalan tidak
            // meninggalkan berkas yatim di storage.
            if (!empty($data['dokumen_pendukung'])) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($data['dokumen_pendukung']);
            }

            return response()->json(['message' => 'Gagal menyimpan: ' . $e->getMessage()], 500);
        }

        // Notifikasi sengaja dikirim SETELAH commit. Sebelumnya ia berada di
        // dalam transaksi, sehingga satu kesalahan saat menyusun isi notifikasi
        // membatalkan event yang sebenarnya sudah sah — persis yang terjadi
        // pada rute notifikasi yang salah nama.
        $this->kirimNotifikasi(
            fn () => $event->approval_status === 'pending'
                ? $this->notifyApprovalNeeded($event)
                : $this->notifyEventCreated($event),
            "pembuatan event #{$event->id}"
        );

        return response()->json($event->load(['jenis', 'skala', 'cabors', 'creator']), 201);
    }

    public function show(Event $event)
    {
        $this->pastikanTerlihatOperasional($event);

        // Objek Orang utuh tidak pernah dikirim di sini: satu event multi-cabor
        // memuat peserta dari banyak cakupan, dan alamat/telepon peserta di
        // luar cakupan akun tidak boleh ikut terbawa. Riwayatnya pun dibatasi
        // pada cabor cakupan akun.
        $event->load([
            'jenis', 'skala', 'cabors',
            'riwayat' => fn ($q) => $this->batasiRiwayatOrang($q),
            'riwayat.orang:id,nama,sportif_id',
            'riwayat.cabor',
            'riwayat.pelatih:id,nama,sportif_id',
        ]);

        $bolehKelola = KewenanganEvent::bolehKelola(auth()->user(), $event);

        // `mode` ditambahkan supaya modal detail tidak menebak sendiri dari
        // jenis_event. `dapat_dikelola` menentukan mode baca saja pada modal.
        // Cabor yang dipakai peserta tetapi belum tercatat pada daftar cabor
        // event (data historis) hanya dilaporkan kepada pengelolanya supaya
        // dapat ditangani eksplisit — tidak pernah diperbaiki diam-diam.
        return response()->json(
            $event->toArray() + [
                'mode' => ModeKegiatan::untuk($event)->toArray(),
                'dapat_dikelola' => $bolehKelola,
                'cabor_riwayat_di_luar_daftar' => $bolehKelola ? $this->caborRiwayatDiLuarDaftar($event) : [],
            ]
        );
    }

    /**
     * Cabor yang dirujuk keikutsertaan pada event ini tetapi tidak tercatat
     * pada pivot cabor_event. Keadaan ini hanya muncul dari data historis
     * (impor lama); jalur tulis saat ini menolaknya.
     *
     * @return array<int, array{id: int, nama: string|null, jumlah_keikutsertaan: int}>
     */
    private function caborRiwayatDiLuarDaftar(Event $event): array
    {
        $terdaftar = DB::table('cabor_event')->where('event_id', $event->id)->pluck('cabor_id');

        return DB::table('riwayat_event')
            ->leftJoin('cabors', 'cabors.id', '=', 'riwayat_event.cabor_id')
            ->where('riwayat_event.event_id', $event->id)
            ->whereNotNull('riwayat_event.cabor_id')
            ->whereNotIn('riwayat_event.cabor_id', $terdaftar->all() ?: [0])
            ->groupBy('riwayat_event.cabor_id', 'cabors.nama')
            ->orderBy('cabors.nama')
            ->get(['riwayat_event.cabor_id as id', 'cabors.nama', DB::raw('COUNT(*) as jumlah_keikutsertaan')])
            ->map(fn ($r) => ['id' => (int) $r->id, 'nama' => $r->nama, 'jumlah_keikutsertaan' => (int) $r->jumlah_keikutsertaan])
            ->all();
    }

    public function update(Request $request, Event $event)
    {
        $this->pastikanTerlihatOperasional($event);

        if (! KewenanganEvent::bolehKelola(auth()->user(), $event)) {
            return response()->json(['message' => KewenanganEvent::PESAN_BUKAN_PENGELOLA], 403);
        }

        $data = $request->validate([
            'kab_kota_id'     => 'nullable|exists:kab_kota,id',
            'jenis_id'        => 'required|exists:jenis,id',
            'nama'            => 'required|string|max:255',
            'tahun'           => 'nullable|integer|min:2000|max:2099',
            'skala_id'        => 'nullable|exists:skala,id',
            'jenis_event'     => 'required|in:single event,multi event,pelatihan,perlombaan',
            'penyelenggara'   => 'required|string|max:255',
            'lokasi_kegiatan' => 'nullable|string|max:255',
            'tanggal_mulai'   => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'status'          => 'in:aktif,selesai,dibatalkan',
            'disabilitas'     => 'nullable|boolean',
            'cabor_ids'       => 'nullable|array',
            'cabor_ids.*'     => 'exists:cabors,id',
            'dokumen_pendukung' => 'nullable|file|max:5120',
            'kapasitas_peserta' => 'nullable|integer|min:1',
        ]);

        // Semantik daftar cabor:
        //  - `cabor_ids` TIDAK dikirim  → daftar cabor dibiarkan apa adanya
        //    (misalnya penyimpanan yang hanya membawa Info Event);
        //  - `cabor_ids` dikirim (termasuk [] atau null) → itulah daftar cabor
        //    yang dikehendaki; array kosong berarti mengosongkan daftar.
        $kirimCabor = $request->exists('cabor_ids');
        if ($kirimCabor) {
            $data['cabor_ids'] = array_values(array_unique(array_map('intval', (array) ($data['cabor_ids'] ?? []))));
        } else {
            unset($data['cabor_ids']);
        }

        $data = $this->terapkanCakupan($data, ['kab_kota_id' => 'wilayah', 'jenis_id' => 'jenis']);
        if ($kirimCabor) {
            $this->pastikanCaborEventDalamCakupan($data['cabor_ids']);
        }

        // Duplicate Check (exclude self)
        $namaUpper = mb_strtoupper(trim($data['nama']));
        $duplicate = Event::whereRaw('UPPER(nama) = ?', [$namaUpper])
            ->where('jenis_id', $data['jenis_id'])
            ->where('tahun', $data['tahun'] ?? null)
            ->where('kab_kota_id', $data['kab_kota_id'] ?? null)
            ->where('id', '!=', $event->id)
            ->first();

        if ($duplicate) {
            return response()->json([
                'message' => "Event dengan nama \"{$data['nama']}\" sudah ada.",
                'existing_event' => $duplicate->only('id', 'nama', 'tahun', 'status'),
            ], 422);
        }

        if ($request->hasFile('dokumen_pendukung')) {
            $data['dokumen_pendukung'] = $request->file('dokumen_pendukung')->store('events/dokumen', 'public');
        }

        DB::beginTransaction();
        try {
            // Baris event dikunci lebih dulu — titik serialisasi yang sama
            // dengan jalur tambah/edit peserta — sehingga pemeriksaan cabor
            // yang masih dipakai keikutsertaan tidak dapat didahului peserta
            // baru yang disimpan bersamaan.
            $this->kunciEvent([$event->id]);
            $event->refresh();
            $old = $event->toArray();

            // Perubahan jenis/domain/cabor pada event yang sudah berisi data
            // ditolak bila membuat data lama tidak kompatibel. Menyembunyikannya
            // di tampilan saja tidak cukup, dan tidak ada hasil historis yang
            // dihapus otomatis.
            $galatKompatibilitas = $this->periksaKompatibilitasPerubahan($event, $data, $kirimCabor);
            if ($galatKompatibilitas !== null) {
                DB::rollBack();
                $this->hapusBerkasBaru($data);

                return response()->json(['message' => $galatKompatibilitas], 422);
            }

            $event->update($data);
            if ($kirimCabor) {
                $event->cabors()->sync($data['cabor_ids']);
            }

            EventEditLog::create([
                'event_id'   => $event->id,
                'user_id'    => auth()->id(),
                'action'     => 'update',
                'changes'    => json_encode(['old' => $old, 'new' => $event->fresh()->toArray()]),
                'ip_address' => $request->ip(),
            ]);

            LogSistem::catat('UPDATE', 'Event', "Mengubah event: {$event->nama}", $old, $event->toArray());
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->hapusBerkasBaru($data);

            return response()->json(['message' => 'Gagal mengubah: ' . $e->getMessage()], 500);
        }

        return response()->json($event->load(['jenis', 'skala', 'cabors']));
    }

    /** Berkas diunggah sebelum transaksi, jadi dibersihkan sendiri bila gagal. */
    private function hapusBerkasBaru(array $data): void
    {
        if (! empty($data['dokumen_pendukung']) && is_string($data['dokumen_pendukung'])) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($data['dokumen_pendukung']);
        }
    }


    /**
     * Menolak perubahan jenis atau domain event yang membuat data lama tidak
     * kompatibel.
     *
     * Yang dijaga ada tiga: cabor yang tercatat pada keikutsertaan tidak boleh
     * menjadi mustahil karena domainnya berganti; medali yang sudah tercatat
     * tidak boleh menjadi mustahil karena kegiatannya bukan kompetisi lagi;
     * dan daftar cabor event tidak boleh melepas cabor yang masih dirujuk
     * keikutsertaan. Perubahan yang tetap kompatibel dibiarkan berjalan.
     *
     * Tidak ada baris historis yang dihapus atau diubah di sini — permintaannya
     * yang ditolak, datanya dibiarkan apa adanya.
     *
     * Dipanggil di dalam transaksi setelah baris event dikunci.
     *
     * @param  bool  $kirimCabor  daftar cabor ikut dikirim pada permintaan ini
     * @return string|null  pesan penolakan, atau null bila boleh dilanjutkan
     */
    private function periksaKompatibilitasPerubahan(Event $event, array $data, bool $kirimCabor = true): ?string
    {
        $jenisEventBaru = (string) ($data['jenis_event'] ?? $event->jenis_event);
        $jenisIdBaru = (int) ($data['jenis_id'] ?? $event->jenis_id);

        $domainBaru = $jenisIdBaru === (int) $event->jenis_id
            ? ($event->jenis?->nama ?? $event->jenis()->value('nama'))
            : \App\Models\Jenis::whereKey($jenisIdBaru)->value('nama');

        $modeBaru = ModeKegiatan::dariNilai($jenisEventBaru, $domainBaru);

        $riwayat = RiwayatEvent::where('event_id', $event->id);

        // 1. Domain baru tidak mengenal cabor, tetapi keikutsertaan lama memakai cabor.
        if (! $modeBaru->caborBerlaku()) {
            $berCabor = (clone $riwayat)->whereNotNull('cabor_id')->count();

            if ($berCabor > 0) {
                return "Domain \"{$domainBaru}\" tidak memakai cabang olahraga, sedangkan {$berCabor} "
                    . 'keikutsertaan peserta pada kegiatan ini masih tercatat dengan cabor. '
                    . 'Kosongkan cabor pada baris-baris itu lebih dulu, atau biarkan domainnya seperti semula. '
                    . 'Tidak ada data yang dihapus oleh penolakan ini.';
            }

            // Daftar cabor yang akan berlaku: yang dikirim, atau yang tersimpan
            // bila tidak dikirim.
            $caborBerlaku = $kirimCabor
                ? ($data['cabor_ids'] ?? [])
                : $event->cabors()->pluck('cabors.id')->all();

            if (! empty($caborBerlaku)) {
                return "Domain \"{$domainBaru}\" tidak memakai cabang olahraga, "
                    . 'sehingga daftar cabor kegiatan harus dikosongkan.';
            }
        }

        // 2. Kegiatan tidak lagi berbasis medali, tetapi medali sudah tercatat.
        if (! $modeBaru->medaliBerlaku()) {
            $berMedali = (clone $riwayat)->whereIn('medali', ['emas', 'perak', 'perunggu'])->count();

            if ($berMedali > 0) {
                return "Kegiatan ini sudah memiliki {$berMedali} catatan medali, sedangkan "
                    . "jenis \"{$jenisEventBaru}\""
                    . ($modeBaru->caborBerlaku() ? '' : " pada domain \"{$domainBaru}\"")
                    . ' tidak memakai medali. Kosongkan medali pada baris-baris itu lebih dulu '
                    . 'bila perubahan ini memang dikehendaki. Tidak ada medali yang dihapus otomatis.';
            }
        }

        // 3. Daftar cabor baru melepas cabor yang masih dirujuk keikutsertaan.
        //
        // Yang dianggap "dilepas" hanyalah cabor yang SEKARANG tercatat pada
        // daftar cabor event lalu tidak dikirim lagi. Temuan UAT 24 September
        // 2026: sebelumnya seluruh cabor yang dirujuk peserta dibandingkan
        // dengan daftar baru, sehingga cabor historis yang dipakai peserta
        // tetapi tidak pernah tercatat pada pivot (data impor lama) membuat
        // penambahan cabor apa pun ditolak dengan pesan "mengeluarkan cabor".
        // Cabor historis itu dilaporkan terpisah lewat detail event
        // (`cabor_riwayat_di_luar_daftar`) dan hanya masuk ke daftar bila
        // pengelola mencentangnya secara eksplisit.
        if ($kirimCabor) {
            $caborBaru = array_map('intval', $data['cabor_ids'] ?? []);
            $caborLama = $event->cabors()->pluck('cabors.id')->map('intval')->all();

            $caborTerpakai = (clone $riwayat)->whereNotNull('cabor_id')
                ->distinct()->pluck('cabor_id')->map('intval')->all();

            $dilepas = array_values(array_intersect(array_diff($caborLama, $caborBaru), $caborTerpakai));

            if ($dilepas !== []) {
                $nama = Cabor::whereIn('id', $dilepas)->pluck('nama')->implode(', ');

                return 'Cabang olahraga berikut masih dipakai keikutsertaan peserta pada kegiatan ini: '
                    . $nama . '. Hapus atau pindahkan keikutsertaannya lebih dulu sebelum '
                    . 'mengeluarkan cabor tersebut dari daftar kegiatan.';
            }
        }

        return null;
    }

    // ── Cabor filter by jenis_id ─────────────────────────────

    /**
     * Daftar cabor yang sesuai dengan jenis event.
     * jenis_id=1 → olahraga_prestasi, jenis_id=2 → olahraga_masyarakat
     */
    public function caborByJenis(int $jenisId)
    {
        $tipe = match($jenisId) {
            1 => 'olahraga_prestasi',
            2 => 'olahraga_masyarakat',
            default => null,
        };

        $query = Cabor::orderBy('nama');
        if ($tipe) $query->where('tipe', $tipe);

        return response()->json($query->get(['id', 'nama', 'tipe']));
    }

    // ── Riwayat per Event ────────────────────────────────────

    public function destroy(Event $event)
    {
        $this->pastikanTerlihatOperasional($event);

        if (! KewenanganEvent::bolehKelola(auth()->user(), $event)) {
            return response()->json(['message' => KewenanganEvent::PESAN_BUKAN_PENGELOLA], 403);
        }

        EventEditLog::create([
            'event_id'   => $event->id,
            'user_id'    => auth()->id(),
            'action'     => 'delete',
            'changes'    => json_encode($event->toArray()),
            'ip_address' => request()->ip(),
        ]);

        $nama = $event->nama;
        LogSistem::catat('DELETE', 'Event', "Menghapus event: {$nama}", $event->toArray());
        $event->delete();
        return response()->json(['message' => 'Event berhasil dihapus']);
    }

    /**
     * Daftar peserta & hasil sebuah Event.
     *
     * Nama peserta disajikan sebagai proyeksi terbatas (id + nama saja) agar
     * peserta lintas domisili tetap terbaca pada Event yang boleh diakses akun,
     * tanpa membuka objek Orang, NIK, kontak, atau alamat. Akses Event sendiri
     * tetap dijaga route model binding yang ter-scope. Hak edit/hapus dan hak
     * mengajukan koreksi dikirim sebagai flag terpisah yang dihitung server.
     */
    public function riwayat(Event $event)
    {
        $this->pastikanTerlihatOperasional($event);

        // Event multi-cabor boleh terlihat oleh akun yang salah satu cabornya
        // termasuk daftar cabor event. Itu tidak berarti seluruh peserta event
        // ikut terbuka: baris di luar cabor cakupan akun tidak dikirim.
        $riwayat = $this->batasiRiwayatOrang(
                $event->riwayat()->with(['cabor:id,nama', 'kab_kota:id,name'])
            )->get();

        // Proyeksi nama dibatasi tegas pada peserta event yang diminta saja.
        $idPeserta = $riwayat->pluck('orang_id')->filter()->unique();
        $namaPeserta = $idPeserta->isEmpty()
            ? collect()
            : Orang::withoutGlobalScope('tenancy')
                ->withTrashed()
                ->whereIn('id', $idPeserta)
                ->pluck('nama', 'id');

        $user = auth()->user();

        // Hak kelola dihitung sekali untuk event, lalu dipadankan dengan
        // peserta yang terjangkau akun (kewenangan atas Orang). Keduanya wajib.
        $kelolaEvent = KewenanganEvent::bolehKelola($user, $event);
        $koreksiKontingen = $user && $user->hasAnyRole(KewenanganEvent::KOREKSI_KONTINGEN)
            && ! \App\Support\KewenanganModul::hanyaBaca($user);
        $pesertaTerjangkau = ($kelolaEvent || $koreksiKontingen) && $idPeserta->isNotEmpty()
            ? Orang::withTrashed()->whereIn('id', $idPeserta)->pluck('id')->map(fn ($id) => (int) $id)->flip()
            : collect();

        return response()->json($riwayat->map(function ($r) use ($namaPeserta, $user, $kelolaEvent, $koreksiKontingen, $pesertaTerjangkau) {
            $baris = [
                'id' => $r->id,
                'event_id' => $r->event_id,
                'orang_id' => $r->orang_id,
                // null berarti record Orang memang tidak tersedia.
                'peserta' => $r->orang_id && isset($namaPeserta[$r->orang_id])
                    ? ['id' => $r->orang_id, 'nama' => $namaPeserta[$r->orang_id]]
                    : null,
                'cabor_id' => $r->cabor_id,
                'cabor' => $r->cabor ? ['id' => $r->cabor->id, 'nama' => $r->cabor->nama] : null,
                'kategori' => $r->kategori,
                'prestasi' => $r->prestasi,
                'medali' => $r->medali,
                'tanggal' => $r->tanggal?->format('Y-m-d'),
                'keterangan' => $r->keterangan,
                'kab_kota_id' => $r->kab_kota_id,
                'kab_kota' => $r->kab_kota ? ['id' => $r->kab_kota->id, 'name' => $r->kab_kota->name] : null,
            ];

            $terjangkau = $pesertaTerjangkau->has((int) $r->orang_id);
            $baris['dapat_dikelola'] = $kelolaEvent && $terjangkau;
            $baris['dapat_dikoreksi_kontingen'] = ! $baris['dapat_dikelola'] && $koreksiKontingen && $terjangkau;
            $baris['dapat_diajukan_koreksi'] = $this->dapatMengajukanKoreksiKontingen($r, $user);

            return $baris;
        }));
    }

    /**
     * Peserta dan hasil kegiatan untuk permukaan PUBLIK.
     *
     * Kebijakan yang sama dengan halaman /agenda/{event}: hanya kegiatan
     * terpublikasi, dan hanya kolom yang memang tampil di halaman publik
     * (nama peserta, cabor, kontingen, kategori, prestasi, medali). Tidak ada
     * NIK, kontak, keterangan internal, maupun flag kewenangan admin.
     */
    public function publicRiwayat(int $id)
    {
        $event = Event::withoutGlobalScope('tenancy')->terpublikasi()->find($id, ['id', 'jenis_id', 'jenis_event']);

        if (! $event) {
            return response()->json(['message' => 'Kegiatan tidak ditemukan.'], 404);
        }

        $riwayat = $event->riwayat()
            ->with(['cabor:id,nama', 'kab_kota:id,name'])
            ->orderByRaw("CASE medali WHEN 'emas' THEN 1 WHEN 'perak' THEN 2 WHEN 'perunggu' THEN 3 ELSE 4 END")
            ->orderBy('kategori')
            ->orderBy('id')
            ->limit(500)
            ->get(['id', 'event_id', 'orang_id', 'cabor_id', 'kab_kota_id', 'kategori', 'prestasi', 'medali']);

        $nama = Orang::withoutGlobalScope('tenancy')->withTrashed()
            ->whereIn('id', $riwayat->pluck('orang_id')->filter()->unique())
            ->pluck('nama', 'id');

        $medaliBerlaku = ModeKegiatan::untuk($event)->medaliBerlaku();

        return response()->json($riwayat->map(fn ($r) => [
            'peserta'   => $nama[$r->orang_id] ?? null,
            'cabor'     => $r->cabor?->nama,
            'kontingen' => $r->kab_kota?->name,
            'kategori'  => $r->kategori,
            'prestasi'  => $r->prestasi,
            'medali'    => $medaliBerlaku ? $r->medali : null,
        ])->values());
    }

    /**
     * Detail UMUM satu kegiatan untuk kalender (pengunjung maupun akun yang
     * masuk).
     *
     * Payload disusun kolom per kolom — bukan model utuh — dan hanya untuk
     * kegiatan terpublikasi. Tidak ada flag kewenangan, log, dokumen, atau
     * objek peserta. Status persetujuan dibedakan dari status pelaksanaan:
     * yang disaring adalah persetujuan, sedangkan pelaksanaan (aktif, selesai,
     * dibatalkan) ditampilkan sebagai label.
     */
    public function publicShow(int $id)
    {
        $event = Event::withoutGlobalScope('tenancy')->terpublikasi()
            ->with(['jenis:id,nama', 'skala:id,nama', 'cabors:id,nama'])
            ->find($id, ['id', 'jenis_id', 'skala_id', 'kab_kota_id', 'nama', 'tahun', 'jenis_event',
                         'penyelenggara', 'lokasi_kegiatan', 'tanggal_mulai', 'tanggal_selesai',
                         'status', 'disabilitas']);

        if (! $event) {
            return response()->json(['message' => 'Kegiatan tidak ditemukan.'], 404);
        }

        return response()->json($this->payloadKegiatanPublik($event, true));
    }

    /**
     * Susunan kolom publik sebuah kegiatan, dipakai daftar dan detail kalender.
     *
     * @return array<string, mixed>
     */
    private function payloadKegiatanPublik(Event $event, bool $lengkap = false, $namaWilayah = null): array
    {
        $wilayah = null;
        if ($event->kab_kota_id) {
            $wilayah = $namaWilayah !== null
                ? ($namaWilayah[$event->kab_kota_id] ?? null)
                : \App\Models\KabKota::whereKey($event->kab_kota_id)->value('name');
        }
        $mode = ModeKegiatan::untuk($event);

        $data = [
            'id'               => $event->id,
            'nama'             => $event->nama,
            'tahun'            => $event->tahun,
            'domain'           => $event->jenis?->nama,
            'jenis_id'         => $event->jenis_id,
            'jenis_event'      => $event->jenis_event,
            'bentuk'           => $mode->bentukPublik(),
            'skala'            => $event->skala?->nama,
            'wilayah'          => $wilayah,
            'penyelenggara'    => $event->penyelenggara,
            'lokasi_kegiatan'  => $event->lokasi_kegiatan,
            'tanggal_mulai'    => $event->tanggal_mulai?->format('Y-m-d'),
            'tanggal_selesai'  => $event->tanggal_selesai?->format('Y-m-d'),
            'status'           => $event->status,
            'status_label'     => match ($event->status) {
                'dibatalkan' => 'Dibatalkan',
                'selesai'    => 'Selesai',
                default      => 'Aktif / Terjadwal',
            },
            'disabilitas'      => (bool) $event->disabilitas,
            'cabors'           => $mode->caborBerlaku()
                ? $event->cabors->map(fn ($c) => ['id' => $c->id, 'nama' => $c->nama])->values()
                : [],
            'tautan_publik'    => url('/agenda/' . $event->id),
        ];

        if ($lengkap) {
            $data['mode'] = $mode->mode();
            $data['medali_berlaku'] = $mode->medaliBerlaku();
            // Rekap hasil hanya untuk kegiatan berbasis medali. Pelatihan tidak
            // pernah memakai narasi medali.
            $data['rekap_medali'] = $mode->medaliBerlaku()
                ? \App\Support\KlasemenMedali::hitungRekap(
                    $event->riwayat()
                        ->whereIn('medali', ['emas', 'perak', 'perunggu'])
                        ->get(['id', 'event_id', 'cabor_id', 'kategori', 'kab_kota_id', 'medali'])
                )
                : null;
            $data['jumlah_peserta'] = $event->riwayat()->count();
        }

        return $data;
    }

    // ── Import Riwayat dari Excel ─────────────────────────────

    /**
     * Import hasil/riwayat event dari file Excel.
     * Kolom yang dibutuhkan: NIK, Nama, Cabor, Kategori, Prestasi, Medali, Tanggal, Keterangan
     * Validasi: NIK/Nama WAJIB ditemukan di tabel orang — jika tidak → skip + catat error.
     */
    public function downloadTemplateRiwayat(Event $event)
    {
        $this->pastikanTerlihatOperasional($event);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new class($event) implements \Maatwebsite\Excel\Concerns\WithMultipleSheets {
                private $event;
                public function __construct($event) { $this->event = $event; }
                
                public function sheets(): array {
                    $headers = ['NIK', 'NAMA', 'CABOR', 'KATEGORI_PERTANDINGAN', 'KONTINGEN_KAB_KOTA', 'PRESTASI', 'MEDALI', 'TANGGAL_MEDALI', 'KETERANGAN'];
                    
                    $sheet1 = new class($headers) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles, \Maatwebsite\Excel\Concerns\WithTitle {
                        private array $h;
                        public function __construct(array $h) { $this->h = $h; }
                        public function headings(): array { return $this->h; }
                        public function array(): array { return []; }
                        public function title(): string { return 'Template Input'; }
                        public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $s) {
                            return [1 => [
                                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '1A56DB']],
                            ]];
                        }
                    };

                    $sheet2 = new class($this->event) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithTitle, \Maatwebsite\Excel\Concerns\WithStyles {
                        private $event;
                        public function __construct($event) { $this->event = $event; }
                        public function title(): string { return 'Panduan & Referensi Data'; }
                        public function array(): array {
                            $data = [
                                ['PANDUAN PENGISIAN EXCEL', ''],
                                ['1. NIK / NAMA', 'Wajib diisi. NIK (16 digit) lebih diprioritaskan. Peserta harus sudah ada di master data Orang.'],
                                ['2. CABOR', 'Wajib disi dengan salah satu cabang olahraga di event ini. (Lihat daftar Cabor di bawah)'],
                                ['3. KATEGORI_PERTANDINGAN', 'Bebas (Opsional). Contoh: -60kg Putra, Ganda Campuran.'],
                                ['4. KONTINGEN_KAB_KOTA', 'Opsional. Nama kontingen harus sesuai database. (Lihat daftar Kab/Kota di bawah)'],
                                ['5. PRESTASI', 'Bebas (Opsional). Contoh: Juara 1, Runner Up.'],
                                ['6. MEDALI', 'Opsional. Hanya menerima nilai: emas, perak, perunggu, atau - (strip).'],
                                ['7. TANGGAL_MEDALI', 'Opsional. Format penulisan tanggal Excel biasa (cth: YYYY-MM-DD).'],
                                ['8. KETERANGAN', 'Bebas (Opsional).'],
                                ['', ''],
                                ['REFERENSI CABOR (Khusus Event Ini)', ''],
                            ];
                            
                            foreach($this->event->cabors as $c) {
                                $data[] = ['- ' . $c->nama, ''];
                            }
                            
                            $data[] = ['', ''];
                            $data[] = ['REFERENSI KONTINGEN KAB/KOTA', ''];
                            
                            $kabKotas = \App\Models\KabKota::orderBy('name')->get();
                            foreach($kabKotas as $k) {
                                $data[] = ['- ' . $k->name, ''];
                            }
                            
                            return $data;
                        }
                        public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $s) {
                            $s->getColumnDimension('A')->setWidth(35);
                            $s->getColumnDimension('B')->setWidth(80);
                            
                            // Hitung posisi judul referensi cabor
                            $caborRow = 11;
                            
                            return [
                                1 => ['font' => ['bold' => true, 'size' => 12]],
                                $caborRow => ['font' => ['bold' => true, 'size' => 12]],
                            ];
                        }
                    };

                    return [$sheet1, $sheet2];
                }
            },
            "template_peserta_{$event->id}.xlsx"
        );
    }

    public function exportRiwayat(Event $event)
    {
        $this->pastikanTerlihatOperasional($event);

        // Ekspor mengikuti aturan yang sama dengan daftar peserta: baris
        // dibatasi cabor cakupan akun, nama memakai proyeksi terbatas, dan NIK
        // hanya diisi untuk peserta yang memang terjangkau akun (relasi `orang`
        // melewati TenancyScope). Sebelumnya NIK seluruh peserta event ikut
        // terekspor walau pesertanya di luar cakupan.
        $riwayat = $this->batasiRiwayatOrang($event->riwayat())
            ->with(['orang:id,nama,nik', 'cabor:id,nama', 'kab_kota:id,name'])
            ->orderBy('created_at', 'desc')
            ->get();

        $namaPeserta = Orang::withoutGlobalScope('tenancy')->withTrashed()
            ->whereIn('id', $riwayat->pluck('orang_id')->filter()->unique())
            ->pluck('nama', 'id');

        $data = $riwayat->map(function ($r, $idx) use ($namaPeserta) {
            return [
                'No' => $idx + 1,
                'NIK' => $r->orang?->nik,
                'Nama' => $namaPeserta[$r->orang_id] ?? null,
                'Cabor' => $r->cabor?->nama,
                'Kategori' => $r->kategori,
                'Kontingen' => $r->kab_kota?->name,
                'Prestasi' => $r->prestasi,
                'Medali' => $r->medali,
                'Tanggal' => $r->tanggal ? $r->tanggal->format('Y-m-d') : '',
                'Keterangan' => $r->keterangan,
            ];
        })->toArray();

        $headers = ['NO', 'NIK', 'NAMA', 'CABOR', 'KATEGORI_PERTANDINGAN', 'KONTINGEN_KAB_KOTA', 'PRESTASI', 'MEDALI', 'TANGGAL_MEDALI', 'KETERANGAN'];

        return \Maatwebsite\Excel\Facades\Excel::download(
            new class($data, $headers) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles {
                private array $d;
                private array $h;
                public function __construct(array $d, array $h) { $this->d = $d; $this->h = $h; }
                public function headings(): array { return $this->h; }
                public function array(): array { return $this->d; }
                public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $s) {
                    return [1 => [
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '198754']],
                    ]];
                }
            },
            "peserta_event_{$event->id}.xlsx"
        );
    }

    /**
     * Import riwayat — DINONAKTIFKAN SEMENTARA.
     *
     * Peserta hanya boleh ditentukan lewat NIK, dan pencocokan NIK belum
     * tersedia karena kolomnya terenkripsi tanpa blind index (B-11). Nama tidak
     * boleh dipakai sebagai penentu identitas, sehingga tidak ada cara aman
     * menetapkan orang_id pada berkas impor. Permintaan langsung pun ditolak
     * tanpa menyentuh database; input manual tetap tersedia.
     */
    public function importRiwayat(Request $request, Event $event)
    {
        abort(503, 'Impor riwayat sementara belum tersedia. Silakan gunakan Tambah Peserta.');
    }

    /**
     * Pemrosesan berkas impor — belum dipakai sampai B-11 selesai.
     *
     * Dipertahankan agar aturan otorisasi yang sudah disepakati tidak hilang:
     * event tujuan mengikuti route binding yang ter-scope, peserta ditentukan
     * hanya lewat NIK, kontingen mengikuti KontingenRiwayatPolicy, dan setiap
     * kegagalan validasi baris membatalkan seluruh berkas sebelum ada
     * penyimpanan. Belum diuji karena endpoint publiknya dinonaktifkan.
     */
    private function prosesImporRiwayat(Request $request, Event $event)
    {
        // Impor menulis peserta, jadi tunduk pada hak kelola event yang sama
        // dengan jalur tambah manual.
        if (! KewenanganEvent::bolehKelola(auth()->user(), $event)) {
            abort(403, KewenanganEvent::PESAN_BUKAN_PENGELOLA);
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $rows = \Maatwebsite\Excel\Facades\Excel::toArray([], $request->file('file'));
        if (empty($rows[0]) || count($rows[0]) < 2) {
            return response()->json(['message' => 'File kosong atau format tidak sesuai (minimal ada header dan 1 baris data)'], 422);
        }

        $headers = array_map('strtolower', array_map('trim', $rows[0][0]));
        $dataRows = array_slice($rows[0], 1);

        $berhasil = 0;
        $siap     = [];
        $kabKotaCache = \App\Models\KabKota::pluck('id', 'name')->mapWithKeys(fn($id, $name) => [strtolower(trim($name)) => $id])->toArray();

        // Pass 1 — seluruh baris diperiksa sebelum ada penyimpanan. Setiap
        // kegagalan validasi membatalkan seluruh berkas, sehingga tidak pernah
        // ada simpanan parsial.
        foreach ($dataRows as $idx => $row) {
            $line = $idx + 2;
            $map  = array_combine($headers, array_pad($row, count($headers), null));

            $nik = trim((string)($map['nik'] ?? ''));

            // Identitas peserta hanya ditentukan lewat NIK; nama tidak pernah
            // menjadi penentu orang_id. Lookup mengikuti scope akses Orang.
            $orang = $nik ? Orang::where('nik', $nik)->first() : null;

            if (!$orang) {
                // Satu alasan seragam: tidak boleh terbaca apakah peserta ada
                // di sistem tetapi berada di luar kewenangan akun. NIK tidak
                // pernah dikembalikan pada pesan.
                abort(422, "Baris {$line}: peserta tidak dapat diproses. Periksa NIK pada baris tersebut atau hubungi Admin Dispora Provinsi.");
            }

            // Cari Kontingen Kab/Kota
            $kontingenNama = trim((string)($map['kontingen_kab_kota'] ?? ''));
            $kabKotaId = null;
            if ($kontingenNama) {
                $kabKotaId = $kabKotaCache[strtolower($kontingenNama)] ?? null;
                if (!$kabKotaId) {
                    abort(422, "Baris {$line}: kontingen Kab/Kota '{$kontingenNama}' tidak dikenali.");
                }
            }

            $caborNama = trim((string)($map['cabor'] ?? ''));
            $cabor = $caborNama ? Cabor::where('nama', 'like', "%{$caborNama}%")->first() : null;

            $medali = strtolower(trim((string)($map['medali'] ?? '')));
            if (!in_array($medali, ['emas', 'perak', 'perunggu', '-'])) {
                $medali = null;
            }
            
            $tanggal = trim((string)($map['tanggal_medali'] ?? ''));
            if (is_numeric($tanggal)) {
                try { $tanggal = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((int)$tanggal)->format('Y-m-d'); }
                catch (\Throwable) { $tanggal = null; }
            } else if ($tanggal) {
                try { $tanggal = date('Y-m-d', strtotime($tanggal)); }
                catch (\Throwable) { $tanggal = null; }
            }

            // Aturan kontingen yang sama dengan input manual (trait
            // KontingenRiwayatPolicy): akun kab/kota hanya boleh kontingen
            // wilayahnya, kontingen kosong memakai wilayah akun, dan kontingen
            // wilayah lain menolak seluruh impor dengan menyebut nomor baris.
            $kabKotaId = $this->resolveKontingenForCreate(
                ['kab_kota_id' => $kabKotaId],
                "Baris {$line}"
            );

            $siap[] = [
                'event_id'  => $event->id,
                'orang_id'  => $orang->id,
                'cabor_id'  => $cabor?->id,
                'kab_kota_id' => $kabKotaId,
                'kategori'  => trim((string)($map['kategori_pertandingan'] ?? '')) ?: null,
                'prestasi'  => trim((string)($map['prestasi'] ?? '')) ?: null,
                'medali'    => $medali,
                'tanggal'   => $tanggal,
                'keterangan'=> trim((string)($map['keterangan'] ?? '')) ?: null,
            ];
        }

        // Pass 2 — penyimpanan dalam satu transaksi.
        DB::transaction(function () use ($siap, &$berhasil) {
            foreach ($siap as $baris) {
                RiwayatEvent::create($baris);
                $berhasil++;
            }
        });

        LogSistem::catat('IMPORT', 'RiwayatEvent', "Import riwayat event '{$event->nama}': {$berhasil} baris");

        return response()->json([
            'total'    => count($dataRows),
            'berhasil' => $berhasil,
        ]);
    }

    // ── Public Event Index (untuk kalender) ──────────────────

    /**
     * Public listing event — support filter bulan/tahun untuk kalender.
     * ISO 27001: Hanya return field yang dibutuhkan publik.
     */
    public function publicIndex(Request $request)
    {
        $request->validate([
            'month'       => 'nullable|integer|min:1|max:12',
            'year'        => 'nullable|integer|min:2020|max:2099',
            // Rentang tanggal tampilan kalender (FullCalendar).
            'start'       => 'nullable|date',
            'end'         => 'nullable|date|after_or_equal:start',
            'jenis_id'    => 'nullable|integer|exists:jenis,id',
            'cabor_id'    => 'nullable|integer|exists:cabors,id',
            'kab_kota_id' => 'nullable|integer|exists:kab_kota,id',
            'jenis_event' => 'nullable|in:single event,multi event,pelatihan,perlombaan',
            'status'      => 'nullable|in:aktif,selesai,dibatalkan',
            'search'      => 'nullable|string|max:100',
            'per_page'    => 'nullable|integer|min:1|max:500',
        ]);

        // T-3: only approved events may be published. Cancelled-but-approved
        // events stay in the list so the public can see they were called off.
        //
        // Endpoint ini sengaja lintas domain/cabor/wilayah — ia melayani
        // kalender umum, bukan modul operasional. Karena itu kolomnya disusun
        // eksplisit (payloadKegiatanPublik) dan tidak ada flag kewenangan,
        // status persetujuan, pembuat, maupun dokumen yang ikut terkirim.
        $query = Event::withoutGlobalScope('tenancy')->terpublikasi()
            ->with(['jenis:id,nama', 'skala:id,nama', 'cabors:id,nama'])
            ->select('id', 'jenis_id', 'kab_kota_id', 'nama', 'tahun', 'skala_id', 'jenis_event',
                     'penyelenggara', 'lokasi_kegiatan',
                     'tanggal_mulai', 'tanggal_selesai', 'status', 'disabilitas');

        if ($request->filled('start') && $request->filled('end')) {
            // Kegiatan yang beririsan dengan rentang tampilan, dikelompokkan
            // supaya OR tidak lolos dari filter persetujuan di atas.
            $mulai = $request->date('start')->toDateString();
            $selesai = $request->date('end')->toDateString();
            $query->where(function ($g) use ($mulai, $selesai) {
                $g->whereDate('tanggal_mulai', '<=', $selesai)
                  ->whereRaw('COALESCE(tanggal_selesai, tanggal_mulai) >= ?', [$mulai]);
            });
        }

        if ($request->month && $request->year) {
            // The month window must stay inside a single group, otherwise the
            // trailing orWhere would escape the approval filter above and leak
            // unapproved events.
            $query->where(function ($group) use ($request) {
                $group->where(function ($q) use ($request) {
                    $q->whereMonth('tanggal_mulai', $request->month)
                      ->whereYear('tanggal_mulai', $request->year);
                })->orWhere(function ($q) use ($request) {
                    $q->whereMonth('tanggal_selesai', $request->month)
                      ->whereYear('tanggal_selesai', $request->year);
                });
            });
        } elseif ($request->year) {
            $query->whereYear('tanggal_mulai', $request->year);
        }

        if ($request->filled('jenis_id'))    $query->where('jenis_id', (int) $request->jenis_id);
        if ($request->filled('kab_kota_id')) $query->where('kab_kota_id', (int) $request->kab_kota_id);
        if ($request->filled('jenis_event')) $query->where('jenis_event', $request->jenis_event);
        if ($request->filled('status'))      $query->where('status', $request->status);
        if ($request->filled('cabor_id')) {
            $query->whereHas('cabors', fn ($c) => $c->where('cabors.id', (int) $request->cabor_id));
        }
        if ($request->filled('search')) {
            $kata = $request->search;
            $query->where(fn ($w) => $w->where('nama', 'like', "%{$kata}%")
                                       ->orWhere('lokasi_kegiatan', 'like', "%{$kata}%"));
        }

        $halaman = $query->orderBy('tanggal_mulai', 'desc')
            ->paginate((int) $request->input('per_page', 50));

        $namaWilayah = \App\Models\KabKota::whereIn('id', $halaman->getCollection()->pluck('kab_kota_id')->filter()->unique())
            ->pluck('name', 'id');

        $halaman->setCollection(
            $halaman->getCollection()->map(fn (Event $e) => $this->payloadKegiatanPublik($e, false, $namaWilayah))
        );

        return response()->json($halaman);
    }

    // ── Approval & Audit ─────────────────────────────────────

    public function approve(Event $event)
    {
        $user = auth()->user();
        if (!$user->hasRole('SuperAdmin') && !$user->hasRole('Admin Dispora Provinsi')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $old = $event->toArray();
        $event->update(['approval_status' => 'approved']);

        EventEditLog::create([
            'event_id' => $event->id,
            'user_id' => auth()->id(),
            'action' => 'approve',
            'changes' => json_encode(['old' => $old, 'new' => $event->fresh()->toArray()]),
            'ip_address' => request()->ip(),
        ]);
        LogSistem::catat('APPROVE', 'Event', "Approve event: {$event->nama}");

        // Persetujuan sudah tersimpan sebelum baris ini; kegagalan notifikasi
        // tidak boleh membuat antarmuka menyatakan persetujuannya gagal.
        $this->kirimNotifikasi(fn () => $this->notifyEventApproved($event), "persetujuan event #{$event->id}");

        return response()->json(['message' => 'Event berhasil disetujui', 'event' => $event->fresh()]);
    }

    public function reject(Request $request, Event $event)
    {
        $user = auth()->user();
        if (!$user->hasRole('SuperAdmin') && !$user->hasRole('Admin Dispora Provinsi')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate(['alasan' => 'required|string|max:500']);
        $event->update(['approval_status' => 'rejected']);

        EventEditLog::create([
            'event_id' => $event->id,
            'user_id' => auth()->id(),
            'action' => 'reject',
            'changes' => json_encode(['alasan' => $request->alasan]),
            'ip_address' => request()->ip(),
        ]);
        LogSistem::catat('REJECT', 'Event', "Reject event: {$event->nama}. Alasan: {$request->alasan}");

        // Sama seperti approve: penolakan sudah tersimpan sebelum baris ini.
        $this->kirimNotifikasi(
            fn () => $this->notifyEventRejected($event, $request->alasan),
            "penolakan event #{$event->id}"
        );

        return response()->json(['message' => 'Event ditolak']);
    }

    /**
     * Log perubahan event berisi salinan data lama/baru dan identitas pengubah,
     * jadi hanya untuk pengelola event dan role penyetuju — bukan untuk setiap
     * akun yang sekadar dapat melihat event.
     */
    public function editLogs(Event $event)
    {
        $this->pastikanTerlihatOperasional($event);

        $user = auth()->user();
        if (! KewenanganEvent::bolehKelola($user, $event) && ! $user?->hasAnyRole(['SuperAdmin', 'Admin Dispora Provinsi'])) {
            return response()->json(['message' => 'Log perubahan hanya tersedia bagi pengelola event.'], 403);
        }

        return response()->json($event->editLogs()->with('user:id,name')->latest()->get());
    }

    // ── Notifikasi Helper ────────────────────────────────────

    /**
     * Menjalankan pengiriman notifikasi yang sudah berada di luar transaksi.
     *
     * Kegagalan di sini dicatat sebagai galat, bukan diteruskan ke pengguna,
     * karena perubahan datanya sudah ter-commit: melaporkan "gagal menyimpan"
     * pada titik ini akan menyesatkan dan mendorong percobaan ulang yang
     * menghasilkan duplikat. Ini bukan menelan exception agar terlihat
     * berhasil — yang dilaporkan berhasil memang benar-benar tersimpan, dan
     * kegagalan notifikasinya tetap terekam di log.
     */
    private function kirimNotifikasi(callable $kirim, string $konteks): void
    {
        try {
            $kirim();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error(
                "Notifikasi gagal dikirim untuk {$konteks}: {$e->getMessage()}",
                ['exception' => $e]
            );
        }
    }

    private function notifyApprovalNeeded(Event $event)
    {
        $users = User::whereHas('roles', function($q) {
            $q->where('name', 'Admin Dispora Provinsi');
        })->get();
        Notification::send($users, new EventApprovalNeededNotification($event));
    }

    private function notifyEventCreated(Event $event)
    {
        $users = User::where('id', '!=', auth()->id())
            ->where('is_active', true)
            ->where(function($q) use ($event) {
                $q->where('jenis_id', $event->jenis_id)
                  ->orWhereNull('jenis_id');
            })
            ->where(function($q) use ($event) {
                if ($event->skala && $event->skala->nama === 'Daerah') {
                    $q->where('kab_kota_id', $event->kab_kota_id)
                      ->orWhereNull('kab_kota_id');
                }
            })
            ->get()
            ->filter(function($user) use ($event) {
                if ($user->cabor_id) {
                    return $event->cabors->pluck('id')->contains($user->cabor_id);
                }
                return true;
            });

        Notification::send($users, new EventCreatedNotification($event));
    }

    private function notifyEventApproved(Event $event)
    {
        $users = collect([$event->creator])->filter();
        Notification::send($users, new EventApprovedNotification($event));
        
        // Also notify users who can see it
        $this->notifyEventCreated($event);
    }

    private function notifyEventRejected(Event $event, $alasan)
    {
        if ($event->creator) {
            $event->creator->notify(new EventRejectedNotification($event, $alasan));
        }
    }
}
