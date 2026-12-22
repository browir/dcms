<?php

namespace App\Filament\Portal\Resources\Letters;

use App\Filament\Admin\Resources\IncomingLetters\IncomingLetterResource;
use App\Filament\Portal\Resources\Letters\Pages\CreateLetter;
use App\Filament\Portal\Resources\Letters\Pages\ListLetters;
use App\Filament\Portal\Resources\Letters\Pages\ViewLetter;
use App\Models\IncomingLetter;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Portal pengirim eksternal: upload surat & pantau tindak lanjutnya. Hanya surat milik sendiri. */
class LetterResource extends Resource
{
    protected static ?string $model = IncomingLetter::class;

    protected static ?string $slug = 'surat';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $navigationLabel = 'Surat Saya';

    protected static ?string $modelLabel = 'Surat';

    protected static ?string $pluralModelLabel = 'Surat Saya';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->access()->with('company:id,name');
    }

    /**
     * Upload lewat portal tidak memakai izin Create:IncomingLetter (itu akses seluruh perusahaan).
     * Lihat: IncomingLetterPolicy (View dibatasi scopeAccess → submitted_by). Ubah/hapus tidak boleh.
     */
    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        /** @var User|null $user */
        $user = Auth::user();
        $external = (bool) $user?->is_external;

        $allowed = match ($action) {
            'viewAny', 'create' => $external,
            'view' => $external && $record instanceof IncomingLetter && $user->can('view', $record),
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }

    /** Kolom isian surat; dipakai saat upload dan saat perbaikan surat yang dikembalikan. */
    public static function letterFields(bool $fileRequired = true): array
    {
        return [
            TextInput::make('nomor_surat')->label('Nomor Surat')->required()->maxLength(255),
            DatePicker::make('tanggal_surat')->label('Tanggal Surat')->native(false)->displayFormat('d M Y')->maxDate(today())->required(),
            TextInput::make('perihal')->label('Perihal')->required()->maxLength(255)->columnSpanFull(),
            Select::make('sifat')->label('Sifat')->options(IncomingLetter::SIFAT)->default('biasa')->native(false)->required(),
            Textarea::make('ringkasan')->label('Ringkasan Isi (opsional)')->rows(3)->maxLength(2000)->columnSpanFull(),
            FileUpload::make('file_path')
                ->label('File Surat')
                ->disk('documents')
                ->directory('surat-masuk/portal')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                ->maxSize(10240)
                ->required($fileRequired)
                ->helperText('PDF/JPG/PNG, maks. 10 MB.'.($fileRequired ? '' : ' Kosongkan bila file tidak diganti.'))
                ->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Surat')
                ->description('Surat akan diverifikasi sekretariat sebelum diteruskan ke Direktur.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('company_id')
                        ->label('Ditujukan ke')
                        ->helperText('Pilih perusahaan tujuan surat (induk atau anak perusahaan).')
                        ->options(fn (): array => Auth::user()?->sendableCompanyOptions() ?? [])
                        ->default(function (): ?int {
                            $options = Auth::user()?->sendableCompanyOptions() ?? [];

                            return count($options) === 1 ? (int) array_key_first($options) : null;
                        })
                        ->searchable()
                        ->native(false)
                        ->required()
                        ->columnSpanFull(),
                    ...self::letterFields(),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('tracking_code')->label('Kode Lacak')->weight('bold')->fontFamily('mono')->copyable(),
                    TextEntry::make('status')->label('Status')->badge()
                        ->formatStateUsing(fn (string $state): string => IncomingLetter::STATUS[$state] ?? $state)
                        ->color(fn (string $state): string => IncomingLetterResource::statusColor($state)),
                    TextEntry::make('nomor_agenda')->label('Nomor Agenda')->fontFamily('mono')->placeholder('Terbit setelah diterima'),
                    TextEntry::make('company.name')->label('Ditujukan ke'),
                    TextEntry::make('nomor_surat')->label('Nomor Surat'),
                    TextEntry::make('tanggal_surat')->label('Tanggal Surat')->date('d M Y'),
                    TextEntry::make('perihal')->label('Perihal')->columnSpanFull(),
                    TextEntry::make('return_reason')
                        ->label(fn (IncomingLetter $record): string => $record->status === IncomingLetter::STATUS_DITOLAK ? 'Alasan ditolak' : 'Perlu diperbaiki')
                        ->color('danger')
                        ->visible(fn (IncomingLetter $record): bool => in_array($record->status, [IncomingLetter::STATUS_DIKEMBALIKAN, IncomingLetter::STATUS_DITOLAK], true))
                        ->columnSpanFull(),
                    TextEntry::make('completion_note')->label('Hasil Tindak Lanjut')
                        ->visible(fn (IncomingLetter $record): bool => filled($record->completion_note))
                        ->columnSpanFull(),
                ]),
            Section::make('Riwayat & Tindak Lanjut')
                ->icon('heroicon-o-clock')
                ->columnSpanFull()
                ->schema([
                    ViewEntry::make('timeline')
                        ->hiddenLabel()
                        ->view('filament.infolists.incoming-letter-timeline', ['public' => true]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('perihal')->label('Perihal')->description(fn (IncomingLetter $r): ?string => $r->nomor_surat)->searchable(['perihal', 'nomor_surat', 'tracking_code'])->wrap(),
                TextColumn::make('tracking_code')->label('Kode Lacak')->fontFamily('mono')->visibleFrom('md'),
                TextColumn::make('created_at')->label('Dikirim')->date('d M Y')->sortable()->visibleFrom('md'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => IncomingLetter::STATUS[$state] ?? $state)
                    ->color(fn (string $state): string => IncomingLetterResource::statusColor($state)),
            ])
            ->recordActions([ViewAction::make()])
            ->recordUrl(fn (IncomingLetter $record): string => static::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada surat')
            ->emptyStateDescription('Klik "Kirim Surat" untuk mengupload surat Anda.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLetters::route('/'),
            'create' => CreateLetter::route('/kirim'),
            'view' => ViewLetter::route('/{record}'),
        ];
    }
}
