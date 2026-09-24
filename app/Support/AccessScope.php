<?php

namespace App\Support;

use App\Models\User;

/**
 * Cakupan data sebuah akun, dihitung satu kali di satu tempat.
 *
 * Sebelumnya setiap modul menyimpulkan sendiri cakupan akun dari kolom
 * `jenis_id`, `kab_kota_id`, dan `cabor_id`, sehingga aturannya berbeda-beda
 * antar-modul dan sebuah akun yang kolom wajibnya kosong justru memperoleh
 * seluruh data. Kelas ini menjadi satu-satunya sumber kebenaran: TenancyScope,
 * middleware pengikat domain, controller, dropdown, dan ekspor semuanya membaca
 * dari sini.
 *
 * Tiga dimensi cakupan dibedakan dengan tegas:
 *
 *  - `jenisId`    — domain/bidang (Olahraga Prestasi, Kepemudaan, dst).
 *  - `kabKotaId`  — wilayah kabupaten/kota.
 *  - `caborId`    — cabang olahraga.
 *
 * `null` pada sebuah dimensi berarti "seluruh nilai dimensi itu", bukan
 * "belum diisi". Keadaan "wajib tetapi belum diisi" ditangani terpisah lewat
 * {@see kekurangan()} dan membuat akun tidak memperoleh data apa pun.
 *
 * Cara tiap role memakai dimensinya ditetapkan pada {@see KEBIJAKAN_ROLE}.
 * "Semua Bidang" di sini adalah kewenangan yang ditentukan ROLE — tidak ada
 * record domain bernama "Semua Bidang", dan akun tidak dapat memintanya lewat
 * payload: kolom `jenis_id` pada akun semacam itu diabaikan.
 */
final class AccessScope
{
    /** Role tanpa batas sama sekali, termasuk pengelolaan akun. */
    public const ROLE_SUPERADMIN = 'SuperAdmin';

    /**
     * ID domain Olahraga Prestasi pada tabel `jenis`.
     *
     * Diverifikasi terhadap basis data lokal `sportif_db` (baris id 1 bernama
     * "Olahraga Prestasi") dan urutan pembuatannya pada DatabaseSeeder. Nilai
     * ini dipakai kebijakan role KONI, jadi dipatok sebagai ID — bukan dicari
     * lewat nama — supaya penggantian ejaan master tidak diam-diam mengubah
     * kewenangan akun.
     */
    public const JENIS_OLAHRAGA_PRESTASI = 1;

    /**
     * ID domain Kepramukaan pada tabel `jenis`, dipakai kebijakan Kwarda dan
     * Kwarcab. Diverifikasi terhadap `sportif_db` (id 4 bernama "Kepramukaan")
     * dan DatabaseSeeder; tes KonsistensiMasterTest menjaga kecocokannya.
     */
    public const JENIS_KEPRAMUKAAN = 4;

    /** Mode dimensi: seluruh nilai menurut kebijakan; kolom akun diabaikan. */
    public const MODE_SEMUA = 'semua';

    /** Mode dimensi: wajib diisi pada akun; kosong berarti akun ditahan. */
    public const MODE_WAJIB = 'wajib';

    /** Mode dimensi: berlaku bila diisi, seluruh nilai bila dikosongkan. */
    public const MODE_OPSIONAL = 'opsional';

    /** Mode dimensi: nilainya ditetapkan kebijakan role, bukan akun. */
    public const MODE_TETAP = 'tetap';

