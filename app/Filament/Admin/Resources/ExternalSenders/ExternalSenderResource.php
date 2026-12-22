<?php

namespace App\Filament\Admin\Resources\ExternalSenders;

use App\Filament\Admin\Resources\ExternalSenders\Pages\ManageExternalSenders;
use App\Models\Company;
use App\Models\User;
use App\Support\RoleAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Akun pengirim surat eksternal, dibuat sekretariat (pemegang izin Create:IncomingLetter).
 * Akun bisa mengirim ke beberapa perusahaan (allowed_company_ids, kosong = semua); company_id =
 * perusahaan pengelola akun. Hanya bisa login ke /portal.
 */
class ExternalSenderResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'pengirim-eksternal';

    protected static string|UnitEnum|null $navigationGroup = 'Dokumen';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Pengirim Eksternal';

    protected static ?string $modelLabel = 'Pengirim Eksternal';

    protected static ?string $pluralModelLabel = 'Pengirim Eksternal';

    private static function actor(): ?User
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user;
    }

    private static function isGlobal(): bool
    {
        $user = self::actor();

        return (bool) ($user?->hasRole('super_admin') || $user?->can('view_all_companies_data'));
    }

    /** Tidak memakai UserPolicy: sekretariat cukup izin Create:IncomingLetter. */
    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $user = self::actor();
        $allowed = (bool) ($user && ! $user->is_external && ($user->can('Create:IncomingLetter') || $user->hasRole('super_admin')));

        $allowed = match ($action) {
            'viewAny', 'create' => $allowed,
            'view', 'update' => $allowed && $record instanceof User && $record->is_external
                && (self::isGlobal() || $record->company_id === $user?->company_id),
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('is_external', true)
            ->when(! self::isGlobal(), fn (Builder $q) => $q->where('company_id', self::actor()?->company_id ?? 0))
            ->with('company:id,name');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama Kontak')->required()->maxLength(255),
            TextInput::make('instansi')->label('Instansi')->required()->maxLength(255),
            TextInput::make('email')->label('Email')->email()->required()->maxLength(255)
                ->unique(table: 'users', column: 'email', ignoreRecord: true)
                ->helperText('Notifikasi perkembangan surat dikirim ke email ini.'),
            TextInput::make('phone')->label('No. WhatsApp')->tel()->maxLength(30),
            TextInput::make('username')->label('Nama Pengguna')->required()->maxLength(50)
                ->alphaDash()
                ->unique(table: 'users', column: 'username', ignoreRecord: true)
                ->default(fn (): string => 'ext-'.Str::lower(Str::random(6))),
            TextInput::make('password')->label('Kata Sandi')
                ->password()->revealable()
                ->minLength(8)
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->default(fn (): string => Str::password(10, symbols: false))
                ->helperText(fn (string $operation): string => $operation === 'create'
                    ? 'Sampaikan nama pengguna & kata sandi ini ke pengirim.'
                    : 'Kosongkan bila tidak diganti.'),
            Select::make('allowed_company_ids')
                ->label('Boleh mengirim ke')
                ->multiple()
                ->options(fn (): array => Company::query()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Semua perusahaan')
                ->native(false)
                ->helperText('Pilih perusahaan tujuan (induk/anak perusahaan). Kosongkan = boleh ke semua perusahaan. Pengirim memilih tujuan saat upload.')
                ->columnSpanFull(),
            Select::make('company_id')
                ->label('Dikelola oleh')
                ->options(fn (): array => Company::query()->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => self::actor()?->company_id)
                ->disabled(fn (): bool => ! self::isGlobal())
                ->dehydrated()
                ->required()
                ->helperText('Sekretariat perusahaan ini yang mengurus akun (reset kata sandi, nonaktifkan).'),
            Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nama')->description(fn (User $r): ?string => $r->instansi)->searchable(['name', 'instansi', 'email', 'username']),
                TextColumn::make('username')->label('Pengguna')->fontFamily('mono')->visibleFrom('md'),
                TextColumn::make('email')->label('Email')->visibleFrom('lg'),
                TextColumn::make('allowed_company_ids')->label('Boleh mengirim ke')
                    ->state(fn (User $r): string => blank($r->allowed_company_ids)
                        ? 'Semua perusahaan'
                        : Company::query()->whereIn('id', $r->allowed_company_ids)->orderBy('name')->pluck('name')->join(', '))
                    ->wrap()
                    ->visibleFrom('md'),
                TextColumn::make('company.name')->label('Dikelola oleh')->visibleFrom('lg'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateDataUsing(fn (array $data): array => self::lockCompany($data)),
                Action::make('toggle')
                    ->label(fn (User $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (User $record): string => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check')
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => self::getAuthorizationResponse('update', $record)->allowed())
                    ->action(function (User $record): void {
                        $record->forceFill(['is_active' => ! $record->is_active])->save();
                        Notification::make()->title($record->is_active ? 'Akun diaktifkan' : 'Akun dinonaktifkan')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Belum ada akun pengirim eksternal')
            ->emptyStateDescription('Buat akun ketika pihak luar menghubungi sekretariat untuk mengirim surat.');
    }

    /** Sekre biasa tidak bisa memindah akun ke perusahaan lain; kolom identitas eksternal selalu dipaksa. */
    public static function lockCompany(array $data): array
    {
        if (! self::isGlobal()) {
            $data['company_id'] = self::actor()?->company_id;
        }
        // Kosong = semua perusahaan (disimpan NULL).
        $allowed = array_values(array_filter(array_map('intval', $data['allowed_company_ids'] ?? [])));
        $data['allowed_company_ids'] = $allowed ?: null;
        $data['is_external'] = true;
        $data['department_id'] = null;
        $data['unit_id'] = null;

        return $data;
    }

    public static function afterCreate(User $user): void
    {
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->syncRoles([RoleAccess::ensureExternalRole()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExternalSenders::route('/'),
        ];
    }
}
