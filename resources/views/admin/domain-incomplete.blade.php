<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Domain Incomplete - Akses Ditolak</title>
    <style>
        body { font-family: sans-serif; text-align: center; padding: 50px; background-color: #f9fafb; color: #111827; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 40px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        h2 { color: #dc2626; margin-bottom: 20px; }
        p { line-height: 1.6; margin-bottom: 20px; color: #4b5563; }
        .btn-logout { background-color: #374151; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; font-size: 16px; }
        .btn-logout:hover { background-color: #1f2937; }
        .alasan { text-align: left; margin: 0 0 20px; padding: 16px 16px 16px 34px; background: #fef2f2; border: 1px solid #fecaca; border-radius: 6px; color: #7f1d1d; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="container">
        <h2>Akses Ditolak (403)</h2>
        <p class="text-muted">Akun Anda belum memiliki konfigurasi Cabang Olahraga atau Wilayah yang spesifik. Akses ini diwajibkan untuk peran Anda.</p>
        @if (!empty($kekurangan))
            <ul class="alasan">
                @foreach ($kekurangan as $k)
                    <li>{{ $k['pesan'] }}</li>
                @endforeach
            </ul>
        @endif

        <p class="text-muted mb-4">Silakan hubungi SuperAdmin atau Admin terkait untuk melengkapi konfigurasi domain akun Anda.</p>
        
        <form action="{{ route('admin.logout') }}" method="POST">
            @csrf
            <button type="submit" class="btn-logout">Logout</button>
        </form>
    </div>
</body>
</html>
