<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\User;
use App\Models\Cabor;
use App\Models\Jenis;
use App\Models\KabKota;
use Spatie\Permission\Models\Role;
use Database\Seeders\RoleSeeder;
use Database\Seeders\DatabaseSeeder;

class UserDomainValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Run seeders for roles and basic master data
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * Domain wajib bagi role yang menurut kebijakan terikat satu bidang
     * (Admin Pengprov, Admin Bidang Provinsi, Admin Dispora Kab/Kota).
     */
    protected function jenisWajib(): int
    {
        return Jenis::orderBy('id')->firstOrFail()->id;
    }

    /**
     * Helper to authenticate as superadmin
     */
    protected function actAsSuperAdmin()
    {
        $superadmin = User::where('email', 'superadmin@sportif.jatimprov.go.id')->first();
        if (!$superadmin) {
            $superadmin = User::create([
                'email' => 'superadmin@sportif.jatimprov.go.id',
                'name'      => 'Super Admin',
                'username'  => 'superadmin',
                'password'  => \Illuminate\Support\Facades\Hash::make('sportif2026'),
                'is_active' => true,
            ]);
            $superadmin->assignRole('SuperAdmin');
        }
        $superadmin->google2fa_secret = 'SECRET1234567890';
        $superadmin->save();

        $this->actingAs($superadmin)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $superadmin->id,
            'auth_session_version' => $superadmin->auth_session_version
        ]);
    }

    public function test_create_admin_pengprov_with_cabor_is_successful()
    {
        $this->actAsSuperAdmin();

        $cabor = Cabor::first();

        $payload = [
            'name' => 'Valid Admin Pengprov',
            'username' => 'valid_admin_pengprov_create',
            'email' => 'valid_pengprov@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Pengprov',
            'cabor_id' => $cabor->id,
            'jenis_id' => $this->jenisWajib(),
        ];

        $response = $this->postJson('/api/v1/users', $payload);

        $response->assertStatus(201);

        $this->assertDatabaseHas('users', [
            'username' => 'valid_admin_pengprov_create',
            'cabor_id' => $cabor->id,
        ]);

        $user = User::where('username', 'valid_admin_pengprov_create')->first();
        $this->assertTrue($user->hasRole('Admin Pengprov'));
    }

    public function test_create_admin_pengprov_without_cabor_is_rejected()
    {
        $this->actAsSuperAdmin();

        $payload = [
            'name' => 'Test Admin Pengprov',
            'username' => 'test_admin_pengprov',
            'email' => 'pengprov@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Pengprov',
            'cabor_id' => null, // empty cabor
        ];

        $response = $this->postJson('/api/v1/users', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['cabor_id']);

        $this->assertDatabaseMissing('users', ['username' => 'test_admin_pengprov']);
    }

    public function test_create_ketua_pengprov_cabor_without_cabor_is_rejected()
    {
        $this->actAsSuperAdmin();

        $payload = [
            'name' => 'Test Ketua Pengprov',
            'username' => 'test_ketua_pengprov',
            'email' => 'ketua_pengprov@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Ketua Pengprov Cabor',
        ];

        $response = $this->postJson('/api/v1/users', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['cabor_id']);
    }

    public function test_create_ketua_pengcab_cabor_without_cabor_is_rejected()
    {
        $this->actAsSuperAdmin();

        $payload = [
            'name' => 'Test Ketua Pengcab',
            'username' => 'test_ketua_pengcab',
            'email' => 'ketua_pengcab@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Ketua Pengcab Cabor',
        ];

        $response = $this->postJson('/api/v1/users', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['cabor_id']);
    }

    public function test_create_admin_dispora_without_cabor_is_successful()
    {
        $this->actAsSuperAdmin();

        $payload = [
            'name' => 'Test Admin Dispora',
            'username' => 'test_admin_dispora',
            'email' => 'dispora@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Dispora Provinsi',
            'cabor_id' => null,
        ];

        $response = $this->postJson('/api/v1/users', $payload);

        $response->assertStatus(201);
        $this->assertDatabaseHas('users', ['username' => 'test_admin_dispora']);
    }

    public function test_update_cabor_to_null_for_admin_pengprov_without_sending_role_is_rejected()
    {
        $this->actAsSuperAdmin();

        $cabor = Cabor::first();

        // Create valid user first
        $payload = [
            'name' => 'Valid Admin Pengprov',
            'username' => 'valid_admin',
            'email' => 'valid@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Pengprov',
            'cabor_id' => $cabor->id,
            'jenis_id' => $this->jenisWajib(),
        ];

        $response = $this->postJson('/api/v1/users', $payload);
        $response->assertStatus(201);
        $userId = $response->json('id');

        // Update: remove cabor_id but do not send role (role should be inferred from DB)
        $updatePayload = [
            'name' => 'Valid Admin Pengprov Updated',
            'username' => 'valid_admin',
            'email' => 'valid@test.com',
            'cabor_id' => null, // Trying to remove cabor
        ];

        $responseUpdate = $this->putJson("/api/v1/users/{$userId}", $updatePayload);

        $responseUpdate->assertStatus(422)
                       ->assertJsonValidationErrors(['cabor_id']);

        // Assert attributes did not change
        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'name' => 'Valid Admin Pengprov',
            'cabor_id' => $cabor->id
        ]);
    }

    public function test_update_role_to_admin_pengprov_without_cabor_is_rejected()
    {
        $this->actAsSuperAdmin();

        // Create Admin Dispora
        $payload = [
            'name' => 'Admin Dispora',
            'username' => 'admin_dispora_1',
            'email' => 'dispora1@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Dispora Provinsi',
            'cabor_id' => null,
        ];
        $response = $this->postJson('/api/v1/users', $payload);
        $userId = $response->json('id');

        // Update role to Admin Pengprov (wajib cabor) without setting cabor_id
        $updatePayload = [
            'name' => 'Admin Dispora',
            'username' => 'admin_dispora_1',
            'email' => 'dispora1@test.com',
            'role' => 'Admin Pengprov',
        ];

        $responseUpdate = $this->putJson("/api/v1/users/{$userId}", $updatePayload);

        $responseUpdate->assertStatus(422)
                       ->assertJsonValidationErrors(['cabor_id']);

        // Ensure role was not updated
        $user = User::find($userId);
        $this->assertTrue($user->hasRole('Admin Dispora Provinsi'));
        $this->assertFalse($user->hasRole('Admin Pengprov'));
    }

    public function test_update_role_to_admin_pengprov_with_cabor_is_successful()
    {
        $this->actAsSuperAdmin();

        // Create Admin Dispora initially
        $payload = [
            'name' => 'Admin Dispora',
            'username' => 'admin_dispora_2',
            'email' => 'dispora2@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Dispora Provinsi',
            'cabor_id' => null,
        ];
        $response = $this->postJson('/api/v1/users', $payload);
        $userId = $response->json('id');

        $cabor = Cabor::first();

        // Update role to Admin Pengprov AND set cabor_id
        $updatePayload = [
            'name' => 'Admin Dispora updated to Pengprov',
            'username' => 'admin_dispora_2',
            'email' => 'dispora2@test.com',
            'role' => 'Admin Pengprov',
            'cabor_id' => $cabor->id,
            'jenis_id' => $this->jenisWajib(),
        ];

        $responseUpdate = $this->putJson("/api/v1/users/{$userId}", $updatePayload);

        $responseUpdate->assertStatus(200);

        // Ensure final state is correct
        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'cabor_id' => $cabor->id,
        ]);

        $user = User::find($userId);
        $this->assertTrue($user->hasRole('Admin Pengprov'));
        $this->assertFalse($user->hasRole('Admin Dispora Provinsi')); // Replaced by syncRoles
    }

    public function test_multi_role_account_with_missing_cabor_is_rejected_on_api_and_update()
    {
        // 1. Create a legacy multi-role account without cabor
        $multiUser = User::create([
            'name' => 'Multi Role User',
            'username' => 'multirole',
            'email' => 'multirole@test.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Sportif2026!'),
            'cabor_id' => null, // NULL cabor
            'is_active' => true,
        ]);
        $multiUser->google2fa_secret = 'SECRET1234567890';
        $multiUser->save();

        // Has both unrestricted and restricted roles
        $multiUser->assignRole(['Admin Dispora Provinsi', 'Admin Pengprov']);

        // 2. Access data API is rejected
        $this->actingAs($multiUser)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $multiUser->id,
            'auth_session_version' => $multiUser->auth_session_version
        ]);

        $response = $this->getJson('/api/v1/events');
        $response->assertStatus(403)
                 ->assertJson(['code' => 'ACCOUNT_DOMAIN_INCOMPLETE']);

        // 3. Update without role payload evaluates ALL roles and rejects
        $this->actAsSuperAdmin();
        $updatePayload = [
            'name' => 'Multi Role User Updated',
            'username' => 'multirole',
            'email' => 'multirole@test.com',
            // No role sent, should evaluate existing roles: 'Admin Dispora Provinsi', 'Admin Pengprov'
        ];

        $responseUpdate = $this->putJson("/api/v1/users/{$multiUser->id}", $updatePayload);
        $responseUpdate->assertStatus(422)
                       ->assertJsonValidationErrors(['cabor_id']);
    }

    public function test_partial_update_without_role_and_cabor_retains_data()
    {
        $this->actAsSuperAdmin();
        $cabor = Cabor::first();

        $payload = [
            'name' => 'Valid Admin Pengprov',
            'username' => 'valid_admin2',
            'email' => 'valid2@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Pengprov',
            'cabor_id' => $cabor->id,
            'jenis_id' => $this->jenisWajib(),
        ];

        $response = $this->postJson('/api/v1/users', $payload);
        $userId = $response->json('id');

        // Update only name
        $updatePayload = [
            'name' => 'Valid Admin Pengprov Ganti Nama',
            'username' => 'valid_admin2',
            'email' => 'valid2@test.com',
        ];

        $responseUpdate = $this->putJson("/api/v1/users/{$userId}", $updatePayload);
        $responseUpdate->assertStatus(200);

        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'name' => 'Valid Admin Pengprov Ganti Nama',
            'cabor_id' => $cabor->id
        ]);

        $user = User::find($userId);
        $this->assertTrue($user->hasRole('Admin Pengprov'));
    }

    public function test_partial_update_on_multi_role_account_retains_all_roles()
    {
        $this->actAsSuperAdmin();
        $cabor = Cabor::first();

        // Need to create it manually since API store only assigns one role
        $multiUser = User::create([
            'name' => 'Multi Role Valid',
            'username' => 'multivalid',
            'email' => 'multivalid@test.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Sportif2026!'),
            'cabor_id' => $cabor->id,
            'jenis_id' => $this->jenisWajib(),
            'is_active' => true,
        ]);
        $multiUser->assignRole(['Admin Dispora Provinsi', 'Admin Pengprov']);

        // Update only name
        $updatePayload = [
            'name' => 'Multi Role Valid Updated',
            'username' => 'multivalid',
            'email' => 'multivalid@test.com',
            // 'cabor_id' and 'role' are omitted
        ];

        $responseUpdate = $this->putJson("/api/v1/users/{$multiUser->id}", $updatePayload);
        $responseUpdate->assertStatus(200);

        $this->assertDatabaseHas('users', [
            'id' => $multiUser->id,
            'name' => 'Multi Role Valid Updated',
            'cabor_id' => $cabor->id
        ]);

        $user = User::find($multiUser->id);
        $this->assertTrue($user->hasRole('Admin Pengprov'));
        $this->assertTrue($user->hasRole('Admin Dispora Provinsi'));
    }

    public function test_role_yang_tidak_terdaftar_ditolak_validasi_tanpa_mengubah_data()
    {
        $this->actAsSuperAdmin();
        $cabor = Cabor::first();

        $payload = [
            'name' => 'Before Error',
            'username' => 'before_error',
            'email' => 'before@test.com',
            'password' => 'Sportif2026!',
            'role' => 'Admin Pengprov',
            'cabor_id' => $cabor->id,
            'jenis_id' => $this->jenisWajib(),
        ];

        $response = $this->postJson('/api/v1/users', $payload);
        $userId = $response->json('id');

        // Role yang tidak ada pada tabel `roles` dulu lolos validasi dan baru
        // gagal di dalam transaksi sebagai galat 500 tanpa menunjuk field.
        // Sekarang ditolak sebagai galat validasi pada field `role`.
        $updatePayload = [
            'name' => 'After Error',
            'username' => 'before_error',
            'email' => 'before@test.com',
            'role' => 'Role Hantu Yang Tidak Ada',
            'cabor_id' => $cabor->id,
            'jenis_id' => $this->jenisWajib(),
        ];

        $responseUpdate = $this->putJson("/api/v1/users/{$userId}", $updatePayload);
        $responseUpdate->assertStatus(422)->assertJsonValidationErrors(['role']);

        // Tidak ada atribut yang berubah.
        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'name' => 'Before Error',
        ]);
        $this->assertTrue(User::find($userId)->hasRole('Admin Pengprov'));
    }

    public function test_legacy_incomplete_user_api_access_is_rejected_with_403()
    {
        // Create an incomplete legacy user (bypassing validation)
        $legacyUser = User::create([
            'name' => 'Legacy Incomplete',
            'username' => 'legacy',
            'email' => 'legacy@test.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Sportif2026!'),
            'cabor_id' => null,
            'is_active' => true,
        ]);
        $legacyUser->google2fa_secret = 'SECRET1234567890';
        $legacyUser->save();
        $legacyUser->assignRole('Admin Pengprov');

        $this->actingAs($legacyUser)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $legacyUser->id,
            'auth_session_version' => $legacyUser->auth_session_version
        ]);

        // Access protected data API
        $response = $this->getJson('/api/v1/events');
        $response->assertStatus(403)
                 ->assertJson([
                     'code' => 'ACCOUNT_DOMAIN_INCOMPLETE'
                 ]);
    }

    public function test_legacy_incomplete_user_web_access_shows_403_view_but_can_logout()
    {
        $legacyUser = User::create([
            'name' => 'Legacy Incomplete Web',
            'username' => 'legacy_web',
            'email' => 'legacyweb@test.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Sportif2026!'),
            'cabor_id' => null,
            'is_active' => true,
        ]);
        $legacyUser->google2fa_secret = 'SECRET1234567890';
        $legacyUser->save();
        $legacyUser->assignRole('Admin Pengprov');

        $this->actingAs($legacyUser)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $legacyUser->id,
            'auth_session_version' => $legacyUser->auth_session_version
        ]);

        // Access protected web route
        $response = $this->get('/admin');
        $response->assertStatus(403);

        // Assert the custom view is returned containing "Account Domain Incomplete"
        $response->assertSee('Cabang Olahraga atau Wilayah yang spesifik');
        $response->assertSee('Logout');

        // But logout route should still be accessible
        $logoutResponse = $this->post('/admin/logout');
        $logoutResponse->assertRedirect('/admin/login');
        $this->assertGuest();
    }
    public function test_legacy_incomplete_region_user_api_access_is_rejected_with_403()
    {
        $legacyUser = User::create([
            'name' => 'Legacy Incomplete Region',
            'username' => 'legacy_region',
            'email' => 'legacy_region@test.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Sportif2026!'),
            'kab_kota_id' => null, // INCOMPLETE DOMAIN
            'is_active' => true,
        ]);
        $legacyUser->google2fa_secret = 'SECRET1234567890';
        $legacyUser->save();
        $legacyUser->assignRole('Admin Dispora Kab/Kota'); // Role wajib wilayah, tidak wajib cabor

        $this->actingAs($legacyUser)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $legacyUser->id,
            'auth_session_version' => $legacyUser->auth_session_version
        ]);

        $response = $this->getJson('/api/v1/events');
        $response->assertStatus(403)
                 ->assertJson([
                     'code' => 'ACCOUNT_DOMAIN_INCOMPLETE'
                 ]);
    }

    public function test_legacy_incomplete_region_user_web_access_shows_403_view_but_can_logout()
    {
        $legacyUser = User::create([
            'name' => 'Legacy Incomplete Region Web',
            'username' => 'legacy_region_web',
            'email' => 'legacy_region_web@test.com',
            'password' => \Illuminate\Support\Facades\Hash::make('Sportif2026!'),
            'kab_kota_id' => null,
            'is_active' => true,
        ]);
        $legacyUser->google2fa_secret = 'SECRET1234567890';
        $legacyUser->save();
        $legacyUser->assignRole('Admin Dispora Kab/Kota');

        $this->actingAs($legacyUser)->withSession([
            'mfa_verified' => true,
            'mfa_verified_user_id' => $legacyUser->id,
            'auth_session_version' => $legacyUser->auth_session_version
        ]);

        $response = $this->get('/admin');
        $response->assertStatus(403);
        $response->assertSee('Cabang Olahraga atau Wilayah yang spesifik'); // Updated text from previous fixes if applicable, or just "Incomplete"
        $response->assertSee('Logout');

        $logoutResponse = $this->post('/admin/logout');
        $logoutResponse->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_admin_dispora_kab_kota_must_have_kab_kota()
    {
        $this->actAsSuperAdmin();

        $kab = \App\Models\KabKota::first();
        if (!$kab) {
            $kab = \App\Models\KabKota::create([
                'name' => 'Kabupaten Test',
                'code' => 'KT',
                'type' => 'kab',
                'latitude' => 0,
                'longitude' => 0,
            ]);
        }

        // 1. Perubahan menjadi Admin Dispora Kab/Kota tanpa wilayah ditolak, atribut dan role lama utuh
        $userProv = User::factory()->create([
            'name' => 'Admin Provinsi Valid',
            'username' => 'admin_prov_1',
            'email' => 'prov1@test.com',
            'kab_kota_id' => null,
            'is_active' => true,
        ]);
        $userProv->assignRole('Admin Dispora Provinsi'); // Role provinsi sah tanpa kab_kota

        $resChangeRoleInvalid = $this->putJson("/api/v1/users/{$userProv->id}", [
            'name' => 'Mencoba Update',
            'username' => $userProv->username,
            'email' => $userProv->email,
            'role' => 'Admin Dispora Kab/Kota',
            'kab_kota_id' => null, // GAGAL
        ]);
        $resChangeRoleInvalid->assertStatus(422)->assertJsonValidationErrors('kab_kota_id');

        // Assert role and attributes unchanged
        $unchangedUser = User::find($userProv->id);
        $this->assertTrue($unchangedUser->hasRole('Admin Dispora Provinsi'));
        $this->assertFalse($unchangedUser->hasRole('Admin Dispora Kab/Kota'));
        $this->assertNull($unchangedUser->kab_kota_id);
        $this->assertEquals('Admin Provinsi Valid', $unchangedUser->name);

        // 2. Perubahan role yang sama dengan wilayah valid berhasil
        $resChangeRoleValid = $this->putJson("/api/v1/users/{$userProv->id}", [
            'name' => 'Admin Kab Kota Valid',
            'username' => $userProv->username,
            'email' => $userProv->email,
            'role' => 'Admin Dispora Kab/Kota',
            'kab_kota_id' => $kab->id, // SAH
            'jenis_id' => $this->jenisWajib(),
        ]);
        $resChangeRoleValid->assertStatus(200);

        // Assert role and attributes changed
        $updatedUser = User::find($userProv->id);
        $this->assertTrue($updatedUser->hasRole('Admin Dispora Kab/Kota'));
        $this->assertFalse($updatedUser->hasRole('Admin Dispora Provinsi'));
        $this->assertEquals($kab->id, $updatedUser->kab_kota_id);
        $this->assertEquals('Admin Kab Kota Valid', $updatedUser->name);
    }
}
