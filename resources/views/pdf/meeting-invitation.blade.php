@php
    /** @var \App\Models\Meeting $meeting */
    $start = $meeting->date_time?->copy()->locale('id');
    $end = $meeting->end_time?->copy()->locale('id');
    $tanggalSurat = ($meeting->created_at ?? now())->copy()->locale('id')->isoFormat('D MMMM YYYY');
    $tempat = $meeting->meetingLocation?->name ?? $meeting->location ?? '-';
    $participants = $meeting->participants->sortBy(fn ($u) => mb_strtolower($u->name))->values();
    $inlineLimit = 10;
    $lampiran = $participants->count() > $inlineLimit;
    $penyelenggara = collect([$meeting->unit?->name, $meeting->department?->name])->filter()->first();
    $jabatanPembuat = $meeting->creator?->unit?->name ?? $meeting->creator?->department?->name ?? $penyelenggara;
    $agendaText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $meeting->agenda)));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>Undangan Rapat {{ $meeting->doc_number }}</title>
    <style>
        @page { margin: 40px 56px 60px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 11.5px; line-height: 1.55; color: #1f2937; }
        .kop { width: 100%; border-bottom: 3px double #0B2545; padding-bottom: 10px; margin-bottom: 22px; }
        .kop td { vertical-align: middle; }
        .kop-logo { width: 90px; }
        .kop-logo img { max-height: 64px; max-width: 86px; }
        .kop-nama { font-size: 16px; font-weight: bold; color: #0B2545; text-transform: uppercase; }
        .kop-unit { font-size: 11px; color: #475569; }
        .judul { text-align: center; font-weight: bold; font-size: 13px; text-decoration: underline; text-transform: uppercase; margin: 0; }
        .nomor { text-align: center; margin: 2px 0 20px; }
        .meta td { padding: 1px 0; vertical-align: top; }
        .meta td:first-child { width: 80px; }
        .detail { margin: 10px 0 10px 24px; }
        .detail td { padding: 2px 0; vertical-align: top; }
        .detail td:first-child { width: 110px; }
        .detail td:nth-child(2) { width: 12px; }
        .kepada-list { margin: 0; padding-left: 16px; }
        .agenda { white-space: pre-line; }
        .isi p { margin: 0 0 8px; text-align: justify; }
        .penutup { width: 100%; margin-top: 24px; }
        .penutup td { vertical-align: top; }
        .ttd { width: 240px; text-align: left; }
        .ttd .nama { margin-top: 64px; font-weight: bold; text-decoration: underline; }
        .page-break { page-break-before: always; }
        .tabel { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .tabel th, .tabel td { border: 1px solid #333; padding: 4px 6px; text-align: left; vertical-align: top; }
        .tabel th { background: #f1f5f9; }
        .tabel td.no { width: 28px; text-align: center; }
        .footer { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8.5px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    </style>
</head>
<body>
    @include('pdf.partials.kop', [
        'company' => $meeting->company,
        'subtitle' => collect([$meeting->department?->name, $meeting->unit?->name])->filter()->implode(' · '),
    ])

    <p class="judul">Undangan Rapat</p>
    <p class="nomor">Nomor: {{ $meeting->doc_number ?: '—' }}</p>

    <table class="meta">
        <tr><td>Perihal</td><td>: Undangan Rapat {{ $meeting->title }}</td></tr>
        <tr><td>Lampiran</td><td>: {{ $lampiran ? '1 (satu) lembar' : '-' }}</td></tr>
        <tr>
            <td>Kepada</td>
            <td>: Yth.
                @if ($lampiran)
                    Bapak/Ibu peserta rapat (daftar terlampir)
                @elseif ($participants->isEmpty())
                    Bapak/Ibu peserta rapat
                @else
                    <ol class="kepada-list">
                        @foreach ($participants as $user)
                            <li>{{ $user->name }}</li>
                        @endforeach
                    </ol>
                @endif
            </td>
        </tr>
        <tr><td>Di</td><td>: Tempat</td></tr>
    </table>

    <div class="isi" style="margin-top: 16px;">
        <p>Dengan hormat,</p>
        <p>Sehubungan dengan kegiatan {{ $penyelenggara ? 'di lingkungan '.$penyelenggara : 'kami' }}, bersama ini kami mengundang Bapak/Ibu untuk hadir pada rapat yang akan dilaksanakan pada:</p>
    </div>

    <table class="detail">
        <tr><td>Hari / Tanggal</td><td>:</td><td>{{ $start?->isoFormat('dddd, D MMMM YYYY') ?? '-' }}</td></tr>
        <tr><td>Waktu</td><td>:</td><td>{{ $start?->format('H.i') ?? '-' }}{{ $end ? ' – '.$end->format('H.i') : ' – selesai' }} {{ config('app.timezone_label', 'WITA') }}</td></tr>
        <tr><td>Tempat</td><td>:</td><td>{{ $tempat }}</td></tr>
        <tr><td>Acara</td><td>:</td><td class="agenda">{{ $agendaText !== '' ? $agendaText : $meeting->title }}</td></tr>
    </table>

    <div class="isi">
        <p>Mengingat pentingnya acara tersebut, kami mengharapkan kehadiran Bapak/Ibu tepat pada waktunya. Atas perhatian dan kehadirannya kami ucapkan terima kasih.</p>
    </div>

    <p style="font-style: italic;">Keterangan: Undangan ini dibuat melalui aplikasi DCMS.</p>

    <table class="penutup"><tr>
    <td>@include('pdf.partials.meeting-qr', ['jenis' => 'undangan'])</td>
    <td class="ttd">
        <div>{{ $tanggalSurat }}</div>
        <div>{{ $jabatanPembuat ?? $meeting->company?->name }}</div>
        <div class="nama">{{ $meeting->creator?->name ?? '..........................' }}</div>
        @if ($meeting->creator?->nip)
            <div>NIP {{ $meeting->creator->nip }}</div>
        @endif
    </td>
    </tr></table>

    @if ($lampiran)
        <div class="page-break"></div>
        <p class="judul">Daftar Undangan</p>
        <p class="nomor">Lampiran Undangan Nomor: {{ $meeting->doc_number ?: '—' }}</p>
        <table class="tabel">
            <thead>
                <tr><th>No</th><th>Nama</th><th>Unit</th></tr>
            </thead>
            <tbody>
                @foreach ($participants as $i => $user)
                    <tr>
                        <td class="no">{{ $i + 1 }}</td>
                        <td>{{ $user->name }}</td>
                        <td>{{ $user->unit?->name ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        Dokumen dibuat melalui DCMS · Undangan {{ $meeting->doc_number }} · dicetak {{ now()->locale('id')->isoFormat('D MMM YYYY HH.mm') }}
    </div>
</body>
</html>
