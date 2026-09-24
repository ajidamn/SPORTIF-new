<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\LogSistem;
use App\Models\Orang;
use App\Models\RiwayatEvent;
use App\Support\KewenanganEvent;
use App\Support\ModeKegiatan;
use App\Traits\KeikutsertaanEventPolicy;
use App\Traits\KontingenRiwayatPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RiwayatEventController extends Controller
{
    use KeikutsertaanEventPolicy;
    use KontingenRiwayatPolicy;
    use \App\Traits\MenjagaCakupan;

    /**
     * Ownership check for a riwayat that is addressed directly by id.
     *
     * Authority over a riwayat follows authority over its participant (Orang),
     * not the location where the Event took place. Orang is guarded by
     * TenancyScope, so an out-of-scope participant resolves to nothing and the
     * riwayat is treated as not found — the same behaviour as accessing that
     * participant directly.
     */
    protected function authorizeRiwayatOwnership(RiwayatEvent $riwayatEvent): void
    {
        if (! $this->riwayatDapatDiakses($riwayatEvent)) {
            abort(404);
        }
    }

    /**
     * Target event check for a riwayat that is created or moved by payload.
     *
     * The `exists:events,id` rule only proves the row is there; it says nothing
     * about whether this account may use that event. Event is guarded by
     * TenancyScope, so resolving the id through the model is what proves access.
     * A soft-deleted event is never a valid new target, so the normal scope is
     * used here — no withTrashed.
     */
    protected function authorizeEventAccess($eventId): void
    {
        if ($eventId === null) {
            return;
        }

        if (! KewenanganEvent::terlihat(auth()->user(), (int) $eventId)) {
            abort(403, 'Unauthorized access to this event.');
        }
    }

    /**
     * Event tujuan penulisan keikutsertaan: harus terlihat DAN boleh dikelola
     * akun. Hak membaca event, maupun hak mengedit profil orang, tidak pernah
     * cukup untuk menulis peserta, nomor/kategori, atau hasil.
     */
    protected function authorizeEventKelola($eventId): Event
    {
        $this->authorizeEventAccess($eventId);

        $event = Event::findOrFail($eventId);

        if (! KewenanganEvent::bolehKelola(auth()->user(), $event)) {
            abort(403, KewenanganEvent::PESAN_BUKAN_PENGELOLA);
        }

        return $event;
    }

    /**
     * Hanya kontingen yang berubah pada permintaan edit ini — field lain tidak
     * dikirim, atau dikirim dengan nilai yang sama dengan yang tersimpan.
     */
    private function hanyaKontingenBerubah(RiwayatEvent $riwayat, array $data): bool
    {
        if (! array_key_exists('kab_kota_id', $data)) {
            return false;
        }

        foreach ($data as $kolom => $nilai) {
            if ($kolom === 'kab_kota_id') {
                continue;
            }

            $lama = $riwayat->getAttribute($kolom);

            if ($kolom === 'tanggal') {
                $lama = $lama ? $lama->format('Y-m-d') : null;
                $nilai = $nilai ? date('Y-m-d', strtotime((string) $nilai)) : null;
            } elseif ($kolom === 'kategori') {
                $lama = $this->normalkanPengelompokan($lama);
                $nilai = $this->normalkanPengelompokan($nilai);
            } elseif ($kolom === 'medali') {
                $lama = $lama === '-' ? null : $lama;
                $nilai = $nilai === '-' ? null : $nilai;
            }

            if ((string) ($lama ?? '') !== (string) ($nilai ?? '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Riwayat event milik orang tertentu (untuk Tab 3 pada modal orang).
     */
    public function indexByOrang(Orang $orang)
    {
        // Riwayat dibaca menurut kewenangan atas orangnya (route binding
        // ter-scope) dan dibatasi cabor cakupan akun, sama seperti detail
        // orang dan daftar peserta event.
        $riwayat = $this->batasiRiwayatOrang($orang->riwayatEvent())
            ->with(['cabor:id,nama', 'pelatih:id,nama'])
            ->orderBy('tanggal', 'desc')
            ->get();

        // Nama event diproyeksikan terbatas supaya riwayat pada event yang
        // tidak terlihat di modul operasional tetap terbaca (baca saja), tanpa
        // membuka detail event itu.
        $event = Event::withoutGlobalScope('tenancy')->withTrashed()
            ->whereIn('id', $riwayat->pluck('event_id')->unique())
            ->get(['id', 'nama', 'jenis_event', 'status', 'tahun', 'created_by'])
            ->keyBy('id');

        $user = auth()->user();
        $kelola = [];

        return response()->json($riwayat->map(function (RiwayatEvent $r) use ($event, $user, &$kelola) {
            $e = $event->get($r->event_id);
            if ($e && ! array_key_exists($e->id, $kelola)) {
                $kelola[$e->id] = KewenanganEvent::bolehKelola($user, $e);
            }

            $baris = $r->toArray();
            $baris['event'] = $e ? $e->only(['id', 'nama', 'jenis_event', 'status', 'tahun']) : null;
            // Orang sudah terjangkau (route binding), jadi hak tulis baris ini
            // tinggal ditentukan hak kelola event-nya.
            $baris['dapat_dikelola'] = $e ? $kelola[$e->id] : false;

            return $baris;
        })->values());
    }

    /**
     * Tambah satu atau lebih riwayat event ke orang tertentu.
     * Validasi ketat: event_id harus ada, orang_id harus ada.
     */
    public function storeForOrang(Request $request, Orang $orang)
    {
        $request->validate([
            'items'               => 'required|array|min:1',
            'items.*.event_id'    => 'required|exists:events,id',
            'items.*.cabor_id'    => 'nullable|exists:cabors,id',
            'items.*.kab_kota_id' => 'nullable|exists:kab_kota,id',
            'items.*.pelatih_id'  => 'nullable|exists:orang,id',
            'items.*.wasit_id'    => 'nullable|exists:orang,id',
            'items.*.kategori'    => 'nullable|string|max:255',
            'items.*.prestasi'    => 'nullable|string|max:255',
            'items.*.medali'      => 'nullable|in:emas,perak,perunggu,-',
            'items.*.tanggal'     => 'nullable|date',
            'items.*.keterangan'  => 'nullable|string',
        ]);

        // Seluruh item divalidasi sebelum mutasi: satu event atau kontingen
        // terlarang membatalkan permintaan tanpa menyimpan sebagian.
        $kontingen = [];
        $kategori = [];
        $eventItem = [];

        foreach ($request->items as $index => $item) {
            $this->authorizeEventKelola($item['event_id'] ?? null);
            $kontingen[$index] = $this->resolveKontingenForCreate($item);

            // Aturan yang sama dengan jalur massal: nilai pengelompokan
            // dinormalkan, dan cabor harus cocok dengan domain serta daftar
            // cabor event. Tanpa ini, jalur tunggal bisa menembus aturan yang
            // ditegakkan jalur massal.
            $kategori[$index] = $this->normalkanPengelompokan($item['kategori'] ?? null);

            $event = Event::findOrFail($item['event_id']);
            $eventItem[$index] = $event;

            $galatCabor = $this->periksaCaborUntukEvent(
                $event,
                isset($item['cabor_id']) ? (int) $item['cabor_id'] : null,
                'Baris ' . ($index + 1)
            );

            if ($galatCabor !== null) {
                return response()->json(['message' => $galatCabor], 422);
            }
        }

        // Duplikasi di dalam permintaan itu sendiri.
        $sidikJari = [];
        foreach ($request->items as $index => $item) {
            $kunci = implode('|', [
                (int) $item['event_id'],
                $item['cabor_id'] ?? 'null',
                $kategori[$index] ?? 'null',
            ]);

            if (isset($sidikJari[$kunci])) {
                return response()->json([
                    'message' => 'Baris ' . ($index + 1) . ': keikutsertaan yang sama dikirim lebih dari sekali.',
                ], 422);
            }

            $sidikJari[$kunci] = true;
        }

        DB::beginTransaction();
        try {
            $this->kunciEvent(array_map(fn ($i) => (int) $i['event_id'], $request->items));

            // Diperiksa di dalam kunci supaya permintaan bersamaan tidak
            // menyelinap di antara pemeriksaan dan penulisan — termasuk
            // perubahan daftar cabor event yang disimpan bersamaan.
            foreach ($request->items as $index => $item) {
                $galatCabor = $this->periksaCaborUntukEvent(
                    $eventItem[$index]->fresh(),
                    isset($item['cabor_id']) ? (int) $item['cabor_id'] : null,
                    'Baris ' . ($index + 1)
                );

                if ($galatCabor !== null) {
                    DB::rollBack();

                    return response()->json(['message' => $galatCabor], 422);
                }

                $bentrok = $this->keikutsertaanSudahAda(
                    (int) $item['event_id'],
                    [$orang->id],
                    isset($item['cabor_id']) ? (int) $item['cabor_id'] : null,
                    $kategori[$index]
                );

                if ($bentrok !== []) {
                    DB::rollBack();

                    return response()->json([
                        'message' => 'Baris ' . ($index + 1) . ': peserta sudah terdaftar pada '
                            . $this->sebutanPengelompokan($eventItem[$index]) . ' yang sama.',
                    ], 422);
                }
            }

            $created = [];
            foreach ($request->items as $index => $item) {
                $r = RiwayatEvent::create(array_merge($item, [
                    'orang_id' => $orang->id,
                    'kab_kota_id' => $kontingen[$index],
                    'kategori' => $kategori[$index],
                ]));
                $created[] = $r;
            }

            LogSistem::catat('CREATE', 'RiwayatEvent',
                "Menambah " . count($created) . " riwayat event untuk {$orang->nama}"
            );

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['message' => 'Gagal menyimpan: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'message' => count($created) . ' riwayat berhasil ditambahkan',
            'data'    => $created,
        ], 201);
    }

    /**
     * Update satu riwayat event.
     */
    public function update(Request $request, RiwayatEvent $riwayatEvent)
    {
        $this->authorizeRiwayatOwnership($riwayatEvent);

        $data = $request->validate([
            'event_id'   => 'sometimes|exists:events,id',
            'cabor_id'   => 'nullable|exists:cabors,id',
            'kab_kota_id'=> 'nullable|exists:kab_kota,id',
            'pelatih_id' => 'nullable|exists:orang,id',
            'wasit_id'   => 'nullable|exists:orang,id',
            'kategori'   => 'nullable|string|max:255',
            'prestasi'   => 'nullable|string|max:255',
            'medali'     => 'nullable|in:emas,perak,perunggu,-',
            'tanggal'    => 'nullable|date',
            'keterangan' => 'nullable|string',
        ]);

        // Hak tulis keikutsertaan: hak kelola event asal DAN kewenangan atas
        // orangnya (sudah dipastikan di atas). Satu-satunya pengecualian adalah
        // koreksi kontingen hasil aduan oleh role yang ditetapkan, dan hanya
        // bila yang berubah memang kontingennya saja.
        $user = auth()->user();
        if (! KewenanganEvent::bolehKelolaRiwayat($user, $riwayatEvent)) {
            $koreksiSah = KewenanganEvent::bolehKoreksiKontingen($user, $riwayatEvent)
                && $this->hanyaKontingenBerubah($riwayatEvent, $data);

            if (! $koreksiSah) {
                abort(403, KewenanganEvent::PESAN_BUKAN_PENGELOLA);
            }
        }

        // Memindahkan riwayat ke event lain memerlukan hak kelola pada event
        // TUJUAN juga. Tanpa event_id, atau dengan event_id yang sama seperti
        // nilai tersimpan, riwayat tetap pada event lama.
        $eventTujuan = $data['event_id'] ?? null;
        if ($eventTujuan !== null && (int) $eventTujuan !== (int) $riwayatEvent->event_id) {
            $this->authorizeEventKelola($eventTujuan);
        }

        $this->authorizeKontingenChange($riwayatEvent, $data);

        // Aturan yang sama dengan jalur tambah. Edit dapat memindahkan baris ke
        // identitas keikutsertaan yang sudah terisi (mengganti cabor, kategori,
        // atau event), jadi harus diperiksa juga — bukan hanya saat menambah.
        if (array_key_exists('kategori', $data)) {
            $data['kategori'] = $this->normalkanPengelompokan($data['kategori']);
        }

        $eventLamaId = (int) $riwayatEvent->event_id;
        $eventTujuanId = (int) ($data['event_id'] ?? $eventLamaId);
        $eventTujuanModel = Event::withoutGlobalScope('tenancy')->findOrFail($eventTujuanId);

        $caborLama = $riwayatEvent->cabor_id !== null ? (int) $riwayatEvent->cabor_id : null;
        $caborTujuan = array_key_exists('cabor_id', $data)
            ? ($data['cabor_id'] !== null ? (int) $data['cabor_id'] : null)
            : $caborLama;

        $kategoriLama = $this->normalkanPengelompokan($riwayatEvent->kategori);
        $kategoriTujuan = array_key_exists('kategori', $data) ? $data['kategori'] : $kategoriLama;

        // Identitas keikutsertaan hanya diperiksa ulang bila permintaan ini
        // benar-benar mengubahnya. Baris lama yang sudah tidak konsisten —
        // misalnya cabor yang pernah dilepas dari daftar event — tidak boleh
        // membuat penyuntingan field lain ikut gagal.
        $identitasBerubah = $eventTujuanId !== $eventLamaId
            || $caborTujuan !== $caborLama
            || $kategoriTujuan !== $kategoriLama;

        if ($identitasBerubah && $caborTujuan !== null) {
            $galatCabor = $this->periksaCaborUntukEvent(
                $eventTujuanModel,
                $caborTujuan,
                null,
                array_key_exists('cabor_id', $data)
            );

            if ($galatCabor !== null) {
                return response()->json(['message' => $galatCabor], 422);
            }
        }

        DB::beginTransaction();
        try {
            if ($identitasBerubah) {
                $this->kunciEvent([$eventTujuanId, $eventLamaId]);

                if ($caborTujuan !== null) {
                    $galatCabor = $this->periksaCaborUntukEvent(
                        $eventTujuanModel->fresh(),
                        $caborTujuan,
                        null,
                        array_key_exists('cabor_id', $data)
                    );

                    if ($galatCabor !== null) {
                        DB::rollBack();

                        return response()->json(['message' => $galatCabor], 422);
                    }
                }

                $bentrok = $this->keikutsertaanSudahAda(
                    $eventTujuanId,
                    [(int) $riwayatEvent->orang_id],
                    $caborTujuan,
                    $kategoriTujuan,
                    $riwayatEvent->id
                );

                if ($bentrok !== []) {
                    DB::rollBack();

                    return response()->json([
                        'message' => 'Peserta sudah terdaftar pada '
                            . $this->sebutanPengelompokan($eventTujuanModel) . ' yang sama.',
                    ], 422);
                }
            }

            $riwayatEvent->update($data);
            LogSistem::catat('UPDATE', 'RiwayatEvent', "Mengubah riwayat event ID {$riwayatEvent->id}");

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return response()->json($riwayatEvent->load(['event', 'cabor', 'pelatih']));
    }

    /**
     * Hapus satu riwayat event.
     */
    public function destroy(RiwayatEvent $riwayatEvent)
    {
        $this->authorizeRiwayatOwnership($riwayatEvent);

        if (! KewenanganEvent::bolehKelolaRiwayat(auth()->user(), $riwayatEvent)) {
            abort(403, KewenanganEvent::PESAN_BUKAN_PENGELOLA);
        }

        LogSistem::catat('DELETE', 'RiwayatEvent', "Menghapus riwayat event ID {$riwayatEvent->id}");
        $riwayatEvent->delete();
        return response()->json(['message' => 'Riwayat berhasil dihapus']);
    }

    /**
     * Cari orang untuk pemilihan peserta.
     *
     * Hanya nama, SPORTIF ID, dan wilayah yang dikirim — cukup untuk
     * membedakan nama yang sama, tanpa menambah NIK, telepon, atau alamat ke
     * permukaan pencarian. Pencarian berjalan lewat TenancyScope pada Orang,
     * sehingga hasilnya sudah terbatas pada kewenangan akun; tidak ada
     * penyaringan yang hanya mengandalkan UI.
     *
     * Pencarian berdasarkan NIK sengaja dihapus: kolom itu tersimpan
     * terenkripsi, sehingga LIKE terhadapnya tidak pernah cocok sekaligus
     * membuat nilainya ikut terkirim ke klien.
     */
    public function cariOrang(Request $request)
    {
        $request->validate([
            'q'     => 'nullable|string|max:100',
            'limit' => 'nullable|integer|min:1|max:25',
            'page'  => 'nullable|integer|min:1',
        ]);

        $q = trim((string) $request->input('q', ''));
        $limit = (int) $request->input('limit', 10);
        $page = (int) $request->input('page', 1);

        if (mb_strlen($q) < 2) {
            return response()->json([
                'data'  => [],
                'total' => 0,
                'page'  => $page,
                'limit' => $limit,
                'lagi'  => false,
            ]);
        }

        $pencarian = Orang::query()
            ->where(function ($w) use ($q) {
                $w->where('nama', 'like', "%{$q}%")
                  ->orWhere('sportif_id', 'like', "%{$q}%");
            })
            ->with('domisili:id,name')
            ->orderBy('nama');

        $total = (clone $pencarian)->count();

        $hasil = $pencarian
            ->skip(($page - 1) * $limit)
            ->take($limit)
            ->get(['id', 'sportif_id', 'nama', 'domisili_id']);

        return response()->json([
            'data' => $hasil->map(fn ($o) => [
                'id'         => $o->id,
                'nama'       => $o->nama,
                'sportif_id' => $o->sportif_id,
                'wilayah'    => $o->domisili->name ?? null,
            ])->values(),
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            'lagi'  => ($page * $limit) < $total,
        ]);
    }

    /**
     * Tambah banyak peserta sekaligus ke sebuah event.
     *
     * Seluruh batch divalidasi lebih dulu, lalu ditulis dalam satu transaksi:
     * satu peserta yang ditolak membatalkan seluruh permintaan. Tidak ada
     * hasil individu (medali/prestasi) yang diberikan massal di sini —
     * pendaftaran dan pencatatan hasil tetap dua langkah terpisah.
     */
    public function storeBatchForEvent(Request $request, Event $event)
    {
        // Event pada route binding sudah ter-scope; di sini dipastikan pula
        // terlihat menurut status persetujuan dan boleh dikelola akun.
        $this->authorizeEventKelola($event->id);

        $mode = ModeKegiatan::untuk($event);

        $data = $request->validate([
            'orang_ids'   => 'required|array|min:1|max:200',
            'orang_ids.*' => 'required|integer|distinct',
            'cabor_id'    => 'nullable|integer|exists:cabors,id',
            'kategori'    => 'nullable|string|max:150',
            'kab_kota_id' => 'nullable|exists:kab_kota,id',
            'tanggal'     => 'nullable|date',
            'keterangan'  => 'nullable|string|max:1000',
        ], [
            'orang_ids.*.distinct' => 'Terdapat peserta yang dipilih lebih dari sekali.',
        ]);

        $caborId = isset($data['cabor_id']) ? (int) $data['cabor_id'] : null;

        // Aturan cabor dipakai bersama seluruh jalur tulis: domain tanpa cabor
        // menolak nilainya, dan cabor harus terdaftar pada event ini.
        $galatCabor = $this->periksaCaborUntukEvent($event, $caborId);
        if ($galatCabor !== null) {
            return response()->json(['message' => $galatCabor], 422);
        }

        $kategori = $this->normalkanPengelompokan($data['kategori'] ?? null);
        $kontingen = $this->resolveKontingenForCreate($data);

        // Orang dijaga TenancyScope: yang di luar kewenangan tidak pernah
        // ditemukan. Pesannya sengaja tidak membedakan "tidak ada" dari "tidak
        // boleh diakses" supaya tidak membocorkan keberadaan data.
        $idDiminta = array_values(array_unique(array_map('intval', $data['orang_ids'])));
        $idSah = Orang::whereIn('id', $idDiminta)->pluck('id')->all();
        $idTidakSah = array_values(array_diff($idDiminta, $idSah));

        if ($idTidakSah !== []) {
            return response()->json([
                'message' => count($idTidakSah) . ' peserta tidak ditemukan pada Data Orang '
                    . 'atau berada di luar kewenangan akun Anda. '
                    . 'Daftarkan orangnya lebih dulu melalui menu Data Orang.',
                'orang_ids_ditolak' => $idTidakSah,
            ], 422);
        }

        $sudahAda = $this->keikutsertaanSudahAda($event->id, $idSah, $caborId, $kategori);

        if ($sudahAda !== []) {
            return response()->json([
                'message' => count($sudahAda) . ' peserta sudah terdaftar pada '
                    . $this->sebutanPengelompokan($event) . ' yang sama.',
                'orang_ids_ditolak' => $sudahAda,
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Mengunci baris event menyerialkan permintaan yang bersamaan untuk
            // event yang sama — sama seperti jalur tambah tunggal dan edit.
            $this->kunciEvent([$event->id]);

            // Diperiksa ulang di dalam kunci: permintaan lain bisa saja menyisip
            // antara pemeriksaan pertama dan pembukaan transaksi, termasuk
            // pengeluaran cabor dari daftar event.
            $galatCaborUlang = $this->periksaCaborUntukEvent($event->fresh(), $caborId);
            if ($galatCaborUlang !== null) {
                DB::rollBack();

                return response()->json(['message' => $galatCaborUlang], 422);
            }

            $sudahAdaUlang = $this->keikutsertaanSudahAda($event->id, $idSah, $caborId, $kategori);
            if ($sudahAdaUlang !== []) {
                DB::rollBack();

                return response()->json([
                    'message' => count($sudahAdaUlang) . ' peserta sudah terdaftar pada '
                        . $this->sebutanPengelompokan($event) . ' yang sama.',
                    'orang_ids_ditolak' => $sudahAdaUlang,
                ], 422);
            }

            $dibuat = [];
            foreach ($idSah as $orangId) {
                $dibuat[] = RiwayatEvent::create([
                    'event_id'    => $event->id,
                    'orang_id'    => $orangId,
                    'cabor_id'    => $caborId,
                    'kategori'    => $kategori,
                    'kab_kota_id' => $kontingen,
                    'tanggal'     => $data['tanggal'] ?? null,
                    'keterangan'  => $data['keterangan'] ?? null,
                ]);
            }

            LogSistem::catat('CREATE', 'RiwayatEvent',
                'Menambah ' . count($dibuat) . " peserta massal pada event {$event->nama}"
            );

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['message' => 'Gagal menyimpan: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'message'                 => count($dibuat) . ' peserta berhasil ditambahkan.',
            'keikutsertaan_ditambahkan' => count($dibuat),
            'orang_unik'              => count($idSah),
        ], 201);
    }
}
