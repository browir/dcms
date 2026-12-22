@props(['letter', 'public' => false])

@php
    /** @var \App\Models\IncomingLetter $letter */
    $events = $letter->events()
        ->with('actor:id,name,is_external')
        ->when($public, fn ($q) => $q->where('is_public', true))
        ->get();

    $tone = fn (string $event): string => match ($event) {
        'selesai' => '#16a34a',
        'ditolak' => '#e11d48',
        'dikembalikan' => '#d97706',
        'diajukan', 'diajukan_ulang' => '#0284c7',
        'disposisi_direktur', 'tanggapan_direktur', 'pic_ditunjuk', 'pic_ditunjuk_publik' => '#7c3aed',
        default => '#059669',
    };

    // Di portal nama petugas internal tidak ditampilkan, cukup perannya.
    $actorLabel = function ($event) use ($public): ?string {
        if (! $event->actor) {
            return null;
        }
        if (! $public || $event->actor->is_external) {
            return $event->actor->name;
        }

        return match (true) {
            str_contains($event->event, 'direktur') || $event->event === 'pic_ditunjuk_publik' => 'Direktur',
            in_array($event->event, ['progres', 'selesai'], true) => 'Penanggung jawab',
            default => 'Sekretariat',
        };
    };
@endphp

<div style="position: relative; padding-left: 4px;">
    @forelse ($events as $event)
        <div style="display: flex; gap: 14px; position: relative; padding-bottom: {{ $loop->last ? '0' : '18px' }};">
            <div style="display: flex; flex-direction: column; align-items: center; flex-shrink: 0;">
                <span style="width: 12px; height: 12px; border-radius: 9999px; margin-top: 5px; background: {{ $tone($event->event) }}; box-shadow: 0 0 0 4px {{ $tone($event->event) }}22;"></span>
                @unless ($loop->last)
                    <span style="flex: 1; width: 2px; background: #e5e7eb; margin-top: 4px;"></span>
                @endunless
            </div>
            <div style="flex: 1; min-width: 0;">
                <div style="display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 10px;">
                    <strong style="font-size: 0.925rem; color: #111827;">{{ $event->title }}</strong>
                    @if (! $public && ! $event->is_public)
                        <span style="font-size: 0.7rem; padding: 1px 6px; border-radius: 6px; background: #f3f4f6; color: #6b7280;">internal</span>
                    @endif
                </div>
                <div style="font-size: 0.78rem; color: #6b7280; margin-top: 2px;">
                    {{ $event->created_at->locale('id')->translatedFormat('d M Y, H:i') }}
                    @if ($label = $actorLabel($event))
                        · {{ $label }}
                    @endif
                </div>
                @if (filled($event->note))
                    <div style="margin-top: 6px; font-size: 0.875rem; color: #374151; white-space: pre-line; background: #f9fafb; border: 1px solid #f3f4f6; border-radius: 8px; padding: 8px 10px;">{{ $event->note }}</div>
                @endif
            </div>
        </div>
    @empty
        <p style="font-size: 0.875rem; color: #6b7280;">Belum ada riwayat.</p>
    @endforelse
</div>
