<?php

/*
|--------------------------------------------------------------------------
| Domain publik SPORTIF
|--------------------------------------------------------------------------
|
| Static definition of the seven public domain groups shown in the navbar.
| This is configuration only — no table, model or migration is involved.
|
| Keys per domain:
|   nama       display title, used in the navbar and page heading
|   ringkas    short label for tight spaces
|   ikon       Bootstrap Icons class
|   aksen      icon colour + icon background (contrast verified, see plan 5.2)
|   jenis      matching row in the `jenis` table by name, or null when the
|              system has no domain record for it yet
|   pengantar  one paragraph of neutral copy
|   dasar      policy reference chip; null until the user confirms it (D-1/D-2)
|   submenu    entries whose destination page already exists. Entries are only
|              rendered when their destination works AND holds data.
|
| Submenu entry shape:
|   label   menu text
|   tujuan  orang | organisasi | prasarana | agenda | cabor
|   peran   peran name in the `peran` table (only for tujuan = orang)
|
*/

return [

    'kepemudaan' => [
        'nama'      => 'Kepemudaan',
        'ringkas'   => 'Kepemudaan',
        'ikon'      => 'bi-people-fill',
        'aksen'     => ['ikon' => '#8A5300', 'latar' => '#FDF0DC'],
        'jenis'     => 'Kepemudaan',
        'pengantar' => 'Pendataan pemuda, organisasi kepemudaan, dan kegiatan kepemudaan di Provinsi Jawa Timur.',
        'dasar'     => null,
        'submenu'   => [
            ['label' => 'Insan Kepemudaan',      'tujuan' => 'orang'],
            ['label' => 'Organisasi Kepemudaan', 'tujuan' => 'organisasi'],
            ['label' => 'Agenda Kegiatan',       'tujuan' => 'agenda'],
        ],
    ],

    'olahraga-prestasi' => [
        'nama'      => 'Olahraga Prestasi',
        'ringkas'   => 'Olahraga Prestasi',
        'ikon'      => 'bi-trophy-fill',
        'aksen'     => ['ikon' => '#0E6C77', 'latar' => '#DDF5F6'],
        'jenis'     => 'Olahraga Prestasi',
        'cabor_tipe'=> 'olahraga_prestasi',
        'pengantar' => 'Pembinaan dan pengembangan olahragawan secara terencana, sistematis, berjenjang, dan berkelanjutan melalui kompetisi untuk mencapai prestasi.',
        'dasar'     => null,
        'submenu'   => [
            ['label' => 'Atlet',                  'tujuan' => 'orang', 'peran' => 'Atlet'],
            ['label' => 'Pelatih',                'tujuan' => 'orang', 'peran' => 'Pelatih'],
            ['label' => 'Wasit/Juri',             'tujuan' => 'orang', 'peran' => 'Wasit/Juri'],
            ['label' => 'Instruktur',             'tujuan' => 'orang', 'peran' => 'Instruktur'],
            ['label' => 'Induk Organisasi Cabor', 'tujuan' => 'organisasi'],
            ['label' => 'Prasarana Olahraga',     'tujuan' => 'prasarana'],
            ['label' => 'Cabang Olahraga',        'tujuan' => 'cabor'],
            ['label' => 'Kejuaraan & Pekan Olahraga', 'tujuan' => 'agenda'],
        ],
    ],

    'olahraga-pendidikan' => [
        'nama'      => 'Olahraga Pendidikan',
        'ringkas'   => 'Olahraga Pendidikan',
        'ikon'      => 'bi-mortarboard-fill',
        'aksen'     => ['ikon' => '#2F4A9B', 'latar' => '#E7EAF9'],
        'jenis'     => null,
        'pengantar' => 'Keolahragaan pada satuan pendidikan, termasuk pembinaan olahragawan pelajar dan mahasiswa.',
        'dasar'     => null,
        'submenu'   => [],
    ],

    'olahraga-masyarakat' => [
        'nama'      => 'Olahraga Masyarakat',
        'ringkas'   => 'Olahraga Masyarakat',
        'ikon'      => 'bi-people',
        'aksen'     => ['ikon' => '#1F6B45', 'latar' => '#E3F3EA'],
        'jenis'     => 'Olahraga Masyarakat',
        'cabor_tipe'=> 'olahraga_masyarakat',
        'pengantar' => 'Olahraga yang tumbuh dan berkembang di masyarakat sesuai kondisi dan nilai budaya setempat.',
        'dasar'     => null,
        'submenu'   => [
            ['label' => 'Insan Olahraga Masyarakat', 'tujuan' => 'orang'],
            ['label' => 'Komunitas & Organisasi',    'tujuan' => 'organisasi'],
            ['label' => 'Cabang Olahraga Masyarakat', 'tujuan' => 'cabor'],
        ],
    ],

    'olahraga-disabilitas' => [
        'nama'      => 'Olahraga Disabilitas',
        'ringkas'   => 'Olahraga Disabilitas',
        'ikon'      => 'bi-universal-access-circle',
        'aksen'     => ['ikon' => '#6B3FA0', 'latar' => '#EEE8F8'],
        'jenis'     => null,
        'pengantar' => 'Pembinaan olahragawan penyandang disabilitas beserta prasarana yang aksesibel.',
        'dasar'     => null,
        'submenu'   => [],
    ],

    'industri-olahraga' => [
        'nama'      => 'Industri Olahraga',
        'ringkas'   => 'Industri Olahraga',
        'ikon'      => 'bi-briefcase-fill',
        'aksen'     => ['ikon' => '#7A4A22', 'latar' => '#F6EAE0'],
        'jenis'     => null,
        'pengantar' => 'Kegiatan ekonomi di bidang keolahragaan, termasuk sarana, jasa, dan penyelenggaraan kegiatan.',
        'dasar'     => null,
        'submenu'   => [],
    ],

    'kepramukaan' => [
        'nama'      => 'Kepramukaan',
        'ringkas'   => 'Kepramukaan',
        'ikon'      => 'bi-compass-fill',
        'aksen'     => ['ikon' => '#5C4326', 'latar' => '#F1EBE0'],
        'jenis'     => 'Kepramukaan',
        'pengantar' => 'Pendataan anggota, pembina, kwartir, dan kegiatan gerakan pramuka di Provinsi Jawa Timur.',
        'dasar'     => null,
        'submenu'   => [
            ['label' => 'Anggota & Pembina',    'tujuan' => 'orang'],
            ['label' => 'Kwartir & Satuan',     'tujuan' => 'organisasi'],
            ['label' => 'Agenda Kepramukaan',   'tujuan' => 'agenda'],
        ],
    ],

];
