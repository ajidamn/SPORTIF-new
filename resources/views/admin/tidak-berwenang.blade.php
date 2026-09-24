@extends('layouts.admin')
@section('title', 'Akses Ditolak')

@section('content')
<div class="admin-card">
    <div class="card-body text-center py-5">
        <i class="bi bi-shield-lock text-danger d-block mb-3" style="font-size:3rem" aria-hidden="true"></i>
        <h4 class="fw-bold mb-2">Akses Ditolak (403)</h4>
        <p class="text-muted mb-4 mx-auto" style="max-width:520px">{{ $pesan }}</p>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-admin-primary px-4">
            <i class="bi bi-grid-1x2 me-1" aria-hidden="true"></i>Kembali ke Dashboard
        </a>
    </div>
</div>
@endsection
