<?php

namespace App\Filament\Admin\Resources\LetterNumbers;

use App\Enum\JenisSurat;
use App\Filament\Admin\Resources\Agendas\AgendaResource;
use App\Filament\Admin\Resources\Documents\DocumentResource;
use App\Filament\Admin\Resources\LetterNumbers\Pages\ListLetterNumbers;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\LetterNumber;
use App\Services\LetterNumberService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use UnitEnum;
/**
 * Register nomor dokumen: nomor diambil dulu di sini, lalu dokumen resminya diisi ke nomor itu.
 */
class LetterNumberResource extends Resource
{
    protected static ?string $model = LetterNumber::class;

    protected static ?string $slug = 'nomor-dokumen';

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Dokumen';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Nomor Dokumen';

    protected static ?string $modelLabel = 'Nomor Dokumen';

    protected static ?string $pluralModelLabel = 'Nomor Dokumen';

    protected static ?string $recordTitleAttribute = 'nomor';

    public static function getNavigationBadge(): ?string
    {
        $count = LetterNumber::query()->access()->available()
            ->where('created_by', auth()->id())
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Nomor dokumen Anda yang belum diisi dokumen';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->listed()->with(['unit', 'creator', 'document', 'agenda', 'category']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('tanggal_surat')->orderByDesc('nomor_urut'))
            ->columns([
                TextColumn::make('nomor')
                    ->label('Nomor Dokumen')
                    // Desktop: nomor (+ badge bila manual); mobile: kartu ringkas (kolom lain disembunyikan di mobile)
                    ->view('filament.tables.columns.letter-number-card')
                    ->searchable(),

                // Metode & Unit hanya punya kolom sendiri bila kolom Judul tidak tampil; selain itu
                // metode manual terlihat dari badge di nomor dan unit ditulis di bawah nama pengambil.
                TextColumn::make('numbering_type')
                    ->label('Metode')
                    ->hidden(fn ($livewire): bool => self::showsContent($livewire))
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state === LetterNumber::NUMBERING_MANUAL ? 'Manual' : 'Otomatis')
                    ->color(fn ($state): string => $state === LetterNumber::NUMBERING_MANUAL ? 'warning' : 'gray')
                    ->visibleFrom('md'),

                TextColumn::make('jenis_surat')
                    ->label('Kategori')
                    ->formatStateUsing(fn (JenisSurat $state): HtmlString => self::jenisBadge($state))
                    ->html()
                    ->tooltip(fn (LetterNumber $record): string => $record->category?->name ?? $record->jenis_surat->label())
                    ->visibleFrom('md'),

                TextColumn::make('judul_surat')
                    ->label('Judul / Tujuan')
                    ->visible(fn ($livewire): bool => self::showsContent($livewire))
                    ->grow()
                    // Lebar konten dibatasi 1400px di semua monitor; tanpa ini judul terjepit kolom lain.
                    ->extraCellAttributes(['style' => 'min-width:17rem'])
                    ->description(fn (LetterNumber $record): ?string => filled($record->tujuan) ? "Tujuan: {$record->tujuan}" : null)
                    // Judul/tujuan yang disamarkan tidak boleh bisa ditebak lewat pencarian.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->readable()
                        ->where(fn (Builder $w) => $w
                            ->where('judul_surat', 'like', "%{$search}%")
                            ->orWhere('tujuan', 'like', "%{$search}%"))))
                    ->wrap(),

                TextColumn::make('deskripsi')
                    ->label('Deskripsi')
                    ->visible(fn ($livewire): bool => self::showsContent($livewire))
                    ->limit(80)
                    ->tooltip(fn (LetterNumber $record): ?string => $record->deskripsi)
                    ->wrap()
                    ->extraCellAttributes(['style' => 'min-width:10rem'])
                    ->visibleFrom('xl'),

                TextColumn::make('unit.name')
                    ->label('Unit')
                    ->hidden(fn ($livewire): bool => self::showsContent($livewire))
                    ->visibleFrom('2xl'),

                TextColumn::make('tanggal_surat')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable()
                    ->visibleFrom('md'),

