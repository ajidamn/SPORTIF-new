<?php

namespace App\Console\Commands;

use App\Models\Cabor;
use App\Models\Event;
use App\Models\KabKota;
use App\Models\LogSistem;
use App\Models\Orang;
use App\Models\OrangStatus;
use App\Models\Peran;
use App\Models\Prasarana;
use App\Models\RiwayatEvent;
use App\Models\User;
use App\Notifications\MassDataChangeNotification;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Console\Helper\ProgressBar;

/**
 * Mengimpor data POPDA XV, PEPARPEDA III, Eksibisi POPDA XV, PORWAPROV II 2026,
 * serta venue prasarana secara parsial per modul/event dengan progress bar.
 *
 * Mode bawaan adalah dry-run (tidak menulis apa pun). Gunakan `--execute` untuk
 * menerapkan perubahan ke database dan menyalin pas foto ke storage publik.
 */
class ImportEvent2026 extends Command
{
    protected $signature = 'sportif:import-event-2026
                            {--event=all : Target modul: master, popda, peparpeda, eksibisi, porwaprov, venues, atau all}
                            {--execute : Jalankan perubahan ke database dan salin file foto}
                            {--refresh-riwayat : Kosongkan riwayat_event pada event target sebelum menulis ulang}
                            {--popda-sql=F:/POPDA PEPARPEDA 2026/BACKUP_VPS/backup_popda_20261226_151012/01_database_sql/popda_peparpeda_full.sql.gz : Path dump SQL POPDA/PEPARPEDA}
                            {--popda-env=F:/POPDA PEPARPEDA 2026/BACKUP_VPS/backup_popda_20261226_151012/00_manifest/env_production_SECRET.txt : Path file env berisi APP_KEY sumber POPDA}
                            {--popda-photos=F:/POPDA PEPARPEDA 2026/BACKUP_VPS/backup_popda_20261226_151012/04_media_files/private_photos.tar : Path arsip foto POPDA}
                            {--porwa-sql=F:/PORWAPROV 2 2026/BACKUP_SERVER/backup_porwaprov_20261226_125722/01_database/porwaprov_full.sql.gz : Path dump SQL PORWAPROV}
                            {--porwa-env=F:/PORWAPROV 2 2026/BACKUP_SERVER/backup_porwaprov_20261226_125722/04_config_kunci/env_production_RAHASIA.txt : Path file env berisi APP_KEY sumber PORWAPROV}
                            {--porwa-storage=F:/PORWAPROV 2 2026/BACKUP_SERVER/backup_porwaprov_20261226_125722/02_storage/storage_app_lengkap.tar.gz : Path arsip storage PORWAPROV}';

    protected $description = 'Import parsial per event untuk data POPDA XV, PEPARPEDA III, Eksibisi, PORWAPROV II 2026 & Venue dengan progress bar persentase.';

    private const JENIS_OLAHRAGA_PRESTASI = 1;
    private const SKALA_PROVINSI = 2;
    private const POPDA_EVENT_ID = 25;

    private const VALID_TARGETS = ['master', 'popda', 'peparpeda', 'eksibisi', 'porwaprov', 'venues', 'all'];

    /** @var array<string, string> Mapping nama cabor sumber (UPPERCASE) ke nama cabor SPORTIF */
    private const SPORT_NAME_MAP = [
        'BULUTANGKIS'            => 'Bulu Tangkis',
        'AKUATIK'                => 'Akuatik (Renang, Loncat Indah)',
        'RENANG'                 => 'Akuatik (Renang, Loncat Indah)',
        'MIX MARTIAL ARTS (MMA)' => 'MMA',
        'TENIS'                  => 'Tenis Lapangan',
        'BOLA VOLI INDOOR'       => 'Bola Voli Indoor',
        'VOLI INDOOR'            => 'Bola Voli Indoor',
        'BOLA VOLI PANTAI'       => 'Bola Voli Pantai',
        'ANGKAT BESI'            => 'Angkat Besi',
        'ANGKAT BERAT'           => 'Angkat Besi',
        'ATLETIK'                => 'Atletik',
        'BALAP SEPEDA'           => 'Balap Sepeda',
        'BOLA BASKET'            => 'Bola Basket',
        'CATUR'                  => 'Catur',
        'DAYUNG'                 => 'Dayung',
        'GATEBALL'               => 'Gateball',
        'GULAT'                  => 'Gulat',
        'JUDO'                   => 'Judo',
        'KARATE'                 => 'Karate',
        'KEMPO'                  => 'Kempo',
        'MENEMBAK'               => 'Menembak',
        'MUAYTHAI'               => 'Muaythai',
        'PADEL'                  => 'Padel',
        'PANAHAN'                => 'Panahan',
        'PANJAT TEBING'          => 'Panjat Tebing',
        'PARA ATLETIK'           => 'Para Atletik',
        'PARA BULUTANGKIS'       => 'Para Bulu Tangkis',
        'PARA RENANG'            => 'Para Renang',
        'PARA TENIS MEJA'        => 'Para Tenis Meja',
        'PARALAYANG'             => 'Paralayang',
        'PENCAK SILAT'           => 'Pencak Silat',
        'PETANQUE'               => 'Petanque',
        'SELAM'                  => 'Selam',
        'SENAM'                  => 'Senam',
        'SEPAK BOLA'             => 'Sepak Bola',
        'SEPAK TAKRAW'           => 'Sepak Takraw',
        'SKI AIR'                => 'Ski Air',
        'TAEKWONDO'              => 'Taekwondo',
        'TENIS MEJA'             => 'Tenis Meja',
        'TINJU'                  => 'Tinju',
        'WOODBALL'               => 'Woodball',
        'WUSHU'                  => 'Wushu',
    ];

    /** Cabor yang tidak dipertandingkan / typo kosong sehingga dilewati */
    private const IGNORED_SPORTS = ['BERKUDA', 'MUUAI THAY', 'BOLA TANGAN', 'BRIDGE'];

    /** @var array<string, int> Cache hash SHA-256 NIK -> orang.id */
    private array $nikHashIndex = [];

    /** @var array<string, int> Cache nama cabor prestasi lowercase -> cabors.id */
    private array $caborIndex = [];

    /** @var array<string, int> Cache kode BPS kab_kota -> kab_kota.id */
    private array $kabKotaByCode = [];

    /** @var array<string, int> Cache nama peran lowercase -> peran.id */
    private array $peranIndex = [];

    private bool $execute = false;
    private ?string $popdaPhotoExtractDir = null;
    private ?string $porwaPhotoExtractDir = null;

