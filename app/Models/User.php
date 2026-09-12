<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'username', 'email', 'password', 'kab_kota_id', 'cabor_id', 'jenis_id', 'is_active',
    ];

    protected $hidden = ['password', 'remember_token', 'google2fa_secret', 'auth_session_version'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'google2fa_secret' => 'encrypted',
            'auth_session_version' => 'integer',
        ];
    }

    public function kabKota()
    {
        return $this->belongsTo(KabKota::class);
    }

    public function cabor()
    {
        return $this->belongsTo(Cabor::class);
    }

    public function jenis()
    {
        return $this->belongsTo(Jenis::class);
    }

    /**
     * Mengecek apakah role yang diberikan wajib terikat pada cabor spesifik.
     */
    public static function requiresCabor($roles): bool
    {
        $rolesRequiringCabor = [
            'Admin Pengprov',
            'Ketua Pengprov Cabor',
            'Ketua Pengcab Cabor'
        ];

        if (is_string($roles)) {
            return in_array($roles, $rolesRequiringCabor);
        }

        if (is_array($roles) || $roles instanceof \Illuminate\Support\Collection) {
            foreach ($roles as $role) {
                $roleName = is_object($role) ? $role->name : (is_array($role) ? ($role['name'] ?? null) : $role);
                if (in_array($roleName, $rolesRequiringCabor)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Mengecek apakah role yang diberikan wajib terikat pada kab/kota spesifik.
     */
    public static function requiresKabKota($roles): bool
    {
        $rolesRequiringKabKota = [
            'Kepala Dinas Kab/Kota',
            'Admin Dispora Kab/Kota',
            'Admin Kwarcab',
            'Admin OKP'
        ];

        if (is_string($roles)) {
            return in_array($roles, $rolesRequiringKabKota);
        }

        if (is_array($roles) || $roles instanceof \Illuminate\Support\Collection) {
            foreach ($roles as $role) {
                $roleName = is_object($role) ? $role->name : (is_array($role) ? ($role['name'] ?? null) : $role);
                if (in_array($roleName, $rolesRequiringKabKota)) {
                    return true;
                }
            }
        }

        return false;
    }
}