                TextColumn::make('creator.name')
                    ->label(fn ($livewire): string => self::showsContent($livewire) ? 'Diambil oleh / Unit' : 'Diambil oleh')
                    ->placeholder('—')
                    ->description(fn (LetterNumber $record, $livewire): ?string => self::showsContent($livewire) ? $record->unit?->name : null)
                    ->wrap()
                    ->extraCellAttributes(['style' => 'min-width:10rem'])
                    // Sekretaris & super_admin perlu tahu pembuatnya di semua ukuran layar desktop.
                    ->visibleFrom(auth()->user()?->readsAllLetterNumbers() ? 'md' : '2xl'),

                TextColumn::make('status')
                    ->label('Dokumen')
                    ->state(fn (LetterNumber $record): string => match (true) {
                        $record->document !== null => 'Sudah diisi',
                        $record->agenda !== null => 'Surat kegiatan',
                        default => 'Belum diisi',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) { 'Belum diisi' => 'warning', default => 'success' })
                    ->icon(fn (string $state): string => match ($state) {
                        'Sudah diisi' => 'heroicon-m-check-circle',
                        'Surat kegiatan' => 'heroicon-m-megaphone',
                        default => 'heroicon-m-clock',
                    }),
            ])
            ->filters([
                TernaryFilter::make('terpakai')
                    ->label('Status dokumen')
                    ->placeholder('Semua')
                    ->trueLabel('Sudah diisi')
                    ->falseLabel('Belum diisi')
                    ->queries(
                        true: fn (Builder $q) => $q->used(),
                        false: fn (Builder $q) => $q->available(),
                        blank: fn (Builder $q) => $q,
                    ),
                SelectFilter::make('category_id')
                    ->label('Kategori')
                    ->relationship('category', 'name', fn (Builder $query) => $query->whereNotNull('code')->orderBy('code'))
                    ->getOptionLabelFromRecordUsing(fn (DocumentCategory $record): string => $record->option_label)
                    ->multiple()
                    ->searchable()
                    ->preload(),
                SelectFilter::make('kelompok')
                    ->label('Kelompok')
                    ->options(DocumentCategory::KELOMPOK)
                    ->query(fn (Builder $q, array $data) => $q->when($data['value'], fn (Builder $q, string $kelompok) => $q->whereHas('category', fn (Builder $c) => $c->where('kelompok', $kelompok)))),
                SelectFilter::make('numbering_type')
                    ->label('Metode Penomoran')
                    ->options([
                        LetterNumber::NUMBERING_AUTO   => 'Otomatis',
                        LetterNumber::NUMBERING_MANUAL => 'Manual',
                    ]),
                SelectFilter::make('tahun')
                    ->label('Tahun')
                    ->options(fn () => collect(range(now()->year, now()->year - 4))->mapWithKeys(fn ($y) => [$y => $y])->all())
                    ->query(fn (Builder $q, array $data) => $q->when($data['value'], fn ($q, $year) => $q->whereYear('tanggal_surat', $year))),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('isiDokumen')
                        ->label('Isi Dokumen')
                        ->icon('heroicon-m-document-plus')
                        ->color('primary')
                        ->visible(fn (LetterNumber $record): bool => ! $record->isMasked && ! $record->document && ! $record->agenda && (auth()->user()?->can('create', Document::class) ?? false))
                        ->url(fn (LetterNumber $record): string => DocumentResource::getUrl('create', ['nomor_surat' => $record->id])),
                    Action::make('lihatDokumen')
                        ->label('Lihat Dokumen')
                        ->icon('heroicon-m-eye')
                        ->color('gray')
                        ->visible(fn (LetterNumber $record): bool => ! $record->isMasked && $record->document !== null && $record->document->trashed() === false)
                        ->url(fn (LetterNumber $record): string => DocumentResource::getUrl('view', ['record' => $record->document])),
                    Action::make('lihatKegiatan')
                        ->label('Lihat Kegiatan')
                        ->icon('heroicon-m-megaphone')
                        ->color('gray')
                        ->visible(fn (LetterNumber $record): bool => $record->agenda !== null)
                        ->url(fn (LetterNumber $record): string => AgendaResource::getUrl('view', ['record' => $record->agenda])),
                    Action::make('ubahTujuan')
                        ->label(fn (LetterNumber $record): string => auth()->user()?->can('updateJudul', $record) ? 'Ubah Data Surat' : 'Ubah Tujuan')
                        ->icon('heroicon-m-pencil-square')
                        ->color('warning')
                        ->visible(fn (LetterNumber $record): bool => auth()->user()?->can('updatePerihal', $record) ?? false)
                        ->modalHeading(fn (LetterNumber $record): string => "Ubah Data Surat: {$record->nomor}")
                        ->modalWidth('lg')
                        ->modalSubmitActionLabel('Simpan Perubahan')
                        ->form(fn (LetterNumber $record): array => [
                            TextInput::make('nomor_display')
                                ->label('Nomor Dokumen')
                                ->default($record->nomor)
                                ->disabled(),
                            TextInput::make('judul_surat')
                                ->label('Judul Dokumen')
                                ->default($record->judul_surat)
                                ->required()
                                ->maxLength(255)
                                ->disabled(! auth()->user()?->can('updateJudul', $record)),
                            Textarea::make('tujuan')
                                ->label('Tujuan')
                                ->default($record->tujuan)
                                ->placeholder('Masukkan tujuan surat...')
                                ->rows(3)
                                ->maxLength(255)
                                // Nomor lama belum punya tujuan, jadi judulnya tetap bisa diperbaiki tanpa mengisinya.
                                ->required(filled($record->tujuan) || ! auth()->user()?->can('updateJudul', $record)),
                            Textarea::make('deskripsi')
                                ->label('Deskripsi')
                                ->default($record->deskripsi)
                                ->rows(3)
                                ->visible(auth()->user()?->can('updateJudul', $record) ?? false),
                        ])
                        ->action(function (LetterNumber $record, array $data): void {
                            $record->updateHeading($data);

                            Notification::make()
                                ->title('Data Surat Berhasil Diperbarui')
                                ->body("Data surat untuk nomor {$record->nomor} telah diperbarui.")
                                ->success()
                                ->send();
                        }),
                    DeleteAction::make()
                        ->label('Hapus')
                        ->modalHeading('Hapus Nomor Dokumen')
                        ->modalDescription(fn (LetterNumber $record) => "Apakah Anda yakin ingin menghapus nomor dokumen {$record->nomor}? Nomor ini belum digunakan oleh dokumen apa pun.")
                        ->modalSubmitActionLabel('Ya, Hapus Nomor')
                        ->visible(fn (LetterNumber $record): bool => auth()->user()?->can('delete', $record) ?? false)
                        ->before(function (LetterNumber $record): void {
                            app(LetterNumberService::class)->rewindCounterFor($record);
                        })
                        ->successNotificationTitle('Nomor dokumen berhasil dihapus'),
                ])
                ->tooltip('Menu Aksi')
                ->icon('heroicon-m-ellipsis-vertical'),
            ])
            ->emptyStateHeading('Belum ada nomor dokumen')
            ->emptyStateDescription('Ambil nomor dokumen dulu, lalu isi dokumen resminya ke nomor tersebut.');
    }

    /** Kolom isi nomor: user lain hanya melihatnya di tab "Diambil saya", yang semua barisnya miliknya. */
    private static function showsContent(mixed $livewire): bool
    {
        return (auth()->user()?->readsAllLetterNumbers() ?? false)
            || data_get($livewire, 'activeTab') === 'saya';
    }

    public static function jenisBadge(JenisSurat $jenis): HtmlString
    {
        ['bg' => $bg, 'text' => $text] = $jenis->warna();

        return new HtmlString(sprintf(
            '<span class="dcms-jenis-badge" style="--jb-bg:%s;--jb-text:%s" title="%s">%s</span>',
            $bg,
            $text,
            e($jenis->label()),
            e($jenis->value),
        ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLetterNumbers::route('/'),
        ];
    }
}
