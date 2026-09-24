<?php

use App\Http\Controllers\Web\AdminAuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\LandingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — SPORTIF DISPORA JATIM
|--------------------------------------------------------------------------
*/

// ── Public Routes ──────────────────────────────────────────
// Seluruh permukaan publik ditandai supaya TenancyScope tidak ikut
// menyaringnya dengan cakupan akun admin yang kebetulan sedang masuk.
Route::middleware('konteks.publik')->group(function () {
    Route::get('/', [LandingController::class, 'index'])->name('landing');
    Route::get('/informasi', [LandingController::class, 'informasiIndex'])->name('informasi.index');
    Route::get('/informasi/{slug}', [LandingController::class, 'informasiShow'])->name('informasi.show');
    Route::get('/data-orang', [LandingController::class, 'orangIndex'])->name('orang.public');
    Route::get('/prasarana', [LandingController::class, 'prasaranaIndex'])->name('prasarana.public');
    Route::get('/organisasi', [LandingController::class, 'organisasiIndex'])->name('organisasi.public');
    // Halaman baru Tahap 4. Submenu terkait baru diaktifkan setelah halaman ini
    // dan penyaringnya benar-benar bekerja.
    Route::get('/agenda', [LandingController::class, 'agendaIndex'])->name('agenda.public');
    Route::get('/agenda/{event}', [LandingController::class, 'agendaShow'])
        ->whereNumber('event')->name('agenda.show');
    Route::get('/cabang-olahraga', [LandingController::class, 'caborIndex'])->name('cabor.public');
    // Beranda lama. Tidak ada tautan internal yang menunjuk ke sini lagi, tetapi
    // alamatnya dipertahankan sebagai redirect permanen agar pranala luar dan
    // riwayat peramban tidak berakhir di 404.
    Route::redirect('/landingpage2', '/', 301)->name('landingpage2');

    // Halaman pengantar per bidang. Daftar slug bersifat tertutup — diambil dari
    // config/domain_publik.php — sehingga route ini tidak pernah menelan path lain.
    Route::get('/{slug}', [LandingController::class, 'domainShow'])
        ->whereIn('slug', array_keys(config('domain_publik', [])))
        ->name('domain.publik');
});

