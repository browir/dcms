{{--
    Kop surat PDF (dompdf). Variabel: $company (Company|null), $subtitle (string|null).
    CSS kelas .kop / .kop-logo / .kop-nama / .kop-unit didefinisikan di view pemanggil.
--}}
@php
    // Versi kecil logo: logo asli ribuan piksel membuat dompdf kehabisan memori.
    $kopLogo = \App\Support\Branding::pdfLogoDataUri();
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