    /**
     * Kebijakan cakupan per role.
     *
     * Nilai tiap dimensi: MODE_SEMUA, MODE_WAJIB, MODE_OPSIONAL, atau sebuah
     * bilangan bulat (nilai tetap). Role yang tidak tercantum memakai
     * MODE_OPSIONAL pada ketiga dimensi — pembatasan lama dipertahankan, tidak
     * ada perluasan diam-diam.
     *
     * Setiap baris berasal dari keputusan pengguna yang dinyatakan eksplisit;
     * nama role tidak pernah dipakai untuk menyimpulkan kewajiban.
     *
     * Keputusan UAT 23 September 2026 menggantikan ketentuan lama "Admin
     * Dispora Kab/Kota wajib satu domain": Dispora dan Kepala Dinas Kab/Kota
     * menaungi SEMUA bidang di wilayahnya, dan cabor tidak membatasi mereka.
     */
    private const KEBIJAKAN_ROLE = [
        'Admin Dispora Provinsi' => ['jenis' => self::MODE_SEMUA, 'kab_kota' => self::MODE_SEMUA, 'cabor' => self::MODE_SEMUA],
        'Admin Bidang Provinsi'  => ['jenis' => self::MODE_WAJIB, 'kab_kota' => self::MODE_SEMUA, 'cabor' => self::MODE_SEMUA],
        'Admin Dispora Kab/Kota' => ['jenis' => self::MODE_SEMUA, 'kab_kota' => self::MODE_WAJIB, 'cabor' => self::MODE_SEMUA],
        'Kepala Dinas Kab/Kota'  => ['jenis' => self::MODE_SEMUA, 'kab_kota' => self::MODE_WAJIB, 'cabor' => self::MODE_SEMUA],
        'Admin Koni Provinsi'    => ['jenis' => self::JENIS_OLAHRAGA_PRESTASI, 'kab_kota' => self::MODE_SEMUA, 'cabor' => self::MODE_SEMUA],
        'Admin Koni Kab/Kota'    => ['jenis' => self::JENIS_OLAHRAGA_PRESTASI, 'kab_kota' => self::MODE_WAJIB, 'cabor' => self::MODE_SEMUA],
        'Admin Pengprov'         => ['jenis' => self::MODE_WAJIB, 'kab_kota' => self::MODE_OPSIONAL, 'cabor' => self::MODE_WAJIB],
        'Ketua Pengprov Cabor'   => ['jenis' => self::MODE_OPSIONAL, 'kab_kota' => self::MODE_OPSIONAL, 'cabor' => self::MODE_WAJIB],
        'Ketua Pengcab Cabor'    => ['jenis' => self::MODE_OPSIONAL, 'kab_kota' => self::MODE_OPSIONAL, 'cabor' => self::MODE_WAJIB],
        // Keputusan 23 September 2026 (putaran kedua): Kwarda/Kwarcab terkunci
        // Kepramukaan; cabor tidak berlaku bagi keduanya.
        'Admin Kwarda'           => ['jenis' => self::JENIS_KEPRAMUKAAN, 'kab_kota' => self::MODE_SEMUA, 'cabor' => self::MODE_SEMUA],
        'Admin Kwarcab'          => ['jenis' => self::JENIS_KEPRAMUKAAN, 'kab_kota' => self::MODE_WAJIB, 'cabor' => self::MODE_SEMUA],
        'Admin OKP'              => ['jenis' => self::MODE_OPSIONAL, 'kab_kota' => self::MODE_WAJIB, 'cabor' => self::MODE_OPSIONAL],
    ];

    /** Role yang cakupannya hanya data penyandang disabilitas. */
    public const ROLE_DISABILITAS = [
        'Ketua NPCI Provinsi',
        'Ketua NPCI Kab/Kota',
        'Admin NPCI Provinsi',
    ];

    /** Kolom akun dan label untuk tiap dimensi. */
    private const DIMENSI = [
        'jenis'    => ['field' => 'jenis_id',    'label' => 'domain/bidang',   'dimensi' => 'domain'],
        'kab_kota' => ['field' => 'kab_kota_id', 'label' => 'kabupaten/kota',  'dimensi' => 'wilayah'],
        'cabor'    => ['field' => 'cabor_id',    'label' => 'cabang olahraga', 'dimensi' => 'cabor'],
    ];

