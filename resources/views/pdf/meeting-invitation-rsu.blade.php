{{--
    Isi undangan rapat RSU Syifa Medika Banjarbaru. Struktur mengikuti template dokumen
    "Surat Undangan RSU Syifa Medika Banjarbaru" (seed 2026_11_16_000002); kop, latar, dan
    footer dibungkus oleh DocumentConversionService::buildHtmlForPdf() seperti surat dokumen RSU.
    Placeholder {nomor_surat} dan {tanggal} diisi oleh prepareLetterContent().
--}}
@php
    /** @var \App\Models\Meeting $meeting */
    $start = $meeting->date_time?->copy()->locale('id');
    $end = $meeting->end_time?->copy()->locale('id');
    $tempat = $meeting->meetingLocation?->name ?? $meeting->location ?? '-';
    $participants = $meeting->participants->sortBy(fn ($u) => mb_strtolower($u->name))->values();
    $agendaText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $meeting->agenda)));
    $acara = $agendaText !== '' ? $agendaText : $meeting->title;
    $penyelenggara = collect([$meeting->unit?->name, $meeting->department?->name])->filter()->first();
    $jabatanPembuat = $meeting->creator?->unit?->name ?? $meeting->creator?->department?->name ?? $penyelenggara;
    $signer = $meeting->creator;
@endphp
<table class="letter-meta-table" style="width: 100%; border: none;"><tbody><tr>
    <td style="width: 60%; border: none; vertical-align: top;">Nomor : {nomor_surat}<br>Lampiran : {{ $participants->isNotEmpty() ? 'Satu lembar' : '-' }}<br>Perihal : <strong>Undangan Rapat {{ $meeting->title }}</strong></td>
    <td style="width: 40%; border: none; vertical-align: top; text-align: right;">Banjarbaru, {tanggal}</td>
</tr></tbody></table>
<br>
<p>Yth.<br><strong>Bapak/Ibu/Saudara/i Peserta Rapat</strong><br>{{ $participants->isNotEmpty() ? '(daftar undangan terlampir)' : '' }}<br>di Tempat</p>
<p>Dengan hormat,</p>
<p>Sehubungan akan diadakannya rapat {{ $meeting->title }}{{ $penyelenggara ? ' '.$penyelenggara : '' }}, maka kami mengundang Bapak/Ibu untuk dapat berhadir pada:</p>
<table class="letter-layout-table" style="width: 100%; border: none; margin-left: 20px;"><tbody>
    <tr><td style="width: 25%; border: none;"><strong>Hari, Tanggal</strong></td><td style="border: none;">: {{ $start?->isoFormat('dddd, D MMMM YYYY') ?? '-' }}</td></tr>
    <tr><td style="width: 25%; border: none;"><strong>Pukul</strong></td><td style="border: none;">: {{ $start?->format('H.i') ?? '-' }} WITA s.d. {{ $end?->format('H.i') ?? 'Selesai' }}</td></tr>
    <tr><td style="width: 25%; border: none;"><strong>Tempat</strong></td><td style="border: none;">: {{ $tempat }}</td></tr>
    <tr><td style="width: 25%; border: none; vertical-align: top;"><strong>Acara</strong></td><td style="border: none;">: {!! nl2br(e($acara)) !!}</td></tr>
</tbody></table>
<p>Demikian undangan ini kami sampaikan, atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>
<p style="font-size: 9.5pt; font-style: italic;">Keterangan: Undangan ini dibuat melalui aplikasi DCMS.</p>
<table class="letter-signature-table" style="width: 100%; border: none;"><tbody><tr>
    <td style="width: 58%; border: none;">&nbsp;</td>
    {{-- QR di dalam blok tanda tangan: DocumentConversionService mengosongkan sel kiri tabel ini. --}}
    <td class="letter-signature-block" style="width: 42%; border: none; text-align: left;"><div style="position: relative;"><div style="position: absolute; left: -370px; top: 0; width: 240px;">@include('pdf.partials.meeting-qr', ['jenis' => 'undangan'])</div></div>Hormat kami,<br><strong>{{ $jabatanPembuat ?? 'Penyelenggara' }},</strong><br><br><br><br><strong><u>{{ $signer?->name ?? '..........................' }}</u></strong>@if ($signer?->nip)<br>NIP. {{ $signer->nip }}@endif</td>
</tr></tbody></table>
@if ($participants->isNotEmpty())
    <div style="page-break-before: always; break-before: page;"></div>
    <p style="text-align: left; font-size: 10pt;">Lampiran Surat<br>Nomor: {nomor_surat}<br>Tanggal: {tanggal}</p>
    <p style="text-align: center;"><strong>DAFTAR UNDANGAN</strong></p>
    <table class="letter-data-table" style="width: 100%; border-collapse: collapse; border: 1px solid #333;" border="1">
        <thead><tr style="background-color: #f2f2f2;"><th style="width: 8%; padding: 8px; text-align: center;">No.</th><th style="width: 52%; padding: 8px;">Nama</th><th style="width: 40%; padding: 8px;">Unit / Jabatan</th></tr></thead>
        <tbody>
            @foreach ($participants as $i => $user)
                <tr><td style="text-align: center; padding: 8px;">{{ $i + 1 }}.</td><td style="padding: 8px;">{{ $user->name }}</td><td style="padding: 8px;">{{ $user->unit?->name ?? '-' }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif
