<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;

class EventPesertaController extends Controller
{
    public function index($id)
    {
        $event = Event::with(['jenis', 'skala', 'cabors'])->findOrFail($id);
        
        $user = auth()->user();
        $roles = $user->getRoleNames();

        // Mengelola riwayat peserta bukan hak yang sama dengan mengubah master
        // Event. Event yang tidak terjangkau akun sudah tersaring TenancyScope
        // pada findOrFail di atas, sehingga di sini yang menentukan hanyalah
        // role read-only; kewenangan atas tiap peserta ditegakkan backend saat
        // mutasi. Event::isEditableBy sengaja tidak dipakai lagi di halaman ini
        // agar hak edit/hapus master Event tidak ikut menentukan pengelolaan
        // peserta — dan tidak pula diperluas.
        $isReadOnly = $roles->contains(fn($r) => str_starts_with($r, 'Kepala') || str_starts_with($r, 'Ketua'));
        return view('admin.event-peserta', [
            'title' => 'Peserta & Medali - ' . $event->nama,
            'pageSlug' => 'events.peserta',
            'event' => $event,
            'isReadOnly' => $isReadOnly
        ]);
    }
}
