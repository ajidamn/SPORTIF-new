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
                $data = $notification->toArray($notifiable);
                $unreadCount = $notifiable->unreadNotifications()->count();
                
                // Tambahkan ID notifikasi yang baru disimpan di DB
                $data['id'] = $event->response ? $event->response->id : null;
                $data['time'] = 'Baru saja';
                
                // Broadcast bersifat pelengkap (badge realtime). Server websocket
                // yang mati tidak boleh menggagalkan aksi yang sudah tersimpan.
                // Galat database tidak pernah ditelan: dilempar ulang.
                try {
                    event(new NewNotification($notifiable->id, $data, $unreadCount));
                } catch (\Illuminate\Database\QueryException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Broadcast notifikasi dilewati: ' . $e->getMessage());
                }
            }
        });
    }
}
