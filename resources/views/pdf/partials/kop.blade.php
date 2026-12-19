{{--
    Kop surat PDF (dompdf). Variabel: $company (Company|null), $subtitle (string|null).
    CSS kelas .kop / .kop-logo / .kop-nama / .kop-unit didefinisikan di view pemanggil.
--}}
@php
    $kopLogoPath = \App\Support\Branding::pdfLogoPath();
    $kopLogo = is_file($kopLogoPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($kopLogoPath)) : null;
@endphp
<table class="kop">
    <tr>
        @if ($kopLogo)
            <td class="kop-logo"><img src="{{ $kopLogo }}" alt=""></td>
        @endif
        <td>
            <div class="kop-nama">{{ $company?->name }}</div>
            @if (filled($subtitle ?? null))
                <div class="kop-unit">{{ $subtitle }}</div>
            @endif
        </td>
    </tr>
</table>
