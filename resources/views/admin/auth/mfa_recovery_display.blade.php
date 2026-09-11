<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kode Pemulihan MFA - SPORTIF JATIM</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f3f4f6; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
        .card { background: white; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); max-width: 500px; text-align: center; }
        .btn { background: #3b82f6; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; width: 100%; font-size: 16px; margin-top: 15px; display: inline-block; text-decoration: none; box-sizing: border-box;}
        .btn:hover { background: #2563eb; }
        .btn-secondary { background: #6b7280; }
        .btn-secondary:hover { background: #4b5563; }
        .alert { background: #fffbeb; color: #b45309; padding: 1rem; border-radius: 4px; font-size: 14px; text-align: left; margin-bottom: 20px; border-left: 4px solid #f59e0b; }
        .codes-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 20px; }
        .code-box { padding: 10px; border: 1px solid #d1d5db; border-radius: 4px; font-family: monospace; font-size: 18px; letter-spacing: 2px; background: #f9fafb; }
        .flex-container { display: flex; gap: 10px; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Kode Pemulihan MFA</h2>

        <div class="alert">
            <strong>Penting!</strong> Simpan kode pemulihan ini di tempat yang aman.
            <ul>
                <li>Setiap kode hanya dapat digunakan 1 kali.</li>
                <li>Kode ini tidak akan ditampilkan lagi.</li>
            </ul>
        </div>

        <div class="codes-grid">
            @foreach($codes as $code)
                <div class="code-box">{{ $code }}</div>
            @endforeach
        </div>

        <div class="flex-container">
            <button type="button" class="btn btn-secondary" onclick="window.print()">Cetak</button>
            <a href="{{ route('admin.dashboard') }}" class="btn">Lanjut ke Dashboard</a>
        </div>
    </div>
</body>
</html>
