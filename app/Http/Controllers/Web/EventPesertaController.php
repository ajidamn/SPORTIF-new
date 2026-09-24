<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\KewenanganEvent;
use App\Support\KewenanganModul;
use App\Support\ModeKegiatan;
use Illuminate\Http\Request;

class EventPesertaController extends Controller
{
    public function index($id)
    {
        $event = Event::with(['jenis', 'skala', 'cabors'])->findOrFail($id);

        $user = auth()->user();

        // Event yang terlihat di modul operasional mengikuti cakupan akun
        // (TenancyScope pada findOrFail) dan status persetujuan/pembatalan.
        abort_unless(KewenanganEvent::terlihat($user, (int) $event->id), 404);

        // Melihat event tidak berarti mengelolanya. Tombol tambah/massal,
        // edit, dan hapus hanya untuk pengelola sah event ini (pembuat yang
        // masih memegang cakupannya, atau SuperAdmin); akun lain mendapat
        // tampilan baca saja. Backend menolak permintaan langsung dengan aturan
        // yang sama (App\Support\KewenanganEvent).
        $bolehKelola = KewenanganEvent::bolehKelola($user, $event);

        // Role Kepala/Ketua tetap baca-saja pada seluruh proses, termasuk
        // pengajuan koreksi kontingen.
        $isReadOnly = KewenanganModul::hanyaBaca($user);

        // Mode kegiatan ditentukan satu tempat (App\Support\ModeKegiatan) lalu
        // dipakai judul, kolom tabel, dan formulir. Tampilan tidak pernah
        // menebak sendiri dari jenis_event.
        $mode = ModeKegiatan::untuk($event);

        return view('admin.event-peserta', [
            'title' => $mode->judulPeserta() . ' - ' . $event->nama,
            'pageSlug' => 'events.peserta',
            'event' => $event,
            'isReadOnly' => $isReadOnly,
            'bolehKelola' => $bolehKelola,
            'mode' => $mode,
        ]);
    }
}
