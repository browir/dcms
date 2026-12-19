<?php

namespace App\Filament\Admin\Resources\SuratKeluar\Pages;

use App\Enums\JenisSurat;
use App\Filament\Admin\Resources\SuratKeluar\SuratKeluarResource;
use App\Models\Surat;
use App\Models\Unit;
use App\Models\User;
use App\Services\NomorSuratManualService;
use App\Services\NomorSuratService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

/**
 * Halaman daftar Surat Keluar.
 *
 * Fitur utama:
 *   - Tombol "Buat Nomor Surat" (modal) di header — hanya terlihat jika user
 *     memiliki permission Create:SuratKeluar.
 *   - Tabel riwayat hanya-baca (tidak ada edit, hapus, bulk action).
 *
 * Unit "siap" adalah unit yang memenuhi semua syarat:
 *   - units.kode        : terisi (bukan NULL dan bukan string kosong)
 *   - units.company_id  : terisi
 *   - companies.kode_surat : terisi
 * Unit yang tidak siap tidak akan tampil di dropdown, dan service juga menolaknya.
 */
class ListSuratKeluar extends ListRecords
{
    protected static string $resource = SuratKeluarResource::class;

    public function getTitle(): string
    {
        return 'Surat Keluar';
    }

    public function getSubheading(): ?string
    {
        return 'Arsip nomor surat keluar lama (baca-saja). Nomor baru diambil lewat menu Dokumen › Nomor Dokumen.';
    }

    // ── Query unit siap ───────────────────────────────────────────────────────

    /**
     * Query untuk unit yang siap membuat nomor surat.
     *
     * Syarat "siap":
     *   1. units.kode        terisi (NOT NULL, NOT empty string)
     *   2. units.company_id  terisi (NOT NULL)
     *   3. companies.kode_surat terisi (NOT NULL, NOT empty string)
     *
     * Method ini dapat digunakan oleh test untuk memverifikasi logika filter.
     * PENTING: Jangan ubah kondisi ini tanpa sepengetahuan penulis tes.
     */
    public static function queryUnitSiap(?User $user = null): Builder
    {
        $user ??= auth()->user();
        $all = $user?->hasRole('super_admin') || $user?->can('view_all_companies_data');
        $userCompanyId = $user?->company_id;

        return Unit::query()
            ->whereNotNull('kode')
            ->where('kode', '<>', '')
            ->whereNotNull('company_id')
            ->whereHas(
                'company',
                fn (Builder $q) => $q->whereNotNull('kode_surat')->where('kode_surat', '<>', '')
            )
            ->when(! $all && $userCompanyId, fn (Builder $q) => $q->where('company_id', $userCompanyId))
            ->when($all && $userCompanyId, fn (Builder $q) => $q->orderByRaw('CASE WHEN company_id = ? THEN 0 ELSE 1 END', [$userCompanyId]))
            ->with('company')
            ->orderByRaw('company_id ASC, LENGTH(kode), kode ASC');
    }

    // ── Header actions ────────────────────────────────────────────────────────