    public function handle(): int
    {
        $target = strtolower((string) $this->option('event'));
        if (! in_array($target, self::VALID_TARGETS, true)) {
            $this->error("Opsi --event={$target} tidak valid. Gunakan: " . implode(', ', self::VALID_TARGETS));
            return self::FAILURE;
        }

        $this->execute = (bool) $this->option('execute');
        $this->info('================================================================');
        $this->info(' SPORTIF 2026 EVENT IMPORTER (' . ($this->execute ? 'MODE: EXECUTE' : 'MODE: DRY-RUN') . ')');
        $this->info(' Target modul: ' . strtoupper($target));
        $this->info('================================================================');

        $this->loadSystemLookups();

        try {
            $stages = $target === 'all'
                ? ['master', 'popda', 'peparpeda', 'eksibisi', 'porwaprov', 'venues']
                : [$target];

            foreach ($stages as $stage) {
                $this->newLine();
                match ($stage) {
                    'master'    => $this->runMasterStage(),
                    'popda'     => $this->runEventStage('popda', 1),
                    'peparpeda' => $this->runEventStage('peparpeda', 2),
                    'eksibisi'  => $this->runEventStage('eksibisi', 3),
                    'porwaprov' => $this->runEventStage('porwaprov', 1),
                    'venues'    => $this->runVenuesStage(),
                };
            }
        } finally {
            $this->cleanupTempDirs();
        }

        $this->newLine();
        $this->info('Selesai (' . ($this->execute ? 'perubahan tersimpan ke database' : 'dry-run selesai, tidak ada perubahan') . ').');

        return self::SUCCESS;
    }

    private function createBar(int $max, string $label): ProgressBar
    {
        $bar = $this->output->createProgressBar(max($max, 1));
        $bar->setFormat("  {$label}: %current%/%max% [%bar%] %percent:3s%% | %message%");
        $bar->setBarWidth(28);
        $bar->setMessage('Memulai...');
        $bar->start();
        return $bar;
    }

    private function loadSystemLookups(): void
    {
        $this->kabKotaByCode = KabKota::pluck('id', 'code')->map(fn ($id) => (int) $id)->all();
        $this->peranIndex = Peran::where('jenis_id', self::JENIS_OLAHRAGA_PRESTASI)
            ->get(['id', 'nama'])
            ->mapWithKeys(fn ($p) => [strtolower(trim($p->nama)) => (int) $p->id])
            ->all();

        $this->refreshCaborIndex();

        // Bangun indeks hash SHA-256 NIK existing tanpa menulis apa pun.
        $this->nikHashIndex = [];
        Orang::withoutGlobalScopes()->withTrashed()->select('id', 'nik')->chunk(500, function ($chunk) {
            foreach ($chunk as $o) {
                $norm = $this->normalizeNik($o->nik);
                if ($norm !== null) {
                    $this->nikHashIndex[hash('sha256', $norm)] = (int) $o->id;
                }
            }
        });
    }

    private function refreshCaborIndex(): void
    {
        $this->caborIndex = Cabor::where('tipe', 'olahraga_prestasi')
            ->get(['id', 'nama'])
            ->mapWithKeys(fn ($c) => [strtolower(trim($c->nama)) => (int) $c->id])
            ->all();
    }

    private function runMasterStage(): void
    {
        $this->info('[STAGE: MASTER] Sinkronisasi cabor prestasi, Event 25 (POPDA XV), dan 3 event baru...');

        $newCabors = [
            ['nama' => 'Bola Voli Pantai', 'nama_pengprov' => 'PBVSI Jawa Timur', 'keterangan' => 'Voli pantai olahraga prestasi'],
            ['nama' => 'Padel',            'nama_pengprov' => 'PBPI Jawa Timur',  'keterangan' => 'Persatuan Besar Padel Indonesia'],
            ['nama' => 'Para Atletik',     'nama_pengprov' => 'NPCI Jawa Timur',  'keterangan' => 'Atletik paralimpik / disabilitas'],
            ['nama' => 'Para Bulu Tangkis','nama_pengprov' => 'NPCI Jawa Timur',  'keterangan' => 'Bulu tangkis paralimpik / disabilitas'],
            ['nama' => 'Para Renang',      'nama_pengprov' => 'NPCI Jawa Timur',  'keterangan' => 'Renang paralimpik / disabilitas'],
            ['nama' => 'Para Tenis Meja',  'nama_pengprov' => 'NPCI Jawa Timur',  'keterangan' => 'Tenis meja paralimpik / disabilitas'],
        ];

        $popda = $this->parseSqlGz((string) $this->option('popda-sql'), ['sports', 'athletes']);
        $porwa = $this->parseSqlGz((string) $this->option('porwa-sql'), ['sports', 'athletes']);

        $popdaSportNames = $this->extractVerifiedEventSportNames($popda, 1);
        $peparpedaSportNames = $this->extractVerifiedEventSportNames($popda, 2);
        $eksibisiSportNames = $this->extractVerifiedEventSportNames($popda, 3);
        $porwaSportNames = $this->extractVerifiedEventSportNames($porwa, 1);

        $bar = $this->createBar(1 + count($newCabors) + 4, 'Master');

        // 1. Rename Bola Voli -> Bola Voli Indoor
        $bolaVoli = Cabor::where('tipe', 'olahraga_prestasi')->where('nama', 'Bola Voli')->first();
        if ($bolaVoli) {
            $bar->setMessage('Rename Bola Voli -> Bola Voli Indoor');
            if ($this->execute) {
                $bolaVoli->update(['nama' => 'Bola Voli Indoor']);
            }
        }
        $bar->advance();

        // 2. Create missing cabors
        $createdCabors = [];
        foreach ($newCabors as $nc) {
            $bar->setMessage("Cek cabor {$nc['nama']}");
            $exists = Cabor::where('tipe', 'olahraga_prestasi')->whereRaw('LOWER(nama) = ?', [strtolower($nc['nama'])])->exists();
            if (! $exists) {
                $createdCabors[] = $nc['nama'];
                if ($this->execute) {
                    Cabor::create([
                        'nama'          => $nc['nama'],
                        'tipe'          => 'olahraga_prestasi',
                        'nama_pengprov' => $nc['nama_pengprov'],
                        'keterangan'    => $nc['keterangan'],
                    ]);
                }
            }
            $bar->advance();
        }

        if ($this->execute) {
            $this->refreshCaborIndex();
        }

        // 3. Sync Event 25 + 3 Event baru
        $eventDefs = [
            [
                'id'              => self::POPDA_EVENT_ID,
                'nama'            => 'Pekan Olahraga Pelajar Daerah (POPDA) JATIM XV 2026',
                'tahun'           => 2026,
                'tanggal_mulai'   => '2026-11-06',
                'tanggal_selesai' => '2026-12-11',
                'lokasi_kegiatan' => 'KAB. NGAWI dan KOTA SURABAYA',
                'disabilitas'     => false,
                'sport_names'     => $popdaSportNames,
            ],
            [
                'id'              => null,
                'nama'            => 'Pekan Paralimpik Pelajar Daerah (PEPARPEDA) JATIM III 2026',
                'tahun'           => 2026,
                'tanggal_mulai'   => '2026-11-06',
                'tanggal_selesai' => '2026-11-11',
                'lokasi_kegiatan' => 'Kab. Ngawi',
                'disabilitas'     => true,
                'sport_names'     => $peparpedaSportNames,
            ],
            [
                'id'              => null,
                'nama'            => 'Eksibisi POPDA JATIM XV 2026',
                'tahun'           => 2026,
                'tanggal_mulai'   => '2026-11-06',
                'tanggal_selesai' => '2026-11-11',
                'lokasi_kegiatan' => 'Kab. Ngawi dan Kota Surabaya',
                'disabilitas'     => false,
                'sport_names'     => $eksibisiSportNames,
            ],
            [
                'id'              => null,
                'nama'            => 'PORWAPROV JATIM II 2026',
                'tahun'           => 2026,
                'tanggal_mulai'   => '2026-11-27',
                'tanggal_selesai' => '2026-11-29',
                'lokasi_kegiatan' => 'Kota Surabaya',
                'disabilitas'     => false,
                'sport_names'     => $porwaSportNames,
            ],
        ];

        $eventSummary = [];
        foreach ($eventDefs as $ed) {
            $bar->setMessage("Sinkronisasi event {$ed['nama']}");
            $caborIds = [];
            foreach ($ed['sport_names'] as $sn) {
                $cid = $this->resolveSportToCaborId($sn);
                if ($cid !== null) {
                    $caborIds[] = $cid;
                }
            }
            $caborIds = array_values(array_unique($caborIds));

            if ($this->execute) {
                DB::transaction(function () use ($ed, $caborIds) {
                    if ($ed['id'] !== null) {
                        $ev = Event::withoutGlobalScopes()->findOrFail($ed['id']);
                        $ev->update(['tahun' => $ed['tahun']]);
                    } else {
                        $ev = Event::withoutGlobalScopes()->firstOrCreate(
                            ['nama_upper' => mb_strtoupper($ed['nama'])],
                            [
                                'nama'            => $ed['nama'],
                                'nama_upper'      => mb_strtoupper($ed['nama']),
                                'tahun'           => $ed['tahun'],
                                'jenis_id'        => self::JENIS_OLAHRAGA_PRESTASI,
                                'skala_id'        => self::SKALA_PROVINSI,
                                'jenis_event'     => 'multi event',
                                'penyelenggara'   => 'DISPORA JATIM',
                                'lokasi_kegiatan' => $ed['lokasi_kegiatan'],
                                'tanggal_mulai'   => $ed['tanggal_mulai'],
                                'tanggal_selesai' => $ed['tanggal_selesai'],
                                'status'          => 'selesai',
                                'disabilitas'     => $ed['disabilitas'],
                                'created_by'      => 1,
                                'approval_status' => 'approved',
                            ]
                        );
                    }
                    $ev->cabors()->sync($caborIds);
                });
            }

            $eventSummary[] = [
                'event' => $ed['nama'],
                'cabor_count' => count($ed['sport_names']),
                'cabors' => $ed['sport_names'],
            ];
            $bar->advance();
        }

        $bar->setMessage('Selesai');
        $bar->finish();
        $this->newLine(2);

        $this->line('  • Rename Bola Voli -> Bola Voli Indoor: ' . ($bolaVoli ? 'Ya (id=' . $bolaVoli->id . ')' : 'Sudah diganti/tidak ditemukan'));
        $this->line('  • Cabor baru yang ditambahkan (' . count($createdCabors) . '): ' . ($createdCabors ? implode(', ', $createdCabors) : 'tidak ada (sudah lengkap)'));
        foreach ($eventSummary as $es) {
            $this->line("  • {$es['event']}: {$es['cabor_count']} cabor");
        }

        if ($this->execute) {
            LogSistem::catat('IMPORT', 'MasterEvent2026', 'Sinkronisasi cabor & 4 event POPDA/PEPARPEDA/Eksibisi/PORWAPROV 2026');
        }
    }

