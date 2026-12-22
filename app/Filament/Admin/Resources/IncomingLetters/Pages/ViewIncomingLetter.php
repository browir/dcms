<?php

namespace App\Filament\Admin\Resources\IncomingLetters\Pages;

use App\Filament\Admin\Resources\IncomingLetters\IncomingLetterResource;
use App\Models\Company;
use App\Models\IncomingLetter;
use App\Models\User;
use App\Services\IncomingLetterWorkflow;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;

class ViewIncomingLetter extends ViewRecord
{
    protected static string $resource = IncomingLetterResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        /** @var User $user */
        $user = Auth::user();
        /** @var IncomingLetter $letter */
        $letter = $this->getRecord();
        // Dibuka anggota unit tujuan → status "Sudah dibaca".
        $letter->markReadBy($user);
        // Disposisi untuk user ini ditandai sudah dibaca.
        $letter->dispositions()->where('to_user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);

        // ── Catat aktivitas melihat surat masuk ke audit log ─────────────────
        activity('surat_masuk')
            ->performedOn($letter)
            ->causedBy($user)
            ->withProperties([
                'nomor_agenda' => $letter->nomor_agenda,
                'perihal'      => $letter->perihal,
                'pengirim'     => $letter->pengirim,
                'ip'           => request()->ip(),
                'user_agent'   => request()->userAgent(),
            ])
            ->event('viewed')
            ->log('Melihat surat masuk');
    }

    public function getTitle(): string
    {
        return $this->getRecord()->perihal;
    }