    private function __construct(
        private readonly ?User $user,
        private readonly bool $superAdmin,
        /** @var array{jenis: string, kab_kota: string, cabor: string} */
        private readonly array $mode,
        private readonly ?int $jenisId,
        private readonly ?int $kabKotaId,
        private readonly ?int $caborId,
        private readonly bool $disabilitasSaja,
        /** @var array<int, array{dimensi: string, field: string, pesan: string}> */
        private readonly array $kekurangan,
    ) {
    }

    /** Cakupan tanpa akun (permintaan publik): tidak ada pembatasan akun. */
    public static function publik(): self
    {
        return new self(null, false, self::modeSeragam(self::MODE_SEMUA), null, null, null, false, []);
    }

    public static function untuk(?User $user): self
    {
        if (! $user) {
            return self::publik();
        }

        return self::bangun($user, $user->getRoleNames()->all(), [
            'jenis_id'    => $user->jenis_id,
            'kab_kota_id' => $user->kab_kota_id,
            'cabor_id'    => $user->cabor_id,
        ]);
    }

    /**
     * Cakupan hipotetis dari role dan kolom cakupan yang belum disimpan.
     *
     * Dipakai formulir User & Role untuk memvalidasi penugasan organisasi
     * terhadap role dan cakupan yang SEDANG diisi, sebelum akun disimpan.
     *
     * @param  array<int, string>  $roles
     * @param  array{jenis_id?: mixed, kab_kota_id?: mixed, cabor_id?: mixed}  $kolom
     */
    public static function dariKonfigurasi(array $roles, array $kolom): self
    {
        return self::bangun(null, array_values($roles), $kolom);
    }

    /**
     * @param  array<int, string>  $roles
     * @param  array<string, mixed>  $kolom
     */
    private static function bangun(?User $user, array $roles, array $kolom): self
    {
        if (in_array(self::ROLE_SUPERADMIN, $roles, true)) {
            return new self($user, true, self::modeSeragam(self::MODE_SEMUA), null, null, null, false, []);
        }

        // Akun tanpa role sama sekali tidak pernah berarti "boleh semuanya".
        if ($roles === []) {
            return new self($user, false, self::modeSeragam(self::MODE_OPSIONAL), null, null, null, false, [[
                'dimensi' => 'role',
                'field'   => 'role',
                'pesan'   => 'Akun ini belum memiliki role. Mintalah SuperAdmin menetapkan role terlebih dahulu.',
            ]]);
        }

        $kebijakan = self::kebijakanGabungan($roles);
        $disabilitasSaja = (bool) array_intersect($roles, self::ROLE_DISABILITAS);

        $nilai = [];
        $mode = [];
        $kekurangan = [];

        foreach (self::DIMENSI as $kunci => $info) {
            $aturan = $kebijakan[$kunci];

            if (is_int($aturan)) {
                // Nilai ditetapkan role; kolom akun diabaikan.
                $mode[$kunci] = self::MODE_TETAP;
                $nilai[$kunci] = $aturan;
                continue;
            }

            $mode[$kunci] = $aturan;

            if ($aturan === self::MODE_SEMUA) {
                // Kolom cakupan pada akun sengaja diabaikan: role ini memperoleh
                // seluruh nilai dimensi menurut kebijakan, sehingga nilai sisa
                // konfigurasi lama tidak boleh mempersempitnya.
                $nilai[$kunci] = null;
                continue;
            }

            $nilai[$kunci] = self::intAtauNull($kolom[$info['field']] ?? null);

            if ($aturan === self::MODE_WAJIB && $nilai[$kunci] === null) {
                $kekurangan[] = [
                    'dimensi' => $info['dimensi'],
                    'field'   => $info['field'],
                    'pesan'   => 'Role akun ini wajib terikat pada satu ' . $info['label'] . ', tetapi ' . $info['label'] . ' belum dipilih.',
                ];
            }
        }

        return new self(
            $user,
            false,
            $mode,
            $nilai['jenis'],
            $nilai['kab_kota'],
            $nilai['cabor'],
            $disabilitasSaja,
            $kekurangan,
        );
    }