    private function runEventStage(string $stageName, int $sourceEventId): void
    {
        $isPorwa = $stageName === 'porwaprov';
        $sqlPath = (string) $this->option($isPorwa ? 'porwa-sql' : 'popda-sql');
        $envPath = (string) $this->option($isPorwa ? 'porwa-env' : 'popda-env');
        $encrypter = $this->makeEncrypterFromEnv($envPath);

        $targetEvent = $this->findTargetEvent($stageName);
        if (! $targetEvent && $this->execute) {
            $this->error("Event target untuk '{$stageName}' belum ada. Jalankan --event=master --execute lebih dulu.");
            return;
        }

        $this->info("[STAGE: " . strtoupper($stageName) . "] Membaca dump sumber...");

        $targets = [
            'events', 'regions', 'contingents', 'sports', 'match_numbers',
            'athletes', 'coaches', 'officials', 'athlete_match_numbers',
            'competition_entries', 'competition_entry_members',
            'competition_medal_sets', 'competition_medal_awards',
        ];
        $d = $this->parseSqlGz($sqlPath, $targets);

        if ($this->execute && $this->option('refresh-riwayat') && $targetEvent) {
            RiwayatEvent::where('event_id', $targetEvent->id)->delete();
        }

        $sourceEvent = collect($d['events'] ?? [])->firstWhere('id', (string) $sourceEventId);
        $eventEndDate = $sourceEvent['end_date'] ?? match ($stageName) {
            'porwaprov' => '2026-11-29',
            default     => '2026-11-11',
        };

        $regionCodeById = [];
        foreach ($d['regions'] ?? [] as $r) {
            $regionCodeById[$r['id']] = $r['code'];
        }

        $contingentRegionId = [];
        foreach ($d['contingents'] ?? [] as $ct) {
            $contingentRegionId[$ct['id']] = $regionCodeById[$ct['region_id']] ?? null;
        }

        $sportNameById = [];
        foreach ($d['sports'] ?? [] as $sp) {
            $sportNameById[$sp['id']] = strtoupper(trim($sp['name']));
        }

        $mnById = [];
        foreach ($d['match_numbers'] ?? [] as $mn) {
            $mnById[$mn['id']] = $mn;
        }

        // Filter hanya VERIFIED + tidak terhapus + belong to sourceEventId + tidak termasuk IGNORED_SPORTS
        $athletes = array_values(array_filter($d['athletes'] ?? [], function ($a) use ($sourceEventId, $sportNameById) {
            if (! empty($a['deleted_at']) || ($a['status'] ?? '') !== 'VERIFIED') return false;
            if ((int) $a['event_id'] !== $sourceEventId) return false;
            $spName = $sportNameById[$a['sport_id']] ?? '';
            return ! in_array($spName, self::IGNORED_SPORTS, true);
        }));

        $coaches = array_values(array_filter($d['coaches'] ?? [], function ($c) use ($sourceEventId, $sportNameById) {
            if (! empty($c['deleted_at']) || ($c['status'] ?? '') !== 'VERIFIED') return false;
            if ((int) $c['event_id'] !== $sourceEventId) return false;
            $spName = $sportNameById[$c['sport_id']] ?? '';
            return ! in_array($spName, self::IGNORED_SPORTS, true);
        }));

        $officials = array_values(array_filter($d['officials'] ?? [], function ($o) use ($sourceEventId) {
            return empty($o['deleted_at'])
                && ($o['status'] ?? '') === 'VERIFIED'
                && (int) $o['event_id'] === $sourceEventId;
        }));

        // Indeks nomor tanding per athlete
        $athMatchIds = [];
        foreach ($d['athlete_match_numbers'] ?? [] as $amn) {
            $athMatchIds[$amn['athlete_id']][] = $amn['match_number_id'];
        }

        // Hanya gunakan medal set yang PUBLISHED, tidak invalidated, dan tidak superseded
        $validMedalSets = [];
        foreach ($d['competition_medal_sets'] ?? [] as $ms) {
            if (($ms['status'] ?? '') === 'PUBLISHED'
                && empty($ms['invalidated_at'])
                && empty($ms['superseded_by'])) {
                $validMedalSets[$ms['id']] = true;
            }
        }

        // Indeks medali per (athlete_id, match_number_id) -> daftar baris (bisa >1 sub-alat/angkatan)
        $entryMembers = [];
        foreach ($d['competition_entry_members'] ?? [] as $em) {
            $entryMembers[$em['competition_entry_id']][] = $em['athlete_id'];
        }
        $medalPriority = ['GOLD' => 3, 'SILVER' => 2, 'BRONZE' => 1];
        $medalsByAthMatch = [];
        foreach ($d['competition_medal_awards'] ?? [] as $ma) {
            if (! isset($validMedalSets[$ma['medal_set_id'] ?? null])) {
                continue;
            }
            $mn = $mnById[$ma['match_number_id']] ?? null;
            $spName = $mn ? ($sportNameById[$mn['sport_id']] ?? '') : '';
            $subCat = $this->extractSubCategory($spName, $ma['notes'] ?? null);
            $newPrio = $medalPriority[strtoupper((string) ($ma['medal'] ?? ''))] ?? 0;

            foreach ($entryMembers[$ma['competition_entry_id']] ?? [] as $aid) {
                $k = $aid . '|' . $ma['match_number_id'];
                $subKey = $subCat ?? '__BASE__';
                $oldPrio = isset($medalsByAthMatch[$k][$subKey])
                    ? ($medalPriority[strtoupper((string) ($medalsByAthMatch[$k][$subKey]['award']['medal'] ?? ''))] ?? 0)
                    : -1;
                if ($newPrio > $oldPrio) {
                    $medalsByAthMatch[$k][$subKey] = [
                        'award' => $ma,
                        'sub_cat' => $subCat,
                    ];
                }
                // Pastikan match_number_id ikut terdaftar jika berasal dari entry tim
                if (! in_array($ma['match_number_id'], $athMatchIds[$aid] ?? [], true)) {
                    $athMatchIds[$aid][] = $ma['match_number_id'];
                }
            }
        }

        if ($this->execute) {
            $this->ensurePhotoArchiveExtracted($isPorwa ? 'porwaprov' : 'popda');
        }

        $totalSteps = count($athletes) + count($coaches) + count($officials);
        $bar = $this->createBar($totalSteps, strtoupper($stageName));

        $stats = [
            'orang_baru' => 0, 'orang_existing' => 0, 'foto_disalin' => 0,
            'status_baru' => 0, 'riwayat_atlet' => 0, 'riwayat_medali' => 0,
            'riwayat_pelatih' => 0, 'riwayat_official' => 0, 'nik_error' => 0,
        ];

        $coachMapByContSport = []; // contingent_id|sport_id => [orang_id, ...]

        // 1) Proses Pelatih dulu agar pelatih_id dapat dikaitkan ke riwayat atlet bila tunggal
        foreach ($coaches as $c) {
            $bar->setMessage("Pelatih: {$c['name']}");
            $caborId = $this->resolveSportToCaborId($sportNameById[$c['sport_id']] ?? '');
            $kabKotaId = $this->resolveKabKotaId($contingentRegionId[$c['contingent_id']] ?? null);
            $nik = $this->decryptNik($encrypter, $c['nik'] ?? null);
            if ($nik === null) {
                $stats['nik_error']++;
                $bar->advance();
                continue;
            }

            $orangId = $this->upsertOrang([
                'nik' => $nik,
                'nama' => $c['name'],
                'tgl_lahir' => $c['date_of_birth'] ?? null,
                'telp' => $this->cleanPhone($c['phone'] ?? null),
                'gender' => $this->mapGender($c['gender'] ?? null),
                'disabilitas' => false,
                'jenis_disabilitas' => null,
                'domisili_id' => $kabKotaId,
                'photo_path' => $c['photo_path'] ?? null,
                'archive_source' => $isPorwa ? 'porwaprov' : 'popda',
            ], $stats);

            if ($this->execute && $targetEvent && $orangId) {
                $createdStatus = OrangStatus::firstOrCreate(
                    [
                        'orang_id' => $orangId,
                        'jenis_id' => self::JENIS_OLAHRAGA_PRESTASI,
                        'peran_id' => $this->peranIndex['pelatih'] ?? 2,
                        'cabor_id' => $caborId,
                    ],
                    [
                        'skala_id' => self::SKALA_PROVINSI,
                        'id_sitenor' => $c['id_sitenor'] ?? null,
                        'is_active' => true,
                    ]
                );
                if ($createdStatus->wasRecentlyCreated) $stats['status_baru']++;
                elseif (! empty($c['id_sitenor']) && empty($createdStatus->id_sitenor)) {
                    $createdStatus->update(['id_sitenor' => $c['id_sitenor']]);
                }

                $rw = RiwayatEvent::firstOrCreate(
                    [
                        'event_id' => $targetEvent->id,
                        'orang_id' => $orangId,
                        'cabor_id' => $caborId,
                        'kategori' => 'Pelatih',
                    ],
                    [
                        'kab_kota_id' => $kabKotaId,
                        'prestasi' => 'Pelatih',
                        'medali' => '-',
                        'tanggal' => $eventEndDate,
                    ]
                );
                if ($rw->wasRecentlyCreated) $stats['riwayat_pelatih']++;
                $coachMapByContSport[$c['contingent_id'] . '|' . $c['sport_id']][] = $orangId;
            } else {
                $stats['riwayat_pelatih']++;
            }

            $bar->advance();
        }

        // 2) Proses Atlet & nomor tanding + medali
        $isPeparpeda = ($stageName === 'peparpeda');
        foreach ($athletes as $a) {
            $bar->setMessage("Atlet: {$a['name']}");
            $caborId = $this->resolveSportToCaborId($sportNameById[$a['sport_id']] ?? '');
            $kabKotaId = $this->resolveKabKotaId($contingentRegionId[$a['contingent_id']] ?? null);
            $nik = $this->decryptNik($encrypter, $a['nik'] ?? null);
            if ($nik === null) {
                $stats['nik_error']++;
                $bar->advance();
                continue;
            }

            $matchIds = array_values(array_unique($athMatchIds[$a['id']] ?? []));
            $matchNames = array_map(fn ($mid) => $mnById[$mid]['name'] ?? '', $matchIds);
            [$disabilitas, $jenisDisabilitas] = $this->resolveDisability(
                $isPeparpeda,
                $a['disability_type'] ?? 'NONE',
                $matchNames
            );

            $orangId = $this->upsertOrang([
                'nik' => $nik,
                'nama' => $a['name'],
                'tgl_lahir' => $a['date_of_birth'] ?? null,
                'telp' => $this->cleanPhone($a['phone'] ?? null),
                'alamat' => $a['ktp_address'] ?? null,
                'gender' => $this->mapGender($a['gender'] ?? null),
                'disabilitas' => $disabilitas,
                'jenis_disabilitas' => $jenisDisabilitas,
                'tinggi' => $this->cleanMetric($a['height'] ?? null),
                'berat' => $this->cleanMetric($a['weight'] ?? null),
                'gol_darah' => in_array($a['blood_type'] ?? '', ['A', 'B', 'AB', 'O'], true) ? $a['blood_type'] : null,
                'domisili_id' => $kabKotaId,
                'photo_path' => $a['photo_path'] ?? null,
                'archive_source' => $isPorwa ? 'porwaprov' : 'popda',
            ], $stats);

            $coachesForCs = $coachMapByContSport[$a['contingent_id'] . '|' . $a['sport_id']] ?? [];
            $singleCoachId = count($coachesForCs) === 1 ? $coachesForCs[0] : null;

            if ($this->execute && $targetEvent && $orangId) {
                $createdStatus = OrangStatus::firstOrCreate(
                    [
                        'orang_id' => $orangId,
                        'jenis_id' => self::JENIS_OLAHRAGA_PRESTASI,
                        'peran_id' => $this->peranIndex['atlet'] ?? 1,
                        'cabor_id' => $caborId,
                    ],
                    [
                        'skala_id' => self::SKALA_PROVINSI,
                        'is_active' => true,
                    ]
                );
                if ($createdStatus->wasRecentlyCreated) $stats['status_baru']++;

                if (empty($matchIds)) {
                    $rw = RiwayatEvent::firstOrCreate(
                        [
                            'event_id' => $targetEvent->id,
                            'orang_id' => $orangId,
                            'cabor_id' => $caborId,
                            'kategori' => 'Peserta',
                        ],
                        [
                            'pelatih_id' => $singleCoachId,
                            'kab_kota_id' => $kabKotaId,
                            'prestasi' => 'Peserta',
                            'medali' => '-',
                            'tanggal' => $eventEndDate,
                        ]
                    );
                    if ($rw->wasRecentlyCreated) $stats['riwayat_atlet']++;
                } else {
                    foreach ($matchIds as $mid) {
                        $mn = $mnById[$mid] ?? [];
                        $spName = $sportNameById[$a['sport_id']] ?? '';
                        $entries = $medalsByAthMatch[$a['id'] . '|' . $mid] ?? null;

                        if (! $entries) {
                            $kat = $this->buildKategoriName($mn, $spName, null);
                            $rw = RiwayatEvent::firstOrCreate(
                                [
                                    'event_id' => $targetEvent->id,
                                    'orang_id' => $orangId,
                                    'cabor_id' => $caborId,
                                    'kategori' => mb_substr($kat, 0, 255),
                                ],
                                [
                                    'pelatih_id' => $singleCoachId,
                                    'kab_kota_id' => $kabKotaId,
                                    'prestasi' => 'Peserta',
                                    'medali' => '-',
                                    'tanggal' => $eventEndDate,
                                    'keterangan' => null,
                                ]
                            );
                            if ($rw->wasRecentlyCreated) {
                                $stats['riwayat_atlet']++;
                            }
                        } else {
                            foreach ($entries as $entry) {
                                $kat = $this->buildKategoriName($mn, $spName, $entry['sub_cat']);
                                [$medali, $prestasi, $ket] = $this->mapMedal($entry['award'], $entry['sub_cat'] !== null);

                                $rw = RiwayatEvent::firstOrCreate(
                                    [
                                        'event_id' => $targetEvent->id,
                                        'orang_id' => $orangId,
                                        'cabor_id' => $caborId,
                                        'kategori' => mb_substr($kat, 0, 255),
                                    ],
                                    [
                                        'pelatih_id' => $singleCoachId,
                                        'kab_kota_id' => $kabKotaId,
                                        'prestasi' => $prestasi,
                                        'medali' => $medali,
                                        'tanggal' => $eventEndDate,
                                        'keterangan' => $ket,
                                    ]
                                );
                                if ($rw->wasRecentlyCreated) {
                                    $stats['riwayat_atlet']++;
                                    if ($medali !== '-') $stats['riwayat_medali']++;
                                }
                            }
                        }
                    }
                }
            } else {
                if (empty($matchIds)) {
                    $stats['riwayat_atlet']++;
                } else {
                    foreach ($matchIds as $mid) {
                        $entries = $medalsByAthMatch[$a['id'] . '|' . $mid] ?? null;
                        if (! $entries) {
                            $stats['riwayat_atlet']++;
                        } else {
                            $stats['riwayat_atlet'] += count($entries);
                            $stats['riwayat_medali'] += count($entries);
                        }
                    }
                }
            }

            $bar->advance();
        }

        // 3) Proses Official
        foreach ($officials as $o) {
            $bar->setMessage("Official: {$o['name']}");
            $kabKotaId = $this->resolveKabKotaId($contingentRegionId[$o['contingent_id']] ?? null);
            $nik = $this->decryptNik($encrypter, $o['nik'] ?? null);
            if ($nik === null) {
                $stats['nik_error']++;
                $bar->advance();
                continue;
            }

            $orangId = $this->upsertOrang([
                'nik' => $nik,
                'nama' => $o['name'],
                'tgl_lahir' => $o['date_of_birth'] ?? null,
                'telp' => $this->cleanPhone($o['phone'] ?? null),
                'gender' => $this->mapGender($o['gender'] ?? null),
                'disabilitas' => false,
                'jenis_disabilitas' => null,
                'domisili_id' => $kabKotaId,
                'photo_path' => $o['photo_path'] ?? null,
                'archive_source' => $isPorwa ? 'porwaprov' : 'popda',
            ], $stats);

            if ($this->execute && $targetEvent && $orangId) {
                $createdStatus = OrangStatus::firstOrCreate(
                    [
                        'orang_id' => $orangId,
                        'jenis_id' => self::JENIS_OLAHRAGA_PRESTASI,
                        'peran_id' => $this->peranIndex['official'] ?? 5,
                        'cabor_id' => null,
                    ],
                    [
                        'skala_id' => self::SKALA_PROVINSI,
                        'is_active' => true,
                    ]
                );
                if ($createdStatus->wasRecentlyCreated) $stats['status_baru']++;

                $posisi = trim((string) ($o['position'] ?? ''));
                $rw = RiwayatEvent::firstOrCreate(
                    [
                        'event_id' => $targetEvent->id,
                        'orang_id' => $orangId,
                        'cabor_id' => null,
                        'kategori' => 'Official',
                    ],
                    [
                        'kab_kota_id' => $kabKotaId,
                        'prestasi' => mb_substr($posisi !== '' ? $posisi : 'Official', 0, 255),
                        'medali' => '-',
                        'tanggal' => $eventEndDate,
                    ]
                );
                if ($rw->wasRecentlyCreated) $stats['riwayat_official']++;
            } else {
                $stats['riwayat_official']++;
            }

            $bar->advance();
        }

        $bar->setMessage('Selesai');
        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Orang baru dibuat', $stats['orang_baru']],
                ['Orang cocok NIK existing (tidak duplikat)', $stats['orang_existing']],
                ['Pas foto disalin', $stats['foto_disalin']],
                ['Status orang baru ditambahkan', $stats['status_baru']],
                ['Riwayat atlet (per nomor tanding)', $stats['riwayat_atlet']],
                ['  └─ Peraih medali (emas/perak/perunggu)', $stats['riwayat_medali']],
                ['Riwayat pelatih', $stats['riwayat_pelatih']],
                ['Riwayat official', $stats['riwayat_official']],
                ['NIK gagal/kosong dilewati', $stats['nik_error']],
            ]
        );

        if ($this->execute && $targetEvent) {
            $msg = "Import {$stageName} ({$targetEvent->nama}): {$stats['orang_baru']} orang baru, "
                . "{$stats['orang_existing']} existing, {$stats['riwayat_atlet']} riwayat atlet, "
                . "{$stats['riwayat_pelatih']} pelatih, {$stats['riwayat_official']} official.";
            LogSistem::catat('IMPORT', 'Event2026', $msg);
            Notification::send(User::role('SuperAdmin')->get(), new MassDataChangeNotification($msg));
        }
    }

    private function runVenuesStage(): void
    {
        $this->info('[STAGE: VENUES] Mengimpor venue non-rumah-makan ke Prasarana (Olahraga Prestasi)...');

        $popda = $this->parseSqlGz((string) $this->option('popda-sql'), ['venues', 'venue_sports', 'sports']);
        $porwa = $this->parseSqlGz((string) $this->option('porwa-sql'), ['venues', 'venue_sports', 'sports']);

        $candidates = [];
        foreach ([$popda, $porwa] as $src) {
            $spMap = [];
            foreach ($src['sports'] ?? [] as $sp) $spMap[$sp['id']] = strtoupper(trim($sp['name']));
            $vsMap = [];
            foreach ($src['venue_sports'] ?? [] as $vs) {
                $spName = $spMap[$vs['sport_id']] ?? '';
                if ($spName !== '' && ! in_array($spName, self::IGNORED_SPORTS, true)) {
                    $cid = $this->resolveSportToCaborId($spName);
                    if ($cid !== null) $vsMap[$vs['venue_id']][] = $cid;
                }
            }
            foreach ($src['venues'] ?? [] as $v) {
                if (! empty($v['deleted_at'])) continue;
                $name = trim((string) ($v['name'] ?? ''));
                // Saring rumah makan
                if (preg_match('/\b(rm|rumah\s+makan)\b/i', $name)) continue;
                $v['_cabor_ids'] = array_values(array_unique($vsMap[$v['id']] ?? []));
                $candidates[] = $v;
            }
        }

        $bar = $this->createBar(count($candidates), 'VENUES');
        $baru = 0; $digabung = 0;

        // Index prasarana existing + alias kembar
        $existingByNorm = [];
        foreach (Prasarana::withoutGlobalScopes()->get() as $ep) {
            $existingByNorm[$this->normalizeVenueKey($ep->nama)] = $ep;
        }

        foreach ($candidates as $v) {
            $bar->setMessage("Venue: {$v['name']}");
            $normKey = $this->normalizeVenueKey($v['name']);
            $lokasiId = $this->inferKabKotaFromAddress(($v['name'] ?? '') . ' ' . ($v['address'] ?? ''));

            // Mapping alias venue kembar ke record tunggal
            $canonicalKey = match (true) {
                str_contains($normKey, 'oentoengpoedjadiunesa') => 'oentoengpoedjadiunesa',
                str_contains($normKey, 'kolamrenangdisporajatim') || str_contains($normKey, 'sportifpoolarenadisporajatim') => 'kolamdisporajatim',
                str_contains($normKey, 'stadionketonggo') => 'stadionketonggo',
                default => $normKey,
            };

            $matched = $existingByNorm[$canonicalKey] ?? $existingByNorm[$normKey] ?? null;

            if ($matched) {
                $digabung++;
                if ($this->execute && ! empty($v['_cabor_ids'])) {
                    $matched->cabors()->syncWithoutDetaching($v['_cabor_ids']);
                }
            } else {
                $baru++;
                if ($this->execute) {
                    $lat = is_numeric($v['latitude'] ?? null) && abs((float) $v['latitude']) <= 90 ? (float) $v['latitude'] : null;
                    $lng = is_numeric($v['longitude'] ?? null) && abs((float) $v['longitude']) <= 180 ? (float) $v['longitude'] : null;
                    $ketParts = array_filter([
                        trim((string) ($v['description'] ?? '')),
                        ! empty($v['maps_url']) ? 'Maps: ' . trim((string) $v['maps_url']) : null,
                    ]);
                    $pras = Prasarana::create([
                        'jenis_id'        => self::JENIS_OLAHRAGA_PRESTASI,
                        'lokasi_id'       => $lokasiId,
                        'nama'            => mb_substr(trim((string) $v['name']), 0, 255),
                        'standar'         => 'Belum di Standarisasi',
                        'latitude'        => $lat,
                        'longitude'       => $lng,
                        'narahubung'      => ! empty($v['pic_name']) ? mb_substr(trim((string) $v['pic_name']), 0, 255) : null,
                        'telp_narahubung' => $this->cleanPhone($v['pic_phone'] ?? null),
                        'alamat'          => $v['address'] ?? null,
                        'kapasitas'       => is_numeric($v['capacity'] ?? null) ? (int) $v['capacity'] : null,
                        'keterangan'      => $ketParts ? implode("\n", $ketParts) : null,
                    ]);
                    if (! empty($v['_cabor_ids'])) {
                        $pras->cabors()->syncWithoutDetaching($v['_cabor_ids']);
                    }
                    $existingByNorm[$canonicalKey] = $pras;
                    $existingByNorm[$normKey] = $pras;
                } else {
                    // Track di dry-run agar kembar antar POPDA-PORWAPROV tetap terhitung 1
                    $existingByNorm[$canonicalKey] = true;
                    $existingByNorm[$normKey] = true;
                }
            }

            $bar->advance();
        }

        $bar->setMessage('Selesai');
        $bar->finish();
        $this->newLine(2);
        $this->line("  • Prasarana baru: {$baru} | Digabung dengan existing/kembar: {$digabung}");

        if ($this->execute) {
            LogSistem::catat('IMPORT', 'Prasarana', "Import venue POPDA/PORWAPROV 2026: {$baru} baru, {$digabung} digabung");
        }
    }

    private function upsertOrang(array $data, array &$stats): ?int
    {
        $hash = hash('sha256', $data['nik']);
        if (isset($this->nikHashIndex[$hash])) {
            $stats['orang_existing']++;
            $orangId = $this->nikHashIndex[$hash];
            if ($this->execute) {
                $existing = Orang::withoutGlobalScopes()->withTrashed()->find($orangId);
                if ($existing) {
                    $dirty = [];
                    if ($data['disabilitas'] && ! $existing->disabilitas) {
                        $dirty['disabilitas'] = true;
                    }
                    if (! empty($data['jenis_disabilitas']) && empty($existing->jenis_disabilitas)) {
                        $dirty['jenis_disabilitas'] = $data['jenis_disabilitas'];
                    }
                    if (empty($existing->foto) && ! empty($data['photo_path'])) {
                        $copied = $this->copyPhotoToPublicStorage($data['archive_source'], $data['photo_path']);
                        if ($copied !== null) {
                            $dirty['foto'] = $copied;
                            $stats['foto_disalin']++;
                        }
                    }
                    if ($dirty !== []) {
                        $existing->update($dirty);
                    }
                }
            }
            return $orangId;
        }

        $stats['orang_baru']++;
        if (! $this->execute) {
            // Simpan placeholder unik pada dry-run agar irisan lintas peran/event terhitung akurat
            $this->nikHashIndex[$hash] = -1 * count($this->nikHashIndex) - 1;
            if (! empty($data['photo_path'])) $stats['foto_disalin']++;
            return $this->nikHashIndex[$hash];
        }

        $fotoRel = null;
        if (! empty($data['photo_path'])) {
            $fotoRel = $this->copyPhotoToPublicStorage($data['archive_source'], $data['photo_path']);
            if ($fotoRel !== null) $stats['foto_disalin']++;
        }

        $orang = Orang::create([
            'nik'               => $data['nik'],
            'nama'              => mb_substr(trim((string) $data['nama']), 0, 255),
            'tgl_lahir'         => $data['tgl_lahir'] ?: null,
            'telp'              => $data['telp'],
            'alamat'            => $data['alamat'] ?? null,
            'gender'            => $data['gender'],
            'disabilitas'       => (bool) $data['disabilitas'],
            'jenis_disabilitas' => $data['jenis_disabilitas'],
            'foto'              => $fotoRel,
            'tinggi'            => $data['tinggi'] ?? null,
            'berat'             => $data['berat'] ?? null,
            'gol_darah'         => $data['gol_darah'] ?? null,
            'domisili_id'       => $data['domisili_id'],
            'is_active'         => true,
        ]);

        $this->nikHashIndex[$hash] = $orang->id;
        return $orang->id;
    }

    private function findTargetEvent(string $stageName): ?Event
    {
        return match ($stageName) {
            'popda'     => Event::withoutGlobalScopes()->find(self::POPDA_EVENT_ID),
            'peparpeda' => Event::withoutGlobalScopes()->where('nama_upper', 'PEKAN PARALIMPIK PELAJAR DAERAH (PEPARPEDA) JATIM III 2026')->first(),
            'eksibisi'  => Event::withoutGlobalScopes()->where('nama_upper', 'EKSIBISI POPDA JATIM XV 2026')->first(),
            'porwaprov' => Event::withoutGlobalScopes()->where('nama_upper', 'PORWAPROV JATIM II 2026')->first(),
            default     => null,
        };
    }

    private function extractVerifiedEventSportNames(array $parsed, int $sourceEventId): array
    {
        $spMap = [];
        foreach ($parsed['sports'] ?? [] as $sp) $spMap[$sp['id']] = strtoupper(trim($sp['name']));
        $used = [];
        foreach ($parsed['athletes'] ?? [] as $a) {
            if (! empty($a['deleted_at']) || ($a['status'] ?? '') !== 'VERIFIED') continue;
            if ((int) $a['event_id'] !== $sourceEventId) continue;
            $raw = $spMap[$a['sport_id']] ?? '';
            if ($raw === '' || in_array($raw, self::IGNORED_SPORTS, true)) continue;
            $used[self::SPORT_NAME_MAP[$raw] ?? $raw] = true;
        }
        $list = array_keys($used);
        sort($list);
        return $list;
    }

    private function resolveSportToCaborId(string $sourceName): ?int
    {
        $upper = strtoupper(trim($sourceName));
        if ($upper === '' || in_array($upper, self::IGNORED_SPORTS, true)) return null;
        $mapped = self::SPORT_NAME_MAP[$upper] ?? $sourceName;
        return $this->caborIndex[strtolower(trim($mapped))] ?? null;
    }

    private function resolveKabKotaId(?string $regionCode): ?int
    {
        if (! $regionCode) return null;
        return $this->kabKotaByCode[$regionCode] ?? null;
    }

    private function resolveDisability(bool $isPeparpeda, string $sourceType, array $matchNames): array
    {
        $mapped = match (strtoupper($sourceType)) {
            'PHYSICAL'     => 'fisik',
            'INTELLECTUAL' => 'intelektual',
            'VISUAL'       => 'sensorik_netra',
            'HEARING'      => 'sensorik_rungu',
            'MENTAL'       => 'mental',
            default        => null,
        };

        if (! $isPeparpeda) {
            return [$mapped !== null, $mapped];
        }

        if ($mapped !== null) {
            return [true, $mapped];
        }

        foreach ($matchNames as $name) {
            $u = strtoupper($name);
            if (preg_match('/(T-F\s*20|TF\s*20|T20|F20|TT11|TUNA GRAHITA|^DI\s)/', $u)) return [true, 'intelektual'];
            if (preg_match('/(T\+54|T\/F\s*\+54|RUNGU|^DR\s)/', $u)) return [true, 'sensorik_rungu'];
            if (preg_match('/(T\s*11-13|F\s*11-13|NETRA|^DN\s)/', $u)) return [true, 'sensorik_netra'];
            if (preg_match('/(F\s*40|F\s*42|F\s*45|T\s*35|T\s*42|T\s*45|LOWER|UPPER|TT6-TT10|^DD\s)/', $u)) return [true, 'fisik'];
        }

        return [true, null];
    }

    private function extractSubCategory(string $sportNameUpper, ?string $notes): ?string
    {
        $clean = strtoupper(trim((string) $notes));
        if ($clean === '') {
            return null;
        }

        if ($sportNameUpper === 'SENAM') {
            return $clean;
        }

        if ($sportNameUpper === 'ANGKAT BESI') {
            return match ($clean) {
                'SNACTH', 'SNATCH' => 'SNATCH',
                'CLEAN & JERK'     => 'CLEAN & JERK',
                'TOTAL'            => 'TOTAL',
                default            => $clean,
            };
        }

        return null;
    }

    private function buildKategoriName(array $mn, string $sportNameUpper, ?string $subCategory): string
    {
        $name = trim((string) ($mn['name'] ?? 'Peserta'));
        $gender = strtoupper(trim((string) ($mn['gender'] ?? '')));
        $code = strtoupper(trim((string) ($mn['code'] ?? '')));

        if ($gender === 'MALE' && ! preg_match('/\b(putra|pa|mix|campuran)\b/i', $name)) {
            $name .= ' PUTRA';
        } elseif ($gender === 'FEMALE' && ! preg_match('/\b(putri|pi|mix|campuran)\b/i', $name)) {
            $name .= ' PUTRI';
        }

        if ($sportNameUpper === 'SENAM') {
            if (str_starts_with($code, 'SN-AK')) {
                $name .= ' (Artistik)';
            } elseif (str_starts_with($code, 'SN-RG')) {
                $name .= ' (Ritmik)';
            }
        }

        if ($subCategory !== null && $subCategory !== '') {
            $name .= ' - ' . $subCategory;
        }

        return $name;
    }

    private function mapMedal(?array $award, bool $subCatInKategori = false): array
    {
        if (! $award) return ['-', 'Peserta', null];
        $medali = match (strtoupper((string) ($award['medal'] ?? ''))) {
            'GOLD'   => 'emas',
            'SILVER' => 'perak',
            'BRONZE' => 'perunggu',
            default  => '-',
        };
        $prestasi = match ($medali) {
            'emas'     => 'Juara 1',
            'perak'    => 'Juara 2',
            'perunggu' => 'Juara 3',
            default    => 'Peserta',
        };
        $notes = array_filter([
            ! empty($award['score']) ? 'Skor: ' . trim((string) $award['score']) : null,
            (! $subCatInKategori && ! empty($award['notes'])) ? trim((string) $award['notes']) : null,
        ]);
        return [$medali, $prestasi, $notes ? implode(' | ', $notes) : null];
    }

    private function mapGender(?string $g): ?string
    {
        return match (strtoupper((string) $g)) {
            'MALE', 'L'   => 'L',
            'FEMALE', 'P' => 'P',
            default       => null,
        };
    }

    private function cleanPhone(?string $phone): ?string
    {
        $clean = trim((string) $phone);
        if ($clean === '') return null;
        return mb_substr($clean, 0, 20);
    }

    private function cleanMetric($val): ?float
    {
        if (! is_numeric($val)) return null;
        $num = (float) $val;
        return ($num > 0 && $num <= 300) ? round($num, 2) : null;
    }

    private function normalizeNik(?string $nik): ?string
    {
        if ($nik === null || $nik === '') return null;
        $digits = preg_replace('/\D/', '', (string) $nik);
        return $digits !== '' ? $digits : null;
    }

    private function normalizeVenueKey(string $name): string
    {
        $lower = strtolower($name);
        $lower = str_replace(['kabupaten ', 'kab. ', 'kota '], '', $lower);
        return preg_replace('/[^a-z0-9]/', '', $lower);
    }

    private function inferKabKotaFromAddress(string $text): ?int
    {
        $map = [
            'surabaya'  => '3578',
            'kota madiun' => '3577',
            'magetan'   => '3520',
            'ngawi'     => '3521',
            'malang'    => '3507',
        ];
        $lower = strtolower($text);
        foreach ($map as $kw => $code) {
            if (str_contains($lower, $kw)) {
                return $this->kabKotaByCode[$code] ?? null;
            }
        }
        return null;
    }

    private function makeEncrypterFromEnv(string $envPath): Encrypter
    {
        if (! is_file($envPath)) {
            throw new \RuntimeException("File env sumber tidak ditemukan: {$envPath}");
        }
        $txt = file_get_contents($envPath);
        if (! preg_match('/^APP_KEY=(.+)$/m', (string) $txt, $m)) {
            throw new \RuntimeException("APP_KEY tidak ditemukan pada {$envPath}");
        }
        $k = trim($m[1], " \t\r\n\"'");
        $keyBytes = str_starts_with($k, 'base64:') ? base64_decode(substr($k, 7)) : $k;
        return new Encrypter($keyBytes, 'AES-256-CBC');
    }

    private function decryptNik(Encrypter $enc, ?string $cipher): ?string
    {
        if (! $cipher) return null;
        try {
            $plain = $enc->decryptString($cipher);
            return $this->normalizeNik($plain);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function ensurePhotoArchiveExtracted(string $source): void
    {
        if ($source === 'popda' && $this->popdaPhotoExtractDir === null) {
            $dir = storage_path('app/tmp_import_photos_popda');
            if (! is_dir($dir)) mkdir($dir, 0777, true);
            $tar = (string) $this->option('popda-photos');
            if (is_file($tar)) {
                $cmd = sprintf('tar -xf %s -C %s', escapeshellarg($tar), escapeshellarg($dir));
                exec($cmd);
            }
            $this->popdaPhotoExtractDir = $dir;
        } elseif ($source === 'porwaprov' && $this->porwaPhotoExtractDir === null) {
            $dir = storage_path('app/tmp_import_photos_porwa');
            if (! is_dir($dir)) mkdir($dir, 0777, true);
            $tarGz = (string) $this->option('porwa-storage');
            if (is_file($tarGz)) {
                $cmd = sprintf('tar -xzf %s -C %s storage/app/private/photos', escapeshellarg($tarGz), escapeshellarg($dir));
                exec($cmd);
            }
            $this->porwaPhotoExtractDir = $dir;
        }
    }

    private function copyPhotoToPublicStorage(string $source, string $photoPath): ?string
    {
        $rel = ltrim(str_replace('\\', '/', $photoPath), '/');
        $srcFile = $source === 'porwaprov'
            ? $this->porwaPhotoExtractDir . '/storage/app/private/' . $rel
            : $this->popdaPhotoExtractDir . '/' . $rel;

        if (! is_file($srcFile)) return null;

        $ext = strtolower(pathinfo($srcFile, PATHINFO_EXTENSION) ?: 'jpg');
        $destRel = 'orang/' . Str::uuid() . '.' . $ext;
        Storage::disk('public')->put($destRel, file_get_contents($srcFile));

        return $destRel;
    }

    private function cleanupTempDirs(): void
    {
        foreach ([$this->popdaPhotoExtractDir, $this->porwaPhotoExtractDir] as $dir) {
            if ($dir && is_dir($dir)) {
                $cmd = PHP_OS_FAMILY === 'Windows'
                    ? sprintf('rmdir /s /q %s', escapeshellarg(str_replace('/', '\\', $dir)))
                    : sprintf('rm -rf %s', escapeshellarg($dir));
                @exec($cmd);
            }
        }
    }

    private function parseSqlGz(string $path, array $targets): array
    {
        $fh = gzopen($path, 'rb');
        if (! $fh) {
            throw new \RuntimeException("Tidak dapat membuka file SQL: {$path}");
        }
        $data = []; $cols = []; $cur = null;
        while (! gzeof($fh)) {
            $line = gzgets($fh, 4 * 1024 * 1024);
            if ($line === false) break;
            if (preg_match('/^CREATE TABLE `([^`]+)`/', $line, $m)) {
                $cur = in_array($m[1], $targets, true) ? $m[1] : null;
                if ($cur) $cols[$cur] = [];
            } elseif ($cur && preg_match('/^\s+`([^`]+)`\s+/', $line, $m)) {
                $cols[$cur][] = $m[1];
            } elseif ($cur && str_starts_with($line, ')')) {
                $cur = null;
            } elseif (preg_match('/^INSERT INTO `([^`]+)`(?:\s*\(([^)]+)\))?\s+VALUES\s*(.+);\s*$/i', $line, $m)) {
                $t = $m[1];
                if (! in_array($t, $targets, true)) continue;
                $colNames = ! empty($m[2]) ? array_map(fn ($c) => trim($c, " `"), explode(',', $m[2])) : ($cols[$t] ?? []);
                $raw = $m[3]; $len = strlen($raw); $i = 0;
                while ($i < $len) {
                    while ($i < $len && $raw[$i] !== '(') $i++;
                    if ($i >= $len) break;
                    $i++; $row = []; $val = ''; $inStr = false; $isRaw = true;
                    while ($i < $len) {
                        $ch = $raw[$i];
                        if ($inStr) {
                            if ($ch === '\\' && $i + 1 < $len) {
                                $next = $raw[$i + 1];
                                $val .= match ($next) { 'n' => "\n", 'r' => "\r", 't' => "\t", default => $next };
                                $i += 2; continue;
                            }
                            if ($ch === "'") {
                                if ($i + 1 < $len && $raw[$i + 1] === "'") { $val .= "'"; $i += 2; continue; }
                                $inStr = false; $i++; continue;
                            }
                            $val .= $ch; $i++;
                        } else {
                            if ($ch === "'") { $inStr = true; $isRaw = false; $i++; continue; }
                            if ($ch === ',' || $ch === ')') {
                                $row[] = $isRaw ? (trim($val) === 'NULL' ? null : trim($val)) : $val;
                                $val = ''; $isRaw = true; $i++;
                                if ($ch === ')') break;
                                continue;
                            }
                            $val .= $ch; $i++;
                        }
                    }
                    if (count($colNames) === count($row)) $data[$t][] = array_combine($colNames, $row);
                }
            }
        }
        gzclose($fh);
        return $data;
    }
}
