@props(['domain', 'status' => 'kosong'])

@php
    $label = app(\App\Services\PublicDomainService::class)->labelStatus($status);
@endphp

<a href="{{ $domain['url'] }}" {{ $attributes->merge(['class' => 'kartu-domain']) }}>
    <span class="kartu-domain__ikon"
          style="background: {{ $domain['aksen']['latar'] }}; color: {{ $domain['aksen']['ikon'] }};">
        <i class="{{ 'bi ' . $domain['ikon'] }}" aria-hidden="true"></i>
    </span>
    <span class="kartu-domain__nama">{{ $domain['nama'] }}</span>
    <span class="kartu-domain__ringkas">{{ $domain['pengantar'] }}</span>
    <span class="chip {{ $label['kelas'] }}">{{ $label['teks'] }}</span>
</a>