// ── Admin Auth ─────────────────────────────────────────────
Route::get('/admin/login', [AdminAuthController::class, 'showLogin'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login']);
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->name('admin.logout');
Route::post('/admin/forgot-password', [AdminAuthController::class, 'submitForgotPassword'])->name('admin.forgot-password');

// ── Admin MFA ──────────────────────────────────────────────
Route::get('/admin/mfa/setup', [\App\Http\Controllers\Web\MfaController::class, 'setup'])->name('admin.mfa.setup');
Route::post('/admin/mfa/verify', [\App\Http\Controllers\Web\MfaController::class, 'verifySetup'])->name('admin.mfa.verify')->middleware(['throttle:mfa-verification']);
Route::get('/admin/mfa/challenge', [\App\Http\Controllers\Web\MfaController::class, 'challenge'])->name('admin.mfa.challenge');
Route::post('/admin/mfa/challenge', [\App\Http\Controllers\Web\MfaController::class, 'verifyChallenge'])->name('admin.mfa.challenge.verify')->middleware(['throttle:mfa-verification']);
Route::post('/admin/mfa/cancel', [\App\Http\Controllers\Web\AdminAuthController::class, 'cancelMfa'])->name('admin.mfa.cancel');
Route::get('/admin/mfa/recovery', [\App\Http\Controllers\Web\MfaController::class, 'recovery'])->name('admin.mfa.recovery');
Route::post('/admin/mfa/recovery', [\App\Http\Controllers\Web\MfaController::class, 'verifyRecovery'])->name('admin.mfa.recovery.verify')->middleware(['throttle:mfa-recovery-verification']);
Route::get('/admin/mfa/recovery/display', [\App\Http\Controllers\Web\MfaController::class, 'recoveryDisplay'])->name('admin.mfa.recovery.display')->middleware(['auth']);
Route::post('/admin/mfa/recovery/generate', [\App\Http\Controllers\Web\MfaController::class, 'generateRecoveryCodes'])->name('admin.mfa.recovery.generate')->middleware(['auth', 'throttle:mfa-recovery-verification']);

// ── Admin Panel (Authenticated) ────────────────────────────
Route::prefix('admin')->name('admin.')->middleware(['auth', 'domain.binding'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/events/calendar', function () { return view('admin.event-calendar'); })->name('events.calendar');
    Route::get('/events/{id}/peserta', [App\Http\Controllers\Web\EventPesertaController::class, 'index'])->name('events.peserta');
    // Organisasi Pengurus
    Route::get('/organisasi/{id}/pengurus', [App\Http\Controllers\Web\OrganisasiPengurusController::class, 'index'])->name('organisasi.pengurus');
    Route::get('/organisasi/{id}/pengurus/data', [App\Http\Controllers\Web\OrganisasiPengurusController::class, 'data']);
    // Menulis kepengurusan sama dengan mengubah organisasinya, jadi haknya
    // mengikuti hak kelola organisasi — bukan sekadar lolos cakupan baca.
    Route::middleware(['readonly', \App\Support\KewenanganModul::middleware(array_merge(\App\Support\KewenanganModul::KELOLA_ORGANISASI, \App\Support\KewenanganModul::ORGANISASI_TERTUGAS))])->group(function () {
        Route::post('/organisasi/{id}/pengurus', [App\Http\Controllers\Web\OrganisasiPengurusController::class, 'store']);
        Route::delete('/organisasi/{id}/pengurus/{pengurus_id}', [App\Http\Controllers\Web\OrganisasiPengurusController::class, 'destroy']);
    });

    // SPA-style admin pages — all use same layout, data loaded via API
    $pages = [
        'orang'              => 'Data Orang',
        'prasarana'          => 'Data Prasarana',
        'sarana'             => 'Manajemen Sarana',
        'events'             => 'Manajemen Event',
        'organisasi'         => 'Data Organisasi',
        'sekolah'            => 'Data Sekolah',
        'informasi'          => 'Manajemen Informasi',
        'pengumuman'         => 'Manajemen Pengumuman',
        'master/jenis'       => 'Data Master Jenis',
        'master/peran'       => 'Data Master Peran',
        'master/cabor'       => 'Data Master Cabor',
        'master/kab-kota'    => 'Data Master Kab/Kota',
        'master/skala'       => 'Data Master Skala',
        'master/jenis-ekstrakurikuler' => 'Data Master Jenis Ekstrakurikuler',
        'users'              => 'Manajemen User & Roles',
        'operators'          => 'Data Operator SPORTIF',
        'log-sistem'         => 'Log Sistem',
    ];


    // Halaman yang API-nya dibatasi role tertentu dibatasi pula di sini,
    // supaya pengguna tidak membuka halaman yang pasti gagal memuat data.
    // Penegakan sesungguhnya tetap pada route API-nya.
    $roleHalaman = [
        'users'      => 'role:SuperAdmin',
        'log-sistem' => 'role:SuperAdmin',
        'operators'  => \App\Support\KewenanganModul::middleware(\App\Support\KewenanganModul::KELOLA_OPERATOR),
    ];

    // Halaman pengelolaan Master hanya untuk role yang ditetapkan. Role lain
    // memperoleh 403 walau mengetik URL-nya langsung; endpoint GET referensi
    // untuk dropdown tetap terbuka di routes/api.php.
    foreach (\App\Support\KewenanganModul::HALAMAN_MASTER as $halamanMaster) {
        $roleHalaman[$halamanMaster] = \App\Support\KewenanganModul::middleware(\App\Support\KewenanganModul::BUKA_MASTER);
    }

    foreach ($pages as $path => $title) {
        $route = Route::get('/' . $path, function () use ($path, $title) {
            // Baca-saja per halaman: role Kepala/Ketua, serta role yang boleh
            // membuka halaman tetapi tidak berhak menulis modulnya (misalnya
            // Admin Bidang pada Master, atau Admin Pengprov pada Organisasi).
            $isReadOnly = \App\Support\KewenanganModul::halamanHanyaBaca(auth()->user(), $path);

            return view('admin.crud', [
                'pageTitle' => $title,
                'pageSlug'  => str_replace('/', '-', $path),
                'isReadOnly' => $isReadOnly,
            ]);
        })->name(str_replace('/', '.', $path));

        if (isset($roleHalaman[$path])) {
            $route->middleware($roleHalaman[$path]);
        }
    }

    // Profile & Password
    Route::post('/profile/password', [\App\Http\Controllers\Web\AdminAuthController::class, 'updatePassword'])->name('profile.password');

    // Pengaturan Profil
    Route::get('/pengaturan', function () {
        return view('admin.pengaturan', ['pageTitle' => 'Pengaturan Profil']);
    })->name('pengaturan');

    // Notifications
    Route::get('/notifications/fetch', [\App\Http\Controllers\Web\NotificationController::class, 'fetch'])->name('notifications.fetch');
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\Web\NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [\App\Http\Controllers\Web\NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    // Custom Route for Sekolah Detail (Opsi B)
    Route::prefix('sekolah')->name('sekolah.')->group(function () {
        Route::get('/{sekolah}', [\App\Http\Controllers\Web\SekolahController::class, 'show'])->name('show');
    });

    // Ticketing (Aduan) Routes
    Route::prefix('aduan')->name('aduan.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\TicketController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Web\TicketController::class, 'store'])->name('store');
        Route::get('/{ticket}', [\App\Http\Controllers\Web\TicketController::class, 'show'])->name('show');
        Route::post('/{ticket}/reply', [\App\Http\Controllers\Web\TicketController::class, 'reply'])->name('reply');
        Route::post('/{ticket}/close', [\App\Http\Controllers\Web\TicketController::class, 'close'])->name('close');
        Route::get('/{ticket}/messages', [\App\Http\Controllers\Web\TicketController::class, 'fetchMessages'])->name('messages');
    });

    // Admin MFA Reset (SuperAdmin Only)
    Route::post('/users/{user}/mfa-reset', [\App\Http\Controllers\Web\AdminUserSecurityController::class, 'resetMfa'])
        ->name('users.mfa.reset')
        ->middleware(['role:SuperAdmin', 'throttle:mfa-admin-reset']);

    // Tindakan dukungan akun dari halaman User & Role (SuperAdmin saja).
    // Keduanya POST, dijaga CSRF grup web, dan meminta autentikasi ulang
    // SuperAdmin (password + OTP) di dalam controller.
    Route::post('/users/{user}/reset-mfa', [\App\Http\Controllers\Web\AdminUserSecurityController::class, 'resetMfaLangsung'])
        ->name('users.reset-mfa')
        ->middleware(['role:SuperAdmin', 'throttle:mfa-admin-reset']);

    Route::post('/users/{user}/reset-password', [\App\Http\Controllers\Web\AdminUserSecurityController::class, 'resetPassword'])
        ->name('users.reset-password')
        ->middleware(['role:SuperAdmin', 'throttle:mfa-admin-reset']);
});
