<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use HasFactory;

    /**
     * Kategori tiket yang boleh dibaca dan diproses Admin Dispora Provinsi.
     * Kategori lain (termasuk reset password/MFA) tetap memakai aturan lama.
     */
    public const KATEGORI_KOREKSI_KONTINGEN = 'Koreksi Kontingen';

    protected $fillable = [
        'kode_tiket',
        'user_id',
        'judul',
        'kategori',
        'riwayat_event_id',
        'kontingen_diminta_id',
        'deskripsi',
        'status',
        'lampiran',
    ];

    public function isKoreksiKontingen(): bool
    {
        return $this->kategori === self::KATEGORI_KOREKSI_KONTINGEN;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Riwayat yang dimintakan koreksi (khusus kategori Koreksi Kontingen).
     */
    public function riwayatEvent()
    {
        return $this->belongsTo(RiwayatEvent::class, 'riwayat_event_id');
    }

    /**
     * Kontingen yang diusulkan pemohon.
     */
    public function kontingenDiminta()
    {
        return $this->belongsTo(KabKota::class, 'kontingen_diminta_id');
    }

    public function replies()
    {
        return $this->hasMany(TicketReply::class);
    }
}