    /**
     * Domain akun yang membatasi daftar referensi, atau null bila tidak ada.
     *
     * Referensi master tetap tersedia untuk dropdown, tetapi akun satu domain
     * (misalnya Admin Bidang Provinsi, KONI, Kwarda) hanya menerima nilai
     * domainnya sendiri. Permukaan publik memakai kebijakan publiknya sendiri.
     */
    public static function jenisReferensi(): ?int
    {
        if (\App\Support\KonteksPublik::aktif() || ! auth()->check()) {
            return null;
        }

        $scope = self::untuk(auth()->user());

        return $scope->lengkap() ? $scope->jenisId() : null;
    }

    // ── Kebijakan per role ───────────────────────────────────────────────

    /**
     * Kebijakan gabungan beberapa role.
     *
     * Menumpuk role tidak pernah melebarkan cakupan: dimensi bernilai "semua"
     * hanya bila SELURUH role mengatakan "semua". Nilai tetap mengalahkan
     * kewajiban, kewajiban mengalahkan opsional.
     *
     * @param  iterable<int, string>|string|null  $roles
     * @return array{jenis: string|int, kab_kota: string|int, cabor: string|int}
     */
    public static function kebijakanGabungan($roles): array
    {
        $nama = User::namaRole($roles);

        if (in_array(self::ROLE_SUPERADMIN, $nama, true)) {
            return self::modeSeragam(self::MODE_SEMUA);
        }

        if ($nama === []) {
            return self::modeSeragam(self::MODE_OPSIONAL);
        }

        $hasil = [];

        foreach (array_keys(self::DIMENSI) as $kunci) {
            $semua = array_map(fn ($r) => self::KEBIJAKAN_ROLE[$r][$kunci] ?? self::MODE_OPSIONAL, $nama);

            $tetap = array_values(array_unique(array_filter($semua, 'is_int')));

            if (count($tetap) === 1) {
                $hasil[$kunci] = $tetap[0];
            } elseif (count($tetap) > 1) {
                // Dua role menetapkan nilai berbeda. Tidak ada nilai yang aman
                // untuk dipilih, jadi dimensi ini diperlakukan wajib dan
                // mengikuti kolom akun.
                $hasil[$kunci] = self::MODE_WAJIB;
            } elseif (in_array(self::MODE_WAJIB, $semua, true)) {
                $hasil[$kunci] = self::MODE_WAJIB;
            } elseif (in_array(self::MODE_OPSIONAL, $semua, true)) {
                $hasil[$kunci] = self::MODE_OPSIONAL;
            } else {
                $hasil[$kunci] = self::MODE_SEMUA;
            }
        }

        return $hasil;
    }

    /**
     * Nama role yang mewajibkan sebuah dimensi, untuk terjemahan SQL.
     *
     * @param  string  $dimensi  'jenis' | 'kab_kota' | 'cabor'
     * @return array<int, string>
     */
    public static function roleWajib(string $dimensi): array
    {
        return array_keys(array_filter(
            self::KEBIJAKAN_ROLE,
            fn ($k) => ($k[$dimensi] ?? null) === self::MODE_WAJIB
        ));
    }

    /**
     * Role yang tidak memakai kolom cakupan sama sekali (seluruh dimensi
     * "semua"), yaitu role berkewenangan lintas domain.
     *
     * @return array<int, string>
     */
    public static function roleLintasDomain(): array
    {
        return array_keys(array_filter(
            self::KEBIJAKAN_ROLE,
            fn ($k) => $k === self::modeSeragam(self::MODE_SEMUA)
        ));
    }

    /** @return array{jenis: string, kab_kota: string, cabor: string} */
    private static function modeSeragam(string $mode): array
    {
        return ['jenis' => $mode, 'kab_kota' => $mode, 'cabor' => $mode];
    }

    private static function intAtauNull($nilai): ?int
    {
        return ($nilai === null || $nilai === '') ? null : (int) $nilai;
    }

    // ── Pertanyaan tentang cakupan ───────────────────────────────────────

