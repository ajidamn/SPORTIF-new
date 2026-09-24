<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use App\Support\AccessScope;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'username', 'email', 'password', 'kab_kota_id', 'cabor_id', 'jenis_id', 'is_active',
        'must_change_password', 'password_changed_at',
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
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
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
     * Organisasi yang ditugaskan kepada akun ini (role organisasi).
     *
     * Query ke Organisasi tetap melewati TenancyScope akun yang sedang
     * masuk, sehingga penugasan tidak pernah membuka organisasi di luar
     * cakupan.
     */
    public function organisasiDitugaskan()
    {
        return $this->belongsToMany(Organisasi::class, 'organisasi_user')
            ->withPivot('ditugaskan_oleh')
            ->withTimestamps();
    }

    /**
     * Nama-nama role dari bentuk apa pun (string, array, koleksi model Role).
     *
     * @return array<int, string>
     */
    public static function namaRole($roles): array
    {
        if ($roles === null) {
            return [];
        }

        if (is_string($roles)) {
            return [$roles];
        }

        if ($roles instanceof \Illuminate\Support\Collection) {
            $roles = $roles->all();
        }

        if (! is_array($roles)) {
            $roles = [$roles];
        }

        $nama = [];
        foreach ($roles as $role) {
            if (is_string($role)) {
                $nama[] = $role;
            } elseif (is_object($role) && isset($role->name)) {
                $nama[] = (string) $role->name;
            } elseif (is_array($role) && isset($role['name'])) {
                $nama[] = (string) $role['name'];
            }
        }

        return $nama;
    }

    /**
     * Mengecek apakah role yang diberikan wajib terikat pada cabor spesifik.
     *
     * Seluruh kebijakan dimensi berada di App\Support\AccessScope agar aturan
     * cakupan terbaca dari satu berkas.
     */
    public static function requiresCabor($roles): bool
    {
        return AccessScope::kebijakanGabungan($roles)['cabor'] === AccessScope::MODE_WAJIB;
    }

    /**
     * Mengecek apakah role yang diberikan wajib terikat pada kab/kota spesifik.
     */
    public static function requiresKabKota($roles): bool
    {
        return AccessScope::kebijakanGabungan($roles)['kab_kota'] === AccessScope::MODE_WAJIB;
    }

    /**
     * Mengecek apakah role yang diberikan wajib terikat pada satu domain.
     */
    public static function requiresJenis($roles): bool
    {
        return AccessScope::kebijakanGabungan($roles)['jenis'] === AccessScope::MODE_WAJIB;
    }

    /**
     * Ringkasan kebutuhan cakupan sebuah role, dipakai formulir User & Role dan
     * validasi backend supaya keduanya tidak pernah berbeda pendapat.
     *
     * Nilai tiap dimensi:
     *  - 'wajib'    — harus dipilih; kosong berarti akun ditahan.
     *  - 'opsional' — berlaku bila dipilih, seluruh nilai bila dikosongkan.
     *  - 'semua'    — role menaungi seluruh nilai dimensi ini ("Semua Bidang"
     *                 untuk domain); kolom akun tidak dipakai dan dikosongkan.
     *  - 'tetap'    — nilainya ditetapkan role (lihat `nilai_tetap`).
     *
     * @return array{jenis: string, kab_kota: string, cabor: string, nilai_tetap: array<string, int>}
     */
    public static function kebutuhanCakupan($roles): array
    {
        $kebijakan = AccessScope::kebijakanGabungan($roles);

        $hasil = ['nilai_tetap' => []];

        foreach (['jenis', 'kab_kota', 'cabor'] as $dimensi) {
            $aturan = $kebijakan[$dimensi];

            if (is_int($aturan)) {
                $hasil[$dimensi] = AccessScope::MODE_TETAP;
                $hasil['nilai_tetap'][$dimensi] = $aturan;
            } else {
                $hasil[$dimensi] = $aturan;
            }
        }

        return $hasil;
    }

    /**
     * Ringkasan kelengkapan cakupan akun ini, untuk ditandai pada daftar
     * User & Role.
     *
     * Akun lama yang dimensi wajibnya belum terisi tidak diubah otomatis dan
     * tidak diberi akses lintas domain; ia hanya ditandai agar SuperAdmin tahu
     * apa yang perlu dilengkapi.
     *
     * @return array{lengkap: bool, kekurangan: array<int, array{dimensi: string, field: string, pesan: string}>}
     */
    public function ringkasanCakupan(): array
    {
        $scope = AccessScope::untuk($this);

        return [
            'lengkap'    => $scope->lengkap(),
            'kekurangan' => $scope->kekurangan(),
        ];
    }

    /**
     * Akun yang dimensi wajibnya belum terisi, termasuk akun tanpa role.
     *
     * Aturan di sini adalah terjemahan SQL dari kewajiban dimensi pada AccessScope
     * dan membaca daftar role yang sama, sehingga penyaring daftar tidak pernah
     * berbeda pendapat dengan penjaga akses.
     */
    public function scopeCakupanBelumLengkap($query)
    {
        // SuperAdmin tidak pernah memiliki dimensi wajib, persis seperti pada
        // AccessScope, sehingga ia tidak boleh ikut tertandai walau kebetulan
        // juga memegang role lain.
        return $query
            ->whereDoesntHave('roles', fn ($r) => $r->where('name', AccessScope::ROLE_SUPERADMIN))
            ->where(function ($q) {
                $q->whereDoesntHave('roles')
                  ->orWhere(fn ($w) => $w->whereNull('cabor_id')
                      ->whereHas('roles', fn ($r) => $r->whereIn('name', AccessScope::roleWajib('cabor'))))
                  ->orWhere(fn ($w) => $w->whereNull('kab_kota_id')
                      ->whereHas('roles', fn ($r) => $r->whereIn('name', AccessScope::roleWajib('kab_kota'))))
                  ->orWhere(fn ($w) => $w->whereNull('jenis_id')
                      ->whereHas('roles', fn ($r) => $r->whereIn('name', AccessScope::roleWajib('jenis'))));
            });
    }

    /**
     * Membatalkan seluruh sesi, cookie "ingat saya", dan token API akun ini.
     *
     * Dipakai setiap kali kewenangan akun berubah (role atau cakupan) dan
     * setiap kali kredensialnya direset, supaya sesi lama tidak membawa
     * kewenangan lama ke permintaan berikutnya. Query builder dipakai langsung
     * supaya cast `encrypted` tidak ikut bekerja dan penaikan versi sesi
     * berlangsung atomik.
     */
    public function invalidateSessions(): void
    {
        DB::table('personal_access_tokens')
            ->where('tokenable_type', static::class)
            ->where('tokenable_id', $this->id)
            ->delete();

        DB::table('users')->where('id', $this->id)->update([
            'remember_token'       => null,
            'auth_session_version' => DB::raw('auth_session_version + 1'),
            'updated_at'           => now(),
        ]);

        $this->refresh();
    }
}
