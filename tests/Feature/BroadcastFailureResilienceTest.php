<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastingFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Server websocket (Reverb) yang mati tidak boleh menggagalkan aksi yang sudah
 * tersimpan. Event aplikasi memakai ShouldBroadcastNow, sehingga kegagalan
 * koneksi terjadi sinkron di tengah request.
 */
class BroadcastFailureResilienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'DatabaseSeeder']);
        $this->broadcasterYangMati();
    }

    /**
     * Meniru Reverb/Pusher yang tidak dapat dihubungi.
     */
    protected function pasangBroadcasterGagal(\Throwable $galat): void
    {
        $broadcaster = new class($galat) implements Broadcaster {
            public function __construct(private \Throwable $galat) {}
            public function auth($request) { return true; }
            public function validAuthenticationResponse($request, $result) { return []; }
            public function broadcast(array $channels, $event, array $payload = [])
            {
                throw $this->galat;
            }
        };

        // Dispatcher memanggil queue() pada factory untuk ShouldBroadcastNow,
        // lalu factory meneruskannya ke broadcaster — alur inilah yang ditiru.
        $factory = new class($broadcaster) implements BroadcastingFactory {
            public function __construct(private $broadcaster) {}
            public function connection($name = null) { return $this->broadcaster; }
            public function queue($event)
            {
                return $this->broadcaster->broadcast(
                    method_exists($event, 'broadcastOn') ? (array) $event->broadcastOn() : [],
                    method_exists($event, 'broadcastAs') ? $event->broadcastAs() : get_class($event),
                    method_exists($event, 'broadcastWith') ? (array) $event->broadcastWith() : []
                );
            }
        };

        $this->app->instance(BroadcastingFactory::class, $factory);
    }

    /**
     * Meniru Reverb/Pusher yang tidak dapat dihubungi.
     */
    protected function broadcasterYangMati(): void
    {
        $this->pasangBroadcasterGagal(
            new \RuntimeException('cURL error 7: Failed to connect to 127.0.0.1 port 8080')
        );
    }

    protected function createAdmin(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_active' => true,
            'google2fa_secret' => 'SECRET1234567890',
            'auth_session_version' => 1,
        ], $attributes));
        $user->assignRole($role);
        return $user;
    }

    protected function actAs(User $user)
    {
        return $this->actingAs($user)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $user->id,
            'auth_session_version' => $user->auth_session_version,
        ]);
    }

    public function test_simpan_email_tetap_berhasil_saat_server_websocket_mati()
    {
        // SuperAdmin menjadi penerima notifikasi keamanan yang memicu broadcast.
        $this->createAdmin('SuperAdmin', ['kab_kota_id' => null]);

        $user = $this->createAdmin('Admin Dispora Provinsi', [
            'kab_kota_id' => null,
            'email' => null,
        ]);

        $response = $this->actAs($user)->putJson('/api/v1/profile/email', [
            'email' => 'operator.wilayah@example.test',
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'operator.wilayah@example.test',
        ]);
    }

    public function test_balasan_dan_penutupan_tiket_tetap_berhasil_saat_server_websocket_mati()
    {
        $this->createAdmin('SuperAdmin', ['kab_kota_id' => null]);

        $pemilik = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $tiket = Ticket::create([
            'kode_tiket' => 'TKT-WS-1',
            'user_id' => $pemilik->id,
            'judul' => 'Kendala penggunaan',
            'kategori' => 'Bantuan Penggunaan',
            'deskripsi' => 'Mohon bantuan.',
            'status' => 'open',
        ]);

        $this->actAs($pemilik)
            ->post("/admin/aduan/{$tiket->id}/reply", ['pesan' => 'Menambahkan keterangan.'])
            ->assertRedirect();

        $this->assertDatabaseHas('ticket_replies', [
            'ticket_id' => $tiket->id,
            'user_id' => $pemilik->id,
        ]);

        $this->actAs($pemilik)
            ->post("/admin/aduan/{$tiket->id}/close")
            ->assertRedirect();

        $this->assertDatabaseHas('tickets', ['id' => $tiket->id, 'status' => 'closed']);
    }

    public function test_galat_database_pada_jalur_broadcast_tidak_ditelan()
    {
        // Galat database tidak boleh tersembunyi di balik penjaga broadcast.
        $this->pasangBroadcasterGagal(new \Illuminate\Database\QueryException(
            'mysql',
            'select 1',
            [],
            new \RuntimeException('SQLSTATE[HY000]: server has gone away')
        ));

        $this->createAdmin('SuperAdmin', ['kab_kota_id' => null]);
        $user = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $tiket = Ticket::create([
            'kode_tiket' => 'TKT-DB-1',
            'user_id' => $user->id,
            'judul' => 'Kendala penggunaan',
            'kategori' => 'Bantuan Penggunaan',
            'deskripsi' => 'Mohon bantuan.',
            'status' => 'open',
        ]);

        $this->withoutExceptionHandling();
        $this->expectException(\Illuminate\Database\QueryException::class);

        $this->actAs($user)->post("/admin/aduan/{$tiket->id}/reply", ['pesan' => 'Uji galat database.']);
    }
    public function test_pengajuan_tiket_tetap_berhasil_saat_server_websocket_mati()
    {
        $this->createAdmin('SuperAdmin', ['kab_kota_id' => null]);

        $user = $this->createAdmin('Admin Dispora Provinsi', ['kab_kota_id' => null]);

        $this->actAs($user)->post('/admin/aduan', [
            'judul' => 'Kendala penggunaan',
            'kategori' => 'Bantuan Penggunaan',
            'deskripsi' => 'Mohon bantuan.',
        ])->assertRedirect();

        $this->assertDatabaseHas('tickets', ['user_id' => $user->id, 'status' => 'open']);
    }
}
