{{--
    Kop surat PDF (dompdf). Variabel: $company (Company|null), $subtitle (string|null).
    CSS kelas .kop / .kop-logo / .kop-nama / .kop-unit didefinisikan di view pemanggil.

    RSU Syifa Medika Banjarbaru memakai kop resmi dari template Word-nya (gambar kop penuh +
    latar watermark/gelombang), sama seperti surat dokumen RSU. Perusahaan lain memakai logo
    grup + nama perusahaan.
--}}
@php
    $rsuKop = null;
    $rsuBg = null;

    if ($company?->usesRsuLetterhead()) {
        // Utamakan JPEG: dompdf menyisipkan JPEG apa adanya, sedangkan PNG besar
        // (apalagi beralpha) di-decode ke memori dan bisa menghabiskan memory_limit.
        $pick = fn (array $paths) => collect($paths)->map(fn ($p) => public_path($p))->first(fn ($p) => is_file($p));
        $toUri = fn (?string $p) => $p
            ? 'data:'.(preg_match('/\.jpe?g$/i', $p) ? 'image/jpeg' : 'image/png').';base64,'.base64_encode((string) file_get_contents($p))
            : null;

        $rsuKop = $toUri($pick(['images/kop-rsusm.jpg', 'images/kop-rsusm.png']));
        $rsuBg = $toUri($pick(['images/letter-bg.jpg']));
    }

    // Versi kecil logo: logo asli ribuan piksel membuat dompdf kehabisan memori.
    $kopLogo = $rsuKop ? null : \App\Support\Branding::pdfLogoDataUri();
@endphp
@if ($rsuKop)
    @if ($rsuBg)
        {{-- Latar watermark palang medis + gelombang footer, di belakang isi setiap halaman --}}
        <div style="position: fixed; top: 60px; left: -56px; right: -56px; bottom: -60px; z-index: -1;">
            <img src="{{ $rsuBg }}" alt="" style="width: 100%; height: 100%;">
        </div>
    @endif
    <div style="margin: -10px -20px 18px; text-align: center;">
        <img src="{{ $rsuKop }}" alt="Kop Surat {{ $company->name }}" style="width: 100%;">
    </div>
@else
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
@endif