    public function superAdmin(): bool
    {
        return $this->superAdmin;
    }

    /** Berwenang atas data seluruh domain, wilayah, dan cabor menurut role. */
    public function lintasDomain(): bool
    {
        return $this->mode === self::modeSeragam(self::MODE_SEMUA);
    }

    /**
     * Role akun menaungi seluruh bidang (mungkin tetap dibatasi wilayah).
     *
     * Ini kewenangan dari role, bukan keadaan "domain belum diisi".
     */
    public function semuaBidang(): bool
    {
        return $this->mode['jenis'] === self::MODE_SEMUA;
    }

    /**
     * Mode sebuah dimensi pada akun ini.
     *
     * @param  string  $dimensi  'jenis' | 'kab_kota' | 'cabor'
     */
    public function mode(string $dimensi): string
    {
        return $this->mode[$dimensi];
    }

    public function jenisId(): ?int
    {
        return $this->jenisId;
    }

    public function kabKotaId(): ?int
    {
        return $this->kabKotaId;
    }

    public function caborId(): ?int
    {
        return $this->caborId;
    }

    public function disabilitasSaja(): bool
    {
        return $this->disabilitasSaja;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    /** Benar bila akun tidak dibatasi sama sekali pada ketiga dimensi. */
    public function tanpaBatas(): bool
    {
        return $this->lengkap()
            && $this->jenisId === null
            && $this->kabKotaId === null
            && $this->caborId === null
            && ! $this->disabilitasSaja;
    }

    /** Akun boleh melihat data domain Olahraga Prestasi. */
    public function aksesOlahragaPrestasi(): bool
    {
        return $this->lengkap()
            && ($this->jenisId === null || $this->jenisId === self::JENIS_OLAHRAGA_PRESTASI);
    }

    public function lengkap(): bool
    {
        return $this->kekurangan === [];
    }

    /** @return array<int, array{dimensi: string, field: string, pesan: string}> */
    public function kekurangan(): array
    {
        return $this->kekurangan;
    }

    public function pesanKekurangan(): string
    {
        if ($this->lengkap()) {
            return '';
        }

        return implode(' ', array_column($this->kekurangan, 'pesan'));
    }

    /**
     * Tanda tangan cakupan untuk kunci cache.
     *
     * Setiap cache yang isinya bergantung pada cakupan wajib memakai nilai ini
     * supaya angka antar-akun tidak pernah tertukar.
     */
    public function tandaTangan(): string
    {
        if ($this->superAdmin) {
            return 'superadmin';
        }

        return implode(':', [
            $this->lengkap() ? 'L' : 'X',
            $this->jenisId ?? '*',
            $this->kabKotaId ?? '*',
            $this->caborId ?? '*',
            $this->disabilitasSaja ? 'D' : '-',
        ]);
    }

    // ── Pemeriksaan nilai yang dikirim pemanggil ─────────────────────────

    public function bolehJenis($jenisId): bool
    {
        if ($this->jenisId === null) {
            return $this->lengkap();
        }

        return $jenisId !== null && $jenisId !== '' && (int) $jenisId === $this->jenisId;
    }

    public function bolehKabKota($kabKotaId): bool
    {
        if ($this->kabKotaId === null) {
            return $this->lengkap();
        }

        return $kabKotaId !== null && $kabKotaId !== '' && (int) $kabKotaId === $this->kabKotaId;
    }

    public function bolehCabor($caborId): bool
    {
        if ($this->caborId === null) {
            return $this->lengkap();
        }

        return $caborId !== null && $caborId !== '' && (int) $caborId === $this->caborId;
    }

    /**
     * Nilai wilayah yang harus dipakai saat menyimpan.
     *
     * Akun berwilayah selalu menulis ke wilayahnya sendiri; akun lintas wilayah
     * memakai nilai yang dikirim.
     */
    public function wilayahUntukSimpan($diminta)
    {
        return $this->kabKotaId ?? $diminta;
    }
}
