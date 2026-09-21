@php
    $hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
              'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $kini  = now();
    $tanggal = $hari[(int) $kini->format('w')] . ', ' . $kini->format('j') . ' '
             . $bulan[(int) $kini->format('n')] . ' ' . $kini->format('Y');
@endphp

<div class="bar-informasi">
    <div class="wadah">
        <span>{{ $tanggal }}</span>
        <span class="bar-informasi__tengah">Portal Data Kepemudaan dan Keolahragaan Jawa Timur</span>
        <a href="https://dispora.jatimprov.go.id" target="_blank" rel="noopener noreferrer">
            dispora.jatimprov.go.id <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
        </a>
    </div>
</div>