    public function getSubheading(): ?string
    {
        /** @var IncomingLetter $letter */
        $letter = $this->getRecord();

        return ($letter->nomor_agenda ?? $letter->tracking_code)." · dari {$letter->pengirim}";
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /** Pencatat surat (sekretariat) perusahaan surat ini, atau admin global. */
    private function isSecretary(): bool
    {
        $user = $this->user();

        if ($user->hasRole('super_admin') || $user->can('view_all_companies_data')) {
            return true;
        }

        return $user->can('Create:IncomingLetter') && $user->company_id === $this->getRecord()->company_id;
    }

    private function workflow(): IncomingLetterWorkflow
    {
        return app(IncomingLetterWorkflow::class);
    }

    private function done(string $title): void
    {
        Notification::make()->title($title)->success()->send();
        $this->getRecord()->refresh();
        $this->refreshFormData(array_keys($this->getRecord()->getAttributes()));
    }

    private function statusIs(array $statuses): bool
    {
        return in_array($this->getRecord()->status, $statuses, true);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('file')
                ->label('Buka Scan Surat')
                ->icon('heroicon-m-paper-clip')
                ->color('gray')
                ->visible(fn (IncomingLetter $record): bool => filled($record->file_path))
                ->url(fn (IncomingLetter $record): string => route('surat-masuk.file', $record), shouldOpenInNewTab: true),

            /* ── Sekretariat: verifikasi surat dari portal ── */
            Action::make('accept')
                ->label('Terima Surat')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => $this->isSecretary() && $this->statusIs([IncomingLetter::STATUS_DIAJUKAN]))
                ->requiresConfirmation()
                ->modalDescription('Nomor agenda surat masuk akan diterbitkan dan pengirim diberi tahu.')
                ->action(function (IncomingLetter $record): void {
                    $this->workflow()->accept($record, $this->user());
                    $this->done("Surat diterima: {$record->nomor_agenda}");
                }),

            Action::make('return')
                ->label('Kembalikan')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->visible(fn (): bool => $this->isSecretary() && $this->statusIs([IncomingLetter::STATUS_DIAJUKAN]))
                ->modalHeading('Kembalikan ke Pengirim')
                ->schema([
                    Textarea::make('reason')->label('Yang perlu diperbaiki')->required()->rows(3),
                ])
                ->action(function (IncomingLetter $record, array $data): void {
                    $this->workflow()->returnToSender($record, $this->user(), $data['reason']);
                    $this->done('Surat dikembalikan ke pengirim');
                }),

            Action::make('dispatch_director')
                ->label('Disposisi ke Direktur')
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->visible(fn (): bool => $this->isSecretary() && $this->statusIs(IncomingLetterWorkflow::DISPATCHABLE))
                ->modalWidth('lg')
                ->modalHeading('Disposisi ke Direktur')
                ->fillForm(fn (IncomingLetter $record): array => ['company_id' => $record->company_id])
                ->schema([
                    Select::make('company_id')
                        ->label('Perusahaan')
                        ->options(fn (): array => Company::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('director_id', null))
                        ->required(),
                    Select::make('director_id')
                        ->label('Direktur')
                        ->options(fn (Get $get): array => IncomingLetterWorkflow::directorOptions($get('company_id')))
                        ->native(false)
                        ->required()
                        ->helperText('Hanya user dengan peran Direktur di perusahaan terpilih.'),
                    Textarea::make('instruksi')->label('Catatan untuk Direktur (internal)')->rows(3),
                ])
                ->action(function (IncomingLetter $record, array $data): void {
                    $director = User::findOrFail($data['director_id']);
                    $this->workflow()->dispatchToDirector($record, $this->user(), $director, $data['instruksi'] ?? null);
                    $this->done("Surat didisposisikan ke {$director->name}");
                }),

            /* ── Direktur: tanggapi & tunjuk PIC ── */
            Action::make('assign_pic')
                ->label(fn (IncomingLetter $record): string => $record->status === IncomingLetter::STATUS_DISPOSISI_DIREKTUR ? 'Tanggapi & Tunjuk PIC' : 'Tambah PIC')
                ->icon('heroicon-o-user-plus')
                ->color('primary')
                ->visible(fn (IncomingLetter $record): bool => ($record->isDirector($this->user()) || $this->user()->hasRole('super_admin'))
                    && $this->statusIs(IncomingLetterWorkflow::PIC_ASSIGNABLE))
                ->modalWidth('lg')
                ->modalHeading('Tanggapi & Tunjuk PIC')
                ->schema([
                    Textarea::make('tanggapan')->label('Tanggapan Direktur')->rows(3),
                    Toggle::make('tanggapan_publik')
                        ->label('Tampilkan tanggapan ke pengirim')
                        ->visible(fn (IncomingLetter $record): bool => $record->isPortal())
                        ->default(false),
                    Select::make('pic_ids')
                        ->label('PIC')
                        ->multiple()
                        ->options(fn (IncomingLetter $record): array => IncomingLetterWorkflow::picOptions($record->director ?? $this->user()))
                        ->searchable()
                        ->required()
                        ->helperText('PIC langsung mendapat notifikasi.'),
                    Textarea::make('instruksi')->label('Instruksi untuk PIC')->rows(3),
                    DatePicker::make('due_date')->label('Tenggat')->native(false)->minDate(today()),
                ])
                ->action(function (IncomingLetter $record, array $data): void {
                    $pics = $this->workflow()->assignPic(
                        $record,
                        $record->director ?? $this->user(),
                        $data['pic_ids'],
                        $data['tanggapan'] ?? null,
                        $data['instruksi'] ?? null,
                        $data['due_date'] ?? null,
                        (bool) ($data['tanggapan_publik'] ?? false),
                    );
                    $this->done('PIC ditunjuk: '.$pics->pluck('name')->join(', '));
                }),

            /* ── PIC: progres & selesai ── */
            Action::make('progress')
                ->label('Catat Progres')
                ->icon('heroicon-o-pencil-square')
                ->color('info')
                ->visible(fn (IncomingLetter $record): bool => ($record->isPic($this->user()) || $record->isDirector($this->user()))
                    && $this->statusIs([IncomingLetter::STATUS_DITINDAKLANJUTI, IncomingLetter::STATUS_DIPROSES]))
                ->schema([
                    Textarea::make('note')->label('Progres')->required()->rows(3),
                    Toggle::make('public')
                        ->label('Tampilkan ke pengirim')
                        ->visible(fn (IncomingLetter $record): bool => $record->isPortal())
                        ->default(true),
                ])
                ->action(function (IncomingLetter $record, array $data): void {
                    $this->workflow()->addProgress($record, $this->user(), $data['note'], (bool) ($data['public'] ?? false));
                    $this->done('Progres dicatat');
                }),

            Action::make('complete')
                ->label('Tandai Selesai')
                ->icon('heroicon-m-check-circle')
                ->color('success')
                ->authorize('complete')
                ->modalHeading('Tandai Selesai')
                ->modalDescription('Surat sudah ditindaklanjuti.')
                ->schema([
                    Textarea::make('note')
                        ->label('Hasil tindak lanjut')
                        ->required(fn (IncomingLetter $record): bool => $record->isPortal())
                        ->helperText(fn (IncomingLetter $record): ?string => $record->isPortal() ? 'Ditampilkan ke pengirim surat.' : null)
                        ->rows(3),
                ])
                ->action(function (IncomingLetter $record, array $data): void {
                    $this->workflow()->complete($record, $this->user(), $data['note'] ?? null);
                    $this->done('Surat masuk ditandai selesai');
                }),

            \App\Support\PanduanSuratMasukAction::make(
                \App\Support\PanduanSuratMasukAction::INTERNAL,
                \App\Filament\Admin\Pages\PanduanSuratMasuk::getUrl(),
            )->iconButton()->tooltip('Panduan Surat Masuk'),

            ActionGroup::make([
                /* ── Teruskan ke orang (Disposisi Manual) ── */
                Action::make('forward')
                    ->label('Teruskan ke...')
                    ->icon('heroicon-o-arrow-right-circle')
                    ->visible(fn (IncomingLetter $record): bool => ! $record->isFinal()
                        && ! $this->statusIs([IncomingLetter::STATUS_DIAJUKAN, IncomingLetter::STATUS_DIKEMBALIKAN]))
                    ->modalWidth('lg')
                    ->modalHeading('Teruskan Surat Masuk')
                    ->modalDescription('Orang yang dipilih mendapat notifikasi dan dapat melihat surat ini.')
                    ->modalSubmitActionLabel('Teruskan Sekarang')
                    ->schema([
                        Select::make('recipient_id')
                            ->label('Teruskan ke')
                            ->placeholder('Cari nama atau jabatan...')
                            ->options(function (): array {
                                $auth = $this->user();
                                $companyId = (! $auth->hasRole('super_admin') && ! $auth->can('view_all_companies_data'))
                                    ? $auth->company_id
                                    : null;

                                return IncomingLetter::recipientOptions($auth->id, $companyId);
                            })
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->required(),
                        Textarea::make('notes')
                            ->label('Catatan / Disposisi (Opsional)')
                            ->placeholder('Contoh: Mohon ditindaklanjuti, Harap diproses sesuai SOP...')
                            ->rows(3),
                    ])
                    ->action(function (IncomingLetter $record, array $data): void {
                        $recipient = User::findOrFail($data['recipient_id']);
                        $record->forwardTo($recipient, $this->user(), $data['notes'] ?? null);
                        $this->done("Surat masuk telah diteruskan ke {$recipient->name}.");
                    }),

                Action::make('reject')
                    ->label('Tolak Surat')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (IncomingLetter $record): bool => $record->isPortal() && $this->isSecretary()
                        && $this->statusIs([IncomingLetter::STATUS_DIAJUKAN, IncomingLetter::STATUS_DIKEMBALIKAN, IncomingLetter::STATUS_DITERIMA]))
                    ->schema([
                        Textarea::make('reason')->label('Alasan penolakan')->required()->rows(3),
                    ])
                    ->action(function (IncomingLetter $record, array $data): void {
                        $this->workflow()->reject($record, $this->user(), $data['reason']);
                        $this->done('Surat ditolak');
                    }),

                EditAction::make()->color('gray'),
            ])->label('Lainnya')->button()->color('gray'),
        ];
    }
}
