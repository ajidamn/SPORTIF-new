<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\RiwayatEvent;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Notifications\TicketCreatedNotification;
use App\Notifications\TicketRepliedNotification;
use App\Traits\KontingenRiwayatPolicy;
use Illuminate\Support\Facades\Notification;

class TicketController extends Controller
{
    use KontingenRiwayatPolicy;

    /**
     * Petugas kategori Koreksi Kontingen.
     *
     * Perluasan akses Admin Dispora Provinsi HANYA berlaku untuk kategori ini;
     * tiket reset password/MFA dan kategori lain tetap memakai aturan lama
     * (pemilik tiket atau SuperAdmin).
     */
    protected function isPetugasKoreksiKontingen(?User $user, Ticket $ticket): bool
    {
        return $user
            && $ticket->isKoreksiKontingen()
            && $user->hasRole('Admin Dispora Provinsi');
    }

    protected function dapatMengaksesTiket(?User $user, Ticket $ticket): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole('SuperAdmin')
            || $ticket->user_id === $user->id
            || $this->isPetugasKoreksiKontingen($user, $ticket);
    }

    /**
     * Aktor yang berperan sebagai penangan tiket (bukan pemohon).
     */
    protected function isPenangan(?User $user, Ticket $ticket): bool
    {
        return $user
            && ($user->hasRole('SuperAdmin') || $this->isPetugasKoreksiKontingen($user, $ticket));
    }

    /**
     * Menjalankan broadcast realtime tanpa membuat aksi utama gagal.
     *
     * Event tiket memakai ShouldBroadcastNow, sehingga server websocket yang
     * mati akan melempar exception di tengah request dan menggagalkan aksi yang
     * sebenarnya sudah tersimpan. Realtime di sini hanya pelengkap.
     *
     * Yang ditelan hanya kegagalan pengiriman broadcast. Galat database dilempar
     * ulang supaya tidak pernah tersembunyi, dan penyusunan payload dilakukan di
     * luar penjaga ini agar kesalahan aplikasi biasa tetap terlihat.
     */
    protected function broadcastAman(callable $broadcast): void
    {
        try {
            $broadcast();
        } catch (\Illuminate\Database\QueryException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Broadcast tiket dilewati: ' . $e->getMessage());
        }
    }

    /**
     * Riwayat yang dirujuk dari tautan "Ajukan Koreksi Kontingen".
     * Referensi dari URL tetap divalidasi ulang di sini.
     */
    protected function riwayatKoreksiDariRequest(Request $request, ?User $user): ?RiwayatEvent
    {
        if (! $request->filled('riwayat_event_id')) {
            return null;
        }

        if ($this->isRoleReadOnly($user)) {
            abort(403, 'Akun Anda bersifat read-only pada proses koreksi.');
        }

        $riwayat = RiwayatEvent::with(['event:id,nama', 'kab_kota:id,name'])
            ->find($request->riwayat_event_id);

        // Referensi dari URL divalidasi ulang: akses Event dan kondisi
        // kontingen menentukan hak pengajuan, bukan hidden field.
        if (! $riwayat || ! $this->dapatMengajukanKoreksiKontingen($riwayat, $user)) {
            abort(404);
        }

        // Nama kegiatan sebagai proyeksi terbatas: kegiatan multi-kontingen
        // yang boleh diajukan koreksinya belum tentu tampil di daftar event
        // operasional akun ini.
        $riwayat->setRelation('event', $this->eventRingkas($riwayat->event_id));

        return $riwayat;
    }

    /** Proyeksi id + nama kegiatan tanpa cakupan akun, hanya untuk ringkasan. */
    private function eventRingkas($eventId): ?\App\Models\Event
    {
        return $eventId
            ? \App\Models\Event::withoutGlobalScope('tenancy')->withTrashed()->select('id', 'nama')->find($eventId)
            : null;
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $koreksiRiwayat = $this->riwayatKoreksiDariRequest($request, $user);

        if ($user->hasRole('SuperAdmin')) {
            $tickets = Ticket::with('user')->orderBy('created_at', 'desc')->get();
        } elseif ($user->hasRole('Admin Dispora Provinsi')) {
            // Tiket sendiri, ditambah tiket koreksi kontingen milik akun lain.
            $tickets = Ticket::with('user')
                ->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                      ->orWhere('kategori', Ticket::KATEGORI_KOREKSI_KONTINGEN);
                })
                ->orderBy('created_at', 'desc')
                ->get();
        } else {
            $tickets = Ticket::with('user')->where('user_id', $user->id)->orderBy('created_at', 'desc')->get();
        }

        return view('admin.aduan.index', compact('tickets', 'koreksiRiwayat'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'judul' => 'required|string|max:255',
            'kategori' => 'required|string',
            'deskripsi' => 'required|string',
            'lampiran' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'riwayat_event_id' => 'required_if:kategori,' . Ticket::KATEGORI_KOREKSI_KONTINGEN . '|nullable|exists:riwayat_event,id',
            'kontingen_diminta_id' => 'required_if:kategori,' . Ticket::KATEGORI_KOREKSI_KONTINGEN . '|nullable|exists:kab_kota,id',
        ]);

        $user = auth()->user();
        $riwayatId = null;
        $kontingenId = null;

        if ($request->kategori === Ticket::KATEGORI_KOREKSI_KONTINGEN) {
            // Role read-only tidak mengajukan koreksi data operasional.
            if ($this->isRoleReadOnly($user)) {
                abort(403, 'Akun Anda bersifat read-only pada proses koreksi.');
            }

            // Hak pengajuan diperiksa ulang di sini: akses Event wajib, dan
            // riwayat yang kontingennya sudah terisi tetap memakai kebijakan
            // lama. Hidden field tidak dianggap bukti kewenangan.
            $riwayat = RiwayatEvent::find($request->riwayat_event_id);
            if (! $riwayat || ! $this->dapatMengajukanKoreksiKontingen($riwayat, $user)) {
                abort(404);
            }

            $riwayatId = $riwayat->id;
            $kontingenId = (int) $request->kontingen_diminta_id;
        }

        $lampiranPath = null;
        if ($request->hasFile('lampiran')) {
            $lampiranPath = $request->file('lampiran')->store('tickets', 'public');
        }

        // Identitas pemohon selalu dari sesi, tidak pernah dari payload.
        $ticket = Ticket::create([
            'kode_tiket' => 'TKT-' . date('ymd') . '-' . rand(1000, 9999),
            'user_id' => $user->id,
            'judul' => $request->judul,
            'kategori' => $request->kategori,
            'riwayat_event_id' => $riwayatId,
            'kontingen_diminta_id' => $kontingenId,
            'deskripsi' => $request->deskripsi,
            'status' => 'open',
            'lampiran' => $lampiranPath,
        ]);

        // Send Notification to all SuperAdmins
        $superAdmins = User::role('SuperAdmin')->get();
        Notification::send($superAdmins, new TicketCreatedNotification($ticket));

        // Penangan kategori koreksi kontingen ikut diberi tahu. Isi notifikasi
        // hanya kode tiket dan nama pemohon, dan hanya untuk kategori ini.
        if ($ticket->isKoreksiKontingen()) {
            Notification::send(
                User::role('Admin Dispora Provinsi')->get(),
                new TicketCreatedNotification($ticket)
            );
        }

        return redirect()->route('admin.aduan.show', $ticket->id)->with('success', 'Tiket aduan berhasil dibuat.');
    }

    public function show($id)
    {
        $ticket = Ticket::with(['user', 'replies.user'])->findOrFail($id);
        
        // Cek privasi (termasuk perluasan khusus kategori Koreksi Kontingen)
        $user = auth()->user();
        if (! $this->dapatMengaksesTiket($user, $ticket)) {
            abort(403, 'Anda tidak memiliki akses ke tiket ini.');
        }

        // Ringkasan koreksi kontingen: nama peserta sebagai proyeksi terbatas
        // bagi pihak yang memang berhak membaca tiket ini, tanpa NIK/kontak.
        // Tautan ke halaman peserta hanya bila Event-nya terjangkau akun.
        $koreksi = null;
        if ($ticket->isKoreksiKontingen() && $ticket->riwayat_event_id) {
            $riwayat = RiwayatEvent::with(['event:id,nama', 'kab_kota:id,name'])
                ->find($ticket->riwayat_event_id);

            $koreksi = [
                'riwayat_id' => $ticket->riwayat_event_id,
                'peserta_nama' => $riwayat
                    ? \App\Models\Orang::withoutGlobalScope('tenancy')->withTrashed()
                        ->whereKey($riwayat->orang_id)->value('nama')
                    : null,
                'event_id' => $riwayat?->event_id,
                'event_nama' => $riwayat ? $this->eventRingkas($riwayat->event_id)?->nama : null,
                'kontingen_saat_ini' => $riwayat?->kab_kota?->name,
                'kontingen_diminta' => $ticket->kontingenDiminta?->name,
                'boleh_buka_event' => $riwayat
                    && \App\Models\Event::whereKey($riwayat->event_id)->exists(),
            ];
        }

        return view('admin.aduan.show', compact('ticket', 'koreksi'));
    }

    public function reply(Request $request, $id)
    {
        $ticket = Ticket::findOrFail($id);
        
        // Cek privasi (termasuk perluasan khusus kategori Koreksi Kontingen)
        $user = auth()->user();
        if (! $this->dapatMengaksesTiket($user, $ticket)) {
            abort(403, 'Anda tidak memiliki akses ke tiket ini.');
        }

        $request->validate([
            'pesan' => 'required|string',
            'lampiran' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        $lampiranPath = null;
        if ($request->hasFile('lampiran')) {
            $lampiranPath = $request->file('lampiran')->store('tickets', 'public');
        }

        $reply = TicketReply::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'pesan' => $request->pesan,
            'lampiran' => $lampiranPath,
        ]);

        // Payload disusun di luar penjaga agar kesalahan penyusunannya tidak
        // ikut tertelan; realtime-nya sendiri bersifat pelengkap sehingga
        // balasan tetap tersimpan meski server websocket sedang mati.
        $payloadRealtime = [
            'id' => $reply->id,
            'pesan' => $reply->pesan,
            'lampiran' => $reply->lampiran ? asset('storage/' . $reply->lampiran) : null,
            'created_at' => $reply->created_at->format('d M, H:i'),
            'user_name' => $user->name ?? 'Unknown',
            'user_initial' => substr($user->name ?? 'U', 0, 1),
            'is_superadmin' => $user->hasRole('SuperAdmin'),
            'is_own' => false
        ];

        $this->broadcastAman(fn () => event(new \App\Events\NewTicketReply($ticket->id, $payloadRealtime)));

        $penangan = $this->isPenangan($user, $ticket);

        // Auto update status to in_progress if replied by a handler and it was open
        if ($penangan && $ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress']);
        }

        // Send Notification
        if ($penangan) {
            // Notify Ticket Owner
            $ticket->user->notify(new TicketRepliedNotification($ticket, $user->name));
        } else {
            // Notify SuperAdmins
            $superAdmins = User::role('SuperAdmin')->get();
            Notification::send($superAdmins, new TicketRepliedNotification($ticket, $user->name));

            // Penangan kategori koreksi kontingen ikut diberi tahu.
            if ($ticket->isKoreksiKontingen()) {
                Notification::send(
                    User::role('Admin Dispora Provinsi')->get(),
                    new TicketRepliedNotification($ticket, $user->name)
                );
            }
        }

        return redirect()->back()->with('success', 'Pesan balasan berhasil dikirim.');
    }

    public function close($id)
    {
        $ticket = Ticket::findOrFail($id);
        
        // Cek privasi (termasuk perluasan khusus kategori Koreksi Kontingen)
        $user = auth()->user();
        if (! $this->dapatMengaksesTiket($user, $ticket)) {
            abort(403, 'Anda tidak memiliki akses ke tiket ini.');
        }

        $ticket->update(['status' => 'closed']);
        
        $this->broadcastAman(fn () => event(new \App\Events\TicketStatusChanged($ticket->id, 'closed')));

        return redirect()->back()->with('success', 'Tiket berhasil ditutup.');
    }

    public function fetchMessages($id, Request $request)
    {
        $ticket = Ticket::findOrFail($id);
        
        // Cek privasi (termasuk perluasan khusus kategori Koreksi Kontingen)
        $user = auth()->user();
        if (! $this->dapatMengaksesTiket($user, $ticket)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $lastId = $request->query('last_id', 0);
        
        $replies = \App\Models\TicketReply::with('user.roles')
            ->where('ticket_id', $ticket->id)
            ->where('id', '>', $lastId)
            ->orderBy('id', 'asc')
            ->get()
            ->map(function($reply) use ($user) {
                return [
                    'id' => $reply->id,
                    'pesan' => $reply->pesan,
                    'lampiran' => $reply->lampiran ? asset('storage/' . $reply->lampiran) : null,
                    'created_at' => $reply->created_at->format('d M, H:i'),
                    'user_name' => $reply->user->name ?? 'Unknown',
                    'user_initial' => substr($reply->user->name ?? 'U', 0, 1),
                    'is_superadmin' => $reply->user->hasRole('SuperAdmin'),
                    'is_own' => $reply->user_id === $user->id
                ];
            });

        return response()->json([
            'status' => $ticket->status,
            'replies' => $replies
        ]);
    }
}
