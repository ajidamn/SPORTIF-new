<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Notifications\Events\NotificationSent;
use App\Events\NewNotification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Cache\RateLimiting\Limit;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Penanda bahwa broadcast sudah gagal pada permintaan ini, sehingga
     * penerima berikutnya tidak perlu menunggu batas waktu yang sama.
     * Lingkupnya satu proses/permintaan, dan direset oleh pemanggil bila perlu.
     */
    public static bool $broadcastGagal = false;

    /** Jumlah broadcast yang dilewati setelah kegagalan pertama. */
    public static int $broadcastDilewati = 0;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('mfa-verification', function (Request $request) {
            $userKey = $request->user()?->getAuthIdentifier() ?? session('mfa_pending_user_id') ?? 'guest';
            return Limit::perMinute(5)->by($userKey . '|' . $request->ip());
        });

        RateLimiter::for('mfa-recovery-verification', function (Request $request) {
            $userKey = $request->user()?->getAuthIdentifier() ?? session('mfa_pending_user_id') ?? 'guest';
            return Limit::perMinute(5)->by($userKey . '|' . $request->ip());
        });

        RateLimiter::for('mfa-admin-reset', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->getAuthIdentifier() . '|' . $request->ip());
        });

        Event::listen(function (NotificationSent $event) {
            $notification = $event->notification;
            $notifiable = $event->notifiable;
            
            // Kita hanya broadcast jika channel notifikasi mendukung array (dimana toArray() digunakan)
            if (method_exists($notification, 'toArray') && $notifiable instanceof \App\Models\User) {
                // Broadcast bersifat pelengkap (badge realtime). Server websocket
                // yang mati tidak boleh menggagalkan aksi yang sudah tersimpan.
                // Galat database tidak pernah ditelan: dilempar ulang.
                //
                // NewNotification memakai ShouldBroadcastNow, sehingga tiap
                // penerima memicu satu panggilan HTTP sinkron ke server
                // websocket. Ketika server itu mati, tiap panggilan baru gagal
                // setelah batas waktu koneksi (sekitar 2 detik), dan satu event
                // berpenerima banyak sanggup menembus max_execution_time —
                // request mati padahal datanya sudah ter-commit, lalu antarmuka
                // menampilkan "gagal" yang menyesatkan.
                //
                // Karena itu kegagalan pertama mematikan percobaan berikutnya
                // untuk request ini: rugi maksimalnya satu batas waktu, bukan
                // satu per penerima. Saat server websocket hidup, tidak ada
                // yang berubah.
                if (self::$broadcastGagal) {
                    self::$broadcastDilewati++;
                    return;
                }

                $data = $notification->toArray($notifiable);
                $unreadCount = $notifiable->unreadNotifications()->count();

                // Tambahkan ID notifikasi yang baru disimpan di DB
                $data['id'] = $event->response ? $event->response->id : null;
                $data['time'] = 'Baru saja';

                try {
                    event(new NewNotification($notifiable->id, $data, $unreadCount));
                } catch (\Illuminate\Database\QueryException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    self::$broadcastGagal = true;
                    \Illuminate\Support\Facades\Log::warning(
                        'Broadcast notifikasi dilewati: ' . $e->getMessage()
                        . ' — percobaan broadcast berikutnya pada permintaan ini ikut dilewati.'
                    );
                }
            }
        });
    }
}