    protected function getHeaderActions(): array
    {
        return [
            Action::make('panduan')
                ->label('Panduan Penomoran')
                ->icon('heroicon-o-play-circle')
                ->color('info')
                ->outlined()
                ->modalHeading('Panduan Penomoran Surat Keluar')
                ->modalWidth('4xl')
                ->modalContent(view('filament.components.video-tutorial-modal', [
                    'videoUrl' => asset('videos/panduan-penomoran-dokumen.mp4'),
                ]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup'),
            Action::make('buat-nomor-surat')
                ->label('Buat Nomor Surat')
                ->icon('heroicon-o-document-plus')
                ->color('primary')
                ->visible(false) // Ditutup: ambil nomor lewat Dokumen › Nomor Dokumen (satu counter)
                ->modalHeading('Buat Nomor Surat Keluar')
                ->modalDescription('Isi formulir di bawah untuk menerbitkan nomor surat.')
                ->modalWidth('2xl')
                ->modalSubmitActionLabel('Buat Nomor Surat')
                ->form(function (): array {
                    // Query unit yang siap — dijalankan saat modal dibuka.
                    $unitSiap = static::queryUnitSiap()->get();

                    $unitOptions = $unitSiap->mapWithKeys(
                        fn (Unit $u) => [
                            $u->id => "{$u->company->kode_surat}.{$u->kode} — {$u->name}",
                        ]
                    )->toArray();

                    $adaUnit = ! empty($unitOptions);
                    $canManual = NomorSuratManualService::canCreateManual(auth()->user());

                    return [
                        Radio::make('mode_penomoran')
                            ->label('Metode Penomoran')
                            ->options([
                                Surat::NUMBERING_AUTO   => 'Otomatis (Sistem)',
                                Surat::NUMBERING_MANUAL => 'Manual (Kustom)',
                            ])
                            ->default(Surat::NUMBERING_AUTO)
                            ->inline()
                            ->live()
                            ->visible(fn (): bool => $canManual),

                        TextInput::make('nomor_manual')
                            ->label('Nomor Surat Manual')
                            ->placeholder('Contoh: 004/G.3C/SGG/IX/2025 atau format kustom')
                            ->required(fn ($get) => $get('mode_penomoran') === Surat::NUMBERING_MANUAL)
                            ->visible(fn ($get) => $get('mode_penomoran') === Surat::NUMBERING_MANUAL)
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->helperText(function (?string $state): ?HtmlString {
                                if (blank($state)) {
                                    return new HtmlString('<span class="text-xs text-gray-500">Format nomor bebas. Standar sistem: <code>{urut}/{jenis}.{unit}/{perusahaan}/{bulan_romawi}/{tahun}</code></span>');
                                }
                                $warning = NomorSuratManualService::getPatternWarning($state);
                                if ($warning) {
                                    return new HtmlString('<span class="text-xs text-amber-600 font-medium">⚠️ ' . e($warning) . '</span>');
                                }
                                return new HtmlString('<span class="text-xs text-success-600 font-medium">✓ Format sesuai pola standar</span>');
                            }),

                        Grid::make(2)->schema([
                            Select::make('jenis_surat')
                                ->label('Jenis Surat')
                                ->helperText('Pilih jenis surat yang akan diterbitkan.')
                                ->options(JenisSurat::options())
                                ->required()
                                ->native(false)
                                ->searchable(),

                            $adaUnit
                                ? Select::make('unit_id')
                                    ->label('Unit Pembuat')
                                    ->helperText(fn () => ! auth()->user()?->hasRole(['super_admin', 'direktur', 'Sekretaris']) && filled(auth()->user()?->unit_id)
                                        ? 'Unit terkunci sesuai unit kerja bawaan akun Anda.'
                                        : 'Perusahaan akan mengikuti unit yang dipilih.')
                                    ->options($unitOptions)
                                    ->default(fn () => auth()->user()?->unit_id ?? static::queryUnitSiap()->value('id'))
                                    ->disabled(fn () => ! auth()->user()?->hasRole(['super_admin', 'direktur', 'Sekretaris']) && filled(auth()->user()?->unit_id))
                                    ->dehydrated()
                                    ->required()
                                    ->native(false)
                                    ->searchable()
                                : Placeholder::make('tidak_ada_unit')
                                    ->label('Unit Pembuat')
                                    ->content(new HtmlString(
                                        '<div class="rounded-lg border border-warning-300 bg-warning-50 px-4 py-3 text-sm text-warning-700">'
                                        . '<strong>⚠️ Belum ada unit yang siap digunakan.</strong><br>'
                                        . 'Unit harus memiliki <code class="rounded bg-warning-100 px-1">kode</code>, '
                                        . '<code class="rounded bg-warning-100 px-1">company_id</code> terisi, '
                                        . 'dan perusahaannya memiliki '
                                        . '<code class="rounded bg-warning-100 px-1">kode_surat</code>.'
                                        . '</div>'
                                    )),

                            DatePicker::make('tanggal')
                                ->label('Tanggal Surat')
                                ->helperText('Tahun dan bulan tanggal ini yang menentukan format nomor.')
                                ->required()
                                ->native(false)
                                ->displayFormat('d/m/Y')
                                ->default(today()->toDateString()),

                            TextInput::make('judul_surat')
                                ->label('Judul Surat')
                                ->required()
                                ->maxLength(255)
                                ->placeholder('Contoh: Surat Tugas Perjalanan Dinas'),
                        ]),

                        TextInput::make('perihal')
                            ->label('Perihal')
                            ->maxLength(255)
                            ->placeholder('Contoh: Perihal pembahasan anggaran Q4'),

                        Textarea::make('deskripsi')
                            ->label('Deskripsi')
                            ->rows(3)
                            ->placeholder('Keterangan tambahan (opsional)...'),
                    ];
                })
                ->action(function (array $data, Action $action): void {
                    // ── Pertahanan otorisasi (defensive authorization) ────────
                    if (! auth()->user()?->can('Create:SuratKeluar')) {
                        Notification::make()
                            ->title('Akses Ditolak')
                            ->body('Anda tidak memiliki izin untuk membuat nomor surat.')
                            ->danger()
                            ->send();

                        $action->halt();

                        return;
                    }

                    $user    = auth()->user();

                    // Kunci unit ke unit bawaan akun untuk user biasa
                    if ($user && ! $user->hasRole(['super_admin', 'direktur', 'Sekretaris']) && $user->unit_id) {
                        $data['unit_id'] = $user->unit_id;
                    }

                    // Cek unit_id tersedia
                    if (empty($data['unit_id'])) {
                        Notification::make()
                            ->title('Pilih unit pembuat terlebih dahulu')
                            ->body('Pastikan ada unit yang memiliki kode dan perusahaan dengan kode_surat.')
                            ->warning()
                            ->send();

                        $action->halt();

                        return;
                    }

                    $unit    = Unit::with(['company', 'department'])->findOrFail($data['unit_id']);
                    $jenis   = JenisSurat::from($data['jenis_surat']);
                    $tanggal = Carbon::parse($data['tanggal']);
                    $user    = auth()->user();
                    $mode    = $data['mode_penomoran'] ?? Surat::NUMBERING_AUTO;

                    // ── Eksekusi mode manual ─────────────────────────────────
                    if ($mode === Surat::NUMBERING_MANUAL) {
                        if (! NomorSuratManualService::canCreateManual($user)) {
                            Notification::make()
                                ->title('Akses Ditolak')
                                ->body('Anda tidak memiliki izin untuk membuat nomor surat manual.')
                                ->danger()
                                ->send();

                            $action->halt();

                            return;
                        }

                        try {
                            $surat = NomorSuratManualService::create(
                                unit: $unit,
                                jenis: $jenis,
                                tanggal: $tanggal,
                                nomorManual: $data['nomor_manual'] ?? '',
                                data: [
                                    'judul_surat'      => $data['judul_surat'],
                                    'perihal'          => $data['perihal']   ?? null,
                                    'deskripsi'        => $data['deskripsi'] ?? null,
                                    'dibuat_oleh_id'   => $user?->id,
                                    'dibuat_oleh_nama' => $user?->name ?? 'Sistem',
                                ],
                                user: $user,
                            );

                            Notification::make()
                                ->title('Nomor Surat Manual Berhasil Dibuat')
                                ->body("**{$surat->nomor}** (Manual)")
                                ->success()
                                ->persistent()
                                ->actions([
                                    Action::make('salin-nomor')
                                        ->label('Salin Nomor')
                                        ->icon('heroicon-o-clipboard-document')
                                        ->button()
                                        ->color('gray')
                                        ->alpineClickHandler(
                                            'window.navigator.clipboard.writeText(' . Js::from($surat->nomor) . ')'
                                        ),
                                ])
                                ->send();

                        } catch (\Illuminate\Validation\ValidationException $e) {
                            $firstError = collect($e->errors())->flatten()->first() ?? 'Nomor surat tidak valid.';
                            Notification::make()
                                ->title('Gagal Membuat Nomor Surat')
                                ->body($firstError)
                                ->danger()
                                ->send();

                            $action->halt();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal Membuat Nomor Surat')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            $action->halt();
                        }

                        return;
                    }

                    // ── Eksekusi mode otomatis (perilaku lama tetap utuh) ─────
                    try {
                        $surat = NomorSuratService::generate($unit, $jenis, $tanggal, [
                            'judul_surat'      => $data['judul_surat'],
                            'perihal'          => $data['perihal']   ?? null,
                            'deskripsi'        => $data['deskripsi'] ?? null,
                            'dibuat_oleh_id'   => $user?->id,
                            'dibuat_oleh_nama' => $user?->name ?? 'Sistem',
                        ]);

                        Notification::make()
                            ->title('Nomor Surat Berhasil Dibuat')
                            ->body("**{$surat->nomor}**")
                            ->success()
                            ->persistent()
                            ->actions([
                                Action::make('salin-nomor')
                                    ->label('Salin Nomor')
                                    ->icon('heroicon-o-clipboard-document')
                                    ->button()
                                    ->color('gray')
                                    ->alpineClickHandler(
                                        'window.navigator.clipboard.writeText(' . Js::from($surat->nomor) . ')'
                                    ),
                            ])
                            ->send();

                    } catch (\RuntimeException $e) {
                        Notification::make()
                            ->title('Gagal Membuat Nomor Surat')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }
}
