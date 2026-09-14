<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('ticket.{ticketId}', function ($user, $ticketId) {
    // SuperAdmin bisa akses semua tiket, user biasa hanya tiket miliknya
    if ($user->hasRole('SuperAdmin')) return true;

    $ticket = \App\Models\Ticket::find($ticketId);
    if (! $ticket) return false;

    if ((int) $ticket->user_id === (int) $user->id) return true;

    // Perluasan khusus: penangan koreksi kontingen. Kategori lain, termasuk
    // reset password/MFA, tetap tertutup bagi role ini.
    return $ticket->isKoreksiKontingen() && $user->hasRole('Admin Dispora Provinsi');
});
