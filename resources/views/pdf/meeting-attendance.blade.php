@php
    /** @var \App\Models\Meeting $meeting */
    $start = $meeting->date_time?->copy()->locale('id');
    $end = $meeting->end_time?->copy()->locale('id');
    $tempat = $meeting->meetingLocation?->name ?? $meeting->location ?? '-';
    $labels = \App\Models\Meeting::PRESENCE_OPTIONS;
    $participants = $meeting->participants->sortBy(fn ($u) => mb_strtolower($u->name))->values();
    $rekap = collect($labels)->map(fn ($label, $key) => $participants->where('pivot.presence', $key)->count());
    $belum = $participants->whereNull('pivot.presence')->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>Daftar Hadir Rapat {{ $meeting->title }}</title>
    <style>
        @page { margin: 40px 48px 60px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 11px; line-height: 1.5; color: #1f2937; }
        .kop { width: 100%; border-bottom: 3px double #0B2545; padding-bottom: 10px; margin-bottom: 18px; }
        .kop td { vertical-align: middle; }
        .kop-logo { width: 90px; }
        .kop-logo img { max-height: 64px; max-width: 86px; }
        .kop-nama { font-size: 16px; font-weight: bold; color: #0B2545; text-transform: uppercase; }
        .kop-unit { font-size: 11px; color: #475569; }
        .judul { text-align: center; font-weight: bold; font-size: 13px; text-decoration: underline; text-transform: uppercase; margin: 0 0 14px; }
        .meta td { padding: 1px 0; vertical-align: top; }
        .meta td:first-child { width: 100px; }
        .tabel { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .tabel th, .tabel td { border: 1px solid #333; padding: 5px 6px; text-align: left; vertical-align: top; }
        .tabel th { background: #f1f5f9; }
        .tabel td.no, .tabel th.no { width: 26px; text-align: center; }
        .tabel td.status { width: 60px; font-weight: bold; }
        .tabel td.jam { width: 48px; text-align: center; }
        .rekap { margin-top: 10px; }
        .rekap td { padding: 1px 12px 1px 0; }
        .ttd { margin-top: 32px; width: 240px; margin-left: auto; text-align: left; }
        .ttd .nama { margin-top: 64px; font-weight: bold; text-decoration: underline; }
        .footer { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8.5px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    </style>
</head>
<body>
    @include('pdf.partials.kop', [
        'company' => $meeting->company,
        'subtitle' => collect([$meeting->department?->name, $meeting->unit?->name])->filter()->implode(' · '),
    ])

    <p class="judul">Daftar Hadir Rapat</p>

    <table class="meta">
        <tr><td>Nama Rapat</td><td>: {{ $meeting->title }}</td></tr>
        @if ($meeting->doc_number)
            <tr><td>Nomor</td><td>: {{ $meeting->doc_number }}</td></tr>
        @endif
        <tr><td>Hari / Tanggal</td><td>: {{ $start?->isoFormat('dddd, D MMMM YYYY') ?? '-' }}</td></tr>
        <tr><td>Waktu</td><td>: {{ $start?->format('H.i') ?? '-' }}{{ $end ? ' – '.$end->format('H.i') : ' – selesai' }} WITA</td></tr>
        <tr><td>Tempat</td><td>: {{ $tempat }}</td></tr>
        <tr><td>Notulis</td><td>: {{ $meeting->notulis?->name ?? '-' }}</td></tr>
    </table>

    <table class="tabel">
        <thead>
            <tr>
                <th class="no">No</th>
                <th>Nama</th>
                <th>Unit</th>
                <th>Status</th>
                <th>Jam</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($participants as $i => $user)
                @php $presenceAt = $user->pivot?->presence_at ? \Illuminate\Support\Carbon::parse($user->pivot->presence_at) : null; @endphp
                <tr>
                    <td class="no">{{ $i + 1 }}</td>
                    <td>{{ $user->name }}@if ($user->nip)<br><span style="color:#64748b;font-size:9.5px;">NIP {{ $user->nip }}</span>@endif</td>
                    <td>{{ $user->unit?->name ?? '-' }}</td>
                    <td class="status">{{ $labels[$user->pivot?->presence] ?? '-' }}</td>
                    <td class="jam">{{ $presenceAt?->format('H.i') ?? '-' }}</td>
                    <td>{{ $user->pivot?->presence_note ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;">Belum ada peserta.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="rekap">
        <tr>
            <td><strong>Rekap:</strong></td>
            @foreach ($labels as $key => $label)
                <td>{{ $label }}: {{ $rekap[$key] }}</td>
            @endforeach
            @if ($belum > 0)
                <td>Belum diabsen: {{ $belum }}</td>
            @endif
            <td>Total: {{ $participants->count() }}</td>
        </tr>
    </table>

    <div class="ttd">
        <div>{{ ($start ?? now()->locale('id'))->isoFormat('D MMMM YYYY') }}</div>
        <div>Notulis,</div>
        <div class="nama">{{ $meeting->notulis?->name ?? '..........................' }}</div>
        @if ($meeting->notulis?->nip)
            <div>NIP {{ $meeting->notulis->nip }}</div>
        @endif
    </div>

    <div class="footer">
        Dokumen dibuat melalui DCMS · Daftar Hadir · dicetak {{ now()->locale('id')->isoFormat('D MMM YYYY HH.mm') }}
    </div>
</body>
</html>
