@php
    /** @var \App\Models\LetterNumber $record */
    $record = $getRecord();
    $jenis = $record->jenis_surat;
    $used = match (true) {
        $record->document !== null => ['Sudah diisi', 'success'],
        $record->agenda !== null => ['Surat kegiatan', 'success'],
        default => ['Belum diisi', 'warning'],
    };
    $canFill = ! $record->isMasked && ! $record->document && ! $record->agenda && (auth()->user()?->can('create', \App\Models\Document::class) ?? false);
@endphp

{{-- Desktop: nomor --}}
<div class="dcms-desktop-title-view">
    <span class="dcms-dtitle-main dcms-mono">{{ $record->nomor }}</span>
    @if ($record->isManual())
        <span class="fi-badge flex items-center justify-center gap-x-1 rounded-md text-xs font-medium ring-1 ring-inset px-1.5 py-0.5 fi-color-custom bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-400 dark:ring-amber-400/30" style="font-size: 0.7rem; line-height: 1rem; width: fit-content; display: inline-flex;">Manual</span>
    @endif
</div>

{{-- Mobile: kartu --}}
<div class="dcms-mobile-card">
    <div class="dcms-mcard">
        <div class="dcms-mcard-head">
            {!! \App\Filament\Admin\Resources\LetterNumbers\LetterNumberResource::jenisBadge($jenis) !!}
            <div class="dcms-mcard-heading">
                <div class="dcms-mcard-title dcms-mono">
                    {{ $record->nomor }}
                    @if ($record->isManual())
                        <span class="fi-badge rounded-md text-xs font-medium px-1.5 py-0.5 bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20" style="font-size: 0.65rem;">Manual</span>
                    @endif
                </div>
                <div class="dcms-mcard-sub">{{ $jenis->label() }}</div>
            </div>
            <span class="dcms-mcard-badge dcms-tone-{{ $used[1] }}">{{ $used[0] }}</span>
        </div>
        <div class="dcms-mcard-grid">
            @unless ($record->isMasked)
            <div class="dcms-mcard-span">
                <div class="dcms-mcard-label">Judul</div>
                <div class="dcms-mcard-value">{{ $record->judul_surat }}</div>
                @if ($record->tujuan)
                    <div class="dcms-mcard-meta">Tujuan: {{ $record->tujuan }}</div>
                @endif
                @if ($record->deskripsi)
                    <div class="dcms-mcard-meta">{{ \Illuminate\Support\Str::limit($record->deskripsi, 80) }}</div>
                @endif
            </div>
            @endunless
            <div>
                <div class="dcms-mcard-label">Tanggal</div>
                <div class="dcms-mcard-value">{{ $record->tanggal_surat->translatedFormat('d M Y') }}</div>
            </div>
            <div>
                <div class="dcms-mcard-label">Unit</div>
                <div class="dcms-mcard-value">{{ $record->unit?->name ?? '—' }}</div>
            </div>
            @if (auth()->user()?->readsAllLetterNumbers())
                <div class="dcms-mcard-span">
                    <div class="dcms-mcard-label">Diambil oleh</div>
                    <div class="dcms-mcard-value">{{ $record->creator?->name ?? '—' }}</div>
                </div>
            @endif
        </div>
        @if ($canFill)
            <div class="dcms-mcard-foot">
                <span class="dcms-mcard-meta">Diambil {{ $record->creator?->name ?? '—' }}</span>
                <a href="{{ \App\Filament\Admin\Resources\Documents\DocumentResource::getUrl('create', ['nomor_surat' => $record->id]) }}"
                   wire:navigate class="dcms-mcard-action">Isi Dokumen →</a>
            </div>
        @endif
    </div>
</div>
