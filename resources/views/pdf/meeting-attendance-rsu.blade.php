{{--
    Isi daftar hadir rapat RSU Syifa Medika Banjarbaru; dibungkus kop/latar/footer surat resmi
    RSU oleh DocumentConversionService::buildHtmlForPdf(). Teks "Nomor:" di judul sekaligus
    mencegah prepareLetterContent() menambah judul otomatis kedua.
--}}
@php
    /** @var \App\Models\Meeting $meeting */
    $start = $meeting->date_time?->copy()->locale('id');
    $end = $meeting->end_time?->copy()->locale('id');
    $tempat = $meeting->meetingLocation?->name ?? $meeting->location ?? '-';
    $labels = \App\Models\Meeting::PRESENCE_OPTIONS;
    $participants = $meeting->participants->sortBy(fn ($u) => mb_strtolower($u->name))->values();
    $rekap = collect($labels)->map(fn ($label, $key) => $participants->where('pivot.presence', $key)->count());
    $belum = $participants->whereNull('pivot.presence')->count();
    $notulis = $meeting->notulis;
@endphp
<div style="text-align: center; margin-bottom: 16px;">
    <p style="font-size: 13pt; font-weight: bold; margin: 0; text-decoration: underline;">DAFTAR HADIR RAPAT</p>
    <p style="font-size: 10.5pt; margin: 2px 0 0;">Nomor: {nomor_surat}</p>
</div>
<table class="letter-layout-table" style="width: 100%; border: none;"><tbody>
    <tr><td style="width: 22%; border: none;"><strong>Nama Rapat</strong></td><td style="border: none;">: {{ $meeting->title }}</td></tr>
    <tr><td style="width: 22%; border: none;"><strong>Hari, Tanggal</strong></td><td style="border: none;">: {{ $start?->isoFormat('dddd, D MMMM YYYY') ?? '-' }}</td></tr>
    <tr><td style="width: 22%; border: none;"><strong>Pukul</strong></td><td style="border: none;">: {{ $start?->format('H.i') ?? '-' }} WITA s.d. {{ $end?->format('H.i') ?? 'Selesai' }}</td></tr>
    <tr><td style="width: 22%; border: none;"><strong>Tempat</strong></td><td style="border: none;">: {{ $tempat }}</td></tr>
    <tr><td style="width: 22%; border: none;"><strong>Notulis</strong></td><td style="border: none;">: {{ $notulis?->name ?? '-' }}</td></tr>
</tbody></table>
<table class="letter-data-table" style="width: 100%; border-collapse: collapse; border: 1px solid #333;" border="1">
    <thead><tr style="background-color: #f2f2f2;">
        <th style="width: 6%; padding: 6px; text-align: center;">No.</th>
        <th style="width: 30%; padding: 6px;">Nama</th>
        <th style="width: 22%; padding: 6px;">Unit / Jabatan</th>
        <th style="width: 12%; padding: 6px;">Status</th>
        <th style="width: 10%; padding: 6px; text-align: center;">Jam</th>
        <th style="width: 20%; padding: 6px;">Keterangan</th>
    </tr></thead>
    <tbody>
        @forelse ($participants as $i => $user)
            @php $presenceAt = $user->pivot?->presence_at ? \Illuminate\Support\Carbon::parse($user->pivot->presence_at) : null; @endphp
            <tr>
                <td style="text-align: center; padding: 6px;">{{ $i + 1 }}.</td>
                <td style="padding: 6px;">{{ $user->name }}@if ($user->nip)<br><span style="font-size: 8.5pt; color: #555;">NIP. {{ $user->nip }}</span>@endif</td>
                <td style="padding: 6px;">{{ $user->unit?->name ?? '-' }}</td>
                <td style="padding: 6px;"><strong>{{ $labels[$user->pivot?->presence] ?? '-' }}</strong></td>
                <td style="padding: 6px; text-align: center;">{{ $presenceAt?->format('H.i') ?? '-' }}</td>
                <td style="padding: 6px;">{{ $user->pivot?->presence_note ?? '' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="text-align: center; padding: 6px;">Belum ada peserta.</td></tr>
        @endforelse
    </tbody>
</table>
<p style="font-size: 10pt;"><strong>Rekap:</strong>
    @foreach ($labels as $key => $label)
        {{ $label }}: {{ $rekap[$key] }} &nbsp;·&nbsp;
    @endforeach
    @if ($belum > 0)
        Belum diabsen: {{ $belum }} &nbsp;·&nbsp;
    @endif
    Total: {{ $participants->count() }}
</p>
<table class="letter-signature-table" style="width: 100%; border: none;"><tbody><tr>
    <td style="width: 58%; border: none;">&nbsp;</td>
    <td class="letter-signature-block" style="width: 42%; border: none; text-align: left;">Banjarbaru, {{ ($start ?? now()->locale('id'))->isoFormat('D MMMM YYYY') }}<br><strong>Notulis,</strong><br><br><br><br><strong><u>{{ $notulis?->name ?? '..........................' }}</u></strong>@if ($notulis?->nip)<br>NIP. {{ $notulis->nip }}@endif</td>
</tr></tbody></table>
