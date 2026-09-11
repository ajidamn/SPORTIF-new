<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Dua Langkah - SPORTIF JATIM</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f3f4f6; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
        .card { background: white; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); max-width: 400px; text-align: center; }
        .btn { background: #3b82f6; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; width: 100%; font-size: 16px; margin-top: 15px;}
        .btn:hover { background: #2563eb; }
        input { width: 100%; padding: 10px; margin-top: 10px; border: 1px solid #d1d5db; border-radius: 4px; box-sizing: border-box; text-align: center; letter-spacing: 5px; font-size: 18px;}
        .error { color: #ef4444; font-size: 14px; margin-top: 5px; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Verifikasi Dua Langkah</h2>
        <p style="color: #6b7280; font-size: 14px;">Akun Anda dilindungi dengan Keamanan Ganda (MFA). Silakan masukkan kode OTP dari aplikasi <strong>Google Authenticator</strong> Anda.</p>

        <form action="{{ route('admin.mfa.challenge.verify') }}" method="POST" style="margin-top: 20px;">
            @csrf

            <label for="otp" style="font-size: 14px; font-weight: bold;">Masukkan 6 Digit Kode OTP</label>
            <input type="text" inputmode="numeric" name="one_time_password" id="otp" placeholder="123456" maxlength="6" required autocomplete="one-time-code">
            @error('one_time_password')
                <div class="error">{{ $message }}</div>
            @enderror

            <button type="submit" class="btn">Verifikasi</button>
        </form>

        <div style="margin-top: 15px;">
            <a href="{{ route('admin.mfa.recovery') }}" style="color: #3b82f6; text-decoration: none; font-size: 14px;">Gunakan kode pemulihan</a>
        </div>

        <form action="{{ route('admin.mfa.cancel') }}" method="POST" style="margin-top: 10px;">
            @csrf
            <button type="submit" style="background: none; border: none; color: #ef4444; cursor: pointer; text-decoration: underline; font-size: 14px;">Batal & Kembali ke Login</button>
        </form>
    </div>
</body>
</html>
