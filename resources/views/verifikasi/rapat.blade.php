@php
    /** @var \App\Models\Meeting|null $meeting */
    $valid = $meeting !== null;
    $start = $meeting?->date_time?->copy()->locale('id');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $valid ? 'Dokumen Terverifikasi' : 'Dokumen Tidak Terverifikasi' }} · DCMS</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; background: #f1f5f9; color: #1f2937; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; line-height: 1.5; }
        main { width: 100%; max-width: 460px; background: #fff; border-radius: 14px; padding: 28px 24px; box-shadow: 0 4px 20px rgba(15, 23, 42, .1); text-align: center; }
        .logo { max-height: 56px; max-width: 200px; margin-bottom: 20px; }
        .ikon { width: 64px; height: 64px; margin: 0 auto 12px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #15803d; }
        .ikon.gagal { background: #b91c1c; }
        h1 { margin: 0 0 6px; font-size: 1.35rem; color: #15803d; }
        h1.gagal { color: #b91c1c; }
        p { margin: 0; }
        dl { margin: 22px 0 0; border-top: 1px solid #e2e8f0; text-align: left; }
        dl div { padding: 10px 0; border-bottom: 1px solid #e2e8f0; }
        dt { font-size: .8rem; color: #64748b; }
        dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
        .batal { margin-top: 16px; padding: 10px; border-radius: 8px; background: #fef2f2; color: #b91c1c; font-weight: 600; }
        .catatan { margin-top: 18px; font-size: .85rem; color: #64748b; }
    </style>
</head>
<body>
<main>
    <img class="logo" src="{{ route('branding.logo') }}" alt="Logo DCMS">
    <div class="ikon {{ $valid ? '' : 'gagal' }}" aria-hidden="true">
        <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $valid ? 'M5 13l4 4L19 7' : 'M6 6l12 12M18 6L6 18' }}"/></svg>
    </div>
    @if ($valid)
        <h1>Dokumen Terverifikasi</h1>
        <p>{{ $meeting->invitation_date && $keterangan ? 'Dokumen ini tercatat di aplikasi DCMS.' : 'Dokumen ini terbit dari aplikasi DCMS.' }}</p>
        @if ($meeting->status === 'cancelled')
            <p class="batal">Rapat ini telah dibatalkan.</p>
        @endif
        <dl>
            <div><dt>Jenis dokumen</dt><dd>{{ $jenis }}</dd></div>
            <div><dt>Nomor</dt><dd>{{ $meeting->doc_number ?: '-' }}</dd></div>
            <div><dt>Nama rapat</dt><dd>{{ $meeting->title }}</dd></div>
            <div><dt>Hari, tanggal</dt><dd>{{ $start?->isoFormat('dddd, D MMMM YYYY') ?? '-' }}</dd></div>
            <div><dt>Pukul</dt><dd>{{ $start ? $start->format('H.i').' WITA' : '-' }}</dd></div>
            <div><dt>Penerbit</dt><dd>{{ $meeting->company?->name ?? '-' }}</dd></div>
            @if ($meeting->invitation_date && $keterangan)
                <div><dt>Keterangan</dt><dd>{{ $keterangan }}</dd></div>
            @endif
        </dl>
        <p class="catatan">Pastikan data di atas sama dengan yang tercetak pada dokumen.</p>
    @else
        <h1 class="gagal">Dokumen Tidak Terverifikasi</h1>
        <p>Tautan tidak sah atau datanya tidak ditemukan di DCMS.</p>
    @endif
</main>
</body>
</html>
