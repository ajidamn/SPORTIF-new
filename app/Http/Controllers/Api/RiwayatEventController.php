<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\LogSistem;
use App\Models\Orang;
use App\Models\RiwayatEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RiwayatEventController extends Controller
{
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
        // withTrashed keeps the tenancy filter while leaving soft-deleted
        // participants as editable as they were before this check existed.
        if (! Orang::withTrashed()->whereKey($riwayatEvent->orang_id)->exists()) {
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

        if (! Event::whereKey($eventId)->exists()) {
            abort(403, 'Unauthorized access to this event.');
        }
    }

    /**
     * Contingent rules for creating a riwayat.
     *
     * `kab_kota_id` on a riwayat is the contingent the participant represented
     * during the event, and it is what the medal recap is attributed to. A
     * kab/kota account may only record its own contingent; when the field is
     * absent or empty the account's own region is applied server-side as the
     * documented default. Province accounts (kab_kota_id null) may record or
     * correct any contingent.
     *
     * @return int|null value to persist
     */
    protected function resolveKontingenForCreate(array $item)
    {
        $wilayahAkun = auth()->user()?->kab_kota_id;
        $kontingen = $item['kab_kota_id'] ?? null;

        if (! $wilayahAkun) {
            return $kontingen;
        }

        if ($kontingen === null || $kontingen === '') {
            return $wilayahAkun;
        }

        if ((int) $kontingen !== (int) $wilayahAkun) {
            abort(403, 'Kontingen hanya boleh diisi wilayah akun Anda. Ajukan aduan koreksi kontingen kepada Admin Dispora Provinsi untuk wilayah lain.');
        }

        return (int) $kontingen;
    }

    /**
     * Contingent rules for updating a riwayat.
     *
     * A kab/kota account may only move a contingent to its own region, and only
     * when the stored value is not already another region's contingent —
     * historical records belonging to another contingent are corrected by an
     * Admin Dispora Provinsi through an aduan, never taken over here. Clearing
     * the contingent to NULL is refused. An absent field, or the stored value
     * sent again, is not a change of attribution.
     */
    protected function authorizeKontingenChange(RiwayatEvent $riwayatEvent, array $data): void
    {
        $wilayahAkun = auth()->user()?->kab_kota_id;

        if (! $wilayahAkun || ! array_key_exists('kab_kota_id', $data)) {
            return;
        }

        $tujuan = $data['kab_kota_id'];
        $lama = $riwayatEvent->kab_kota_id;

        if ($tujuan !== null && $lama !== null && (int) $tujuan === (int) $lama) {
            return;
        }

        if ($tujuan === null) {
            if ($lama === null) {
                return;
            }

            abort(403, 'Kontingen tidak dapat dikosongkan. Ajukan aduan koreksi kontingen kepada Admin Dispora Provinsi.');
        }

        if ($lama !== null && (int) $lama !== (int) $wilayahAkun) {
            abort(403, 'Riwayat ini tercatat untuk kontingen wilayah lain. Koreksi hanya dapat dilakukan Admin Dispora Provinsi melalui aduan.');
        }

        if ((int) $tujuan !== (int) $wilayahAkun) {
            abort(403, 'Kontingen hanya boleh diubah menjadi wilayah akun Anda. Ajukan aduan koreksi kontingen kepada Admin Dispora Provinsi untuk wilayah lain.');
        }
    }

    /**
     * Riwayat event milik orang tertentu (untuk Tab 3 pada modal orang).
     */
    public function indexByOrang(Orang $orang)
    {
        $riwayat = $orang->riwayatEvent()
            ->with(['event:id,nama,jenis_event,status', 'cabor:id,nama', 'pelatih:id,nama'])
            ->orderBy('tanggal', 'desc')
            ->get();

        return response()->json($riwayat);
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
        foreach ($request->items as $index => $item) {
            $this->authorizeEventAccess($item['event_id'] ?? null);
            $kontingen[$index] = $this->resolveKontingenForCreate($item);
        }

        DB::beginTransaction();
        try {
            $created = [];
            foreach ($request->items as $index => $item) {
                $r = RiwayatEvent::create(array_merge($item, [
                    'orang_id' => $orang->id,
                    'kab_kota_id' => $kontingen[$index],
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

        // Hanya diperiksa saat riwayat benar-benar berpindah event. Tanpa
        // event_id, atau dengan event_id yang sama seperti nilai tersimpan,
        // riwayat tetap pada event lama dan tidak ada pembatasan tambahan.
        $eventTujuan = $data['event_id'] ?? null;
        if ($eventTujuan !== null && (int) $eventTujuan !== (int) $riwayatEvent->event_id) {
            $this->authorizeEventAccess($eventTujuan);
        }

        $this->authorizeKontingenChange($riwayatEvent, $data);

        $riwayatEvent->update($data);
        LogSistem::catat('UPDATE', 'RiwayatEvent', "Mengubah riwayat event ID {$riwayatEvent->id}");

        return response()->json($riwayatEvent->load(['event', 'cabor', 'pelatih']));
    }

    /**
     * Hapus satu riwayat event.
     */
    public function destroy(RiwayatEvent $riwayatEvent)
    {
        $this->authorizeRiwayatOwnership($riwayatEvent);

        LogSistem::catat('DELETE', 'RiwayatEvent', "Menghapus riwayat event ID {$riwayatEvent->id}");
        $riwayatEvent->delete();
        return response()->json(['message' => 'Riwayat berhasil dihapus']);
    }

    /**
     * Cari orang berdasarkan NIK atau Nama (untuk autocomplete di modal event).
     * Digunakan saat admin input hasil event.
     */
    public function cariOrang(Request $request)
    {
        $q = $request->q;
        if (!$q || strlen($q) < 2) {
            return response()->json([]);
        }

        $orang = Orang::where('nama', 'like', "%{$q}%")
            ->orWhere('nik', 'like', "%{$q}%")
            ->with(['statusList.cabor', 'statusList.peran', 'domisili:id,name'])
            ->limit(10)
            ->get(['id', 'nik', 'nama', 'foto', 'domisili_id']);

        return response()->json($orang);
    }
}
