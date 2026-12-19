<?php

namespace App\Filament\Admin\Resources\Meetings\Pages;

use App\Filament\Admin\Resources\Meetings\MeetingResource;
use App\Models\Meeting;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;

class ViewMeeting extends ViewRecord
{
    protected static string $resource = MeetingResource::class;

    public function getTitle(): string
    {
        return 'Detail Rapat';
    }

    public function getSubheading(): ?string
    {
        return 'Ringkasan lengkap rapat, notulensi, dan dokumentasi.';
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('tutorial')
                ->label('Panduan')
                ->icon('heroicon-o-information-circle')
                ->color('info')
                ->modalHeading('Petunjuk Notulensi')
                ->modalWidth('4xl')
                ->modalContent(view('filament.tutorial-modal', ['image' => 'notulen.jpg']))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup'),
            \Filament\Actions\Action::make('view_notulensi_pdf')
                ->label('Lihat PDF Notulensi')
                ->icon('heroicon-o-document-text')
                ->color('success')
                ->url(fn ($record) => route('notulen.view', $record->id))
                ->openUrlInNewTab()
                ->visible(fn ($record) => filled($record->file_path)),
            Action::make('undangan_pdf')
                ->label('Undangan (PDF)')
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->url(fn (Meeting $record) => route('rapat.undangan', $record->id))
                ->openUrlInNewTab(),
            $this->attendanceAction(),
            Action::make('absensi_pdf')
                ->label('Absensi (PDF)')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('gray')
                ->url(fn (Meeting $record) => route('rapat.absensi', $record->id))
                ->openUrlInNewTab()
                ->visible(fn (Meeting $record) => $record->hasPresenceData()),
            EditAction::make()
                ->label('Ubah Rapat')
                ->icon('heroicon-o-pencil-square'),
        ];
    }
    /**
     * Absensi rapat oleh notulis. Hanya bisa diisi selama rapat berlangsung
     * (mulai s/d selesai + Meeting::ATTENDANCE_GRACE_MINUTES menit). Super admin boleh kapan saja.
     */
    protected function attendanceAction(): Action
    {
        $windowLabel = function (Meeting $record): string {
            [$start, $end] = $record->attendanceWindow();

            return 'Absensi dibuka '.$start->locale('id')->isoFormat('D MMM YYYY HH.mm').' – '.$end->format('H.i');
        };

        return Action::make('isi_absensi')
            ->label('Isi Absensi')
            ->icon('heroicon-o-user-group')
            ->color('success')
            ->visible(fn (Meeting $record): bool => $record->isAttendanceRecorder(auth()->user()))
            ->disabled(fn (Meeting $record): bool => ! $record->canRecordAttendance(auth()->user()))
            ->tooltip(fn (Meeting $record): ?string => $record->canRecordAttendance(auth()->user()) ? null : $windowLabel($record))
            ->modalHeading('Absensi Peserta Rapat')
            ->modalDescription(fn (Meeting $record): string => $windowLabel($record).' WITA.')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Simpan Absensi')
            ->fillForm(fn (Meeting $record): array => [
                'rows' => $record->participants()->with('unit')->orderBy('users.name')->get()
                    ->map(fn ($user) => [
                        'user_id' => $user->id,
                        'name' => $user->name.($user->unit?->name ? ' — '.$user->unit->name : ''),
                        'presence' => $user->pivot->presence,
                        'presence_note' => $user->pivot->presence_note,
                    ])->all(),
            ])
            ->schema([
                Select::make('set_all')
                    ->label('Isi semua peserta yang belum diabsen')
                    ->options(Meeting::PRESENCE_OPTIONS)
                    ->placeholder('Pilih untuk mengisi massal…')
                    ->native(false)
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        if (! $state) {
                            return;
                        }

                        $rows = collect($get('rows') ?? [])
                            ->map(fn (array $row) => [...$row, 'presence' => $row['presence'] ?: $state])
                            ->all();

                        $set('rows', $rows);
                        $set('set_all', null);
                    }),
                Repeater::make('rows')
                    ->hiddenLabel()
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->columns(12)
                    ->schema([
                        Hidden::make('user_id'),
                        TextInput::make('name')
                            ->label('Peserta')
                            ->disabled()
                            ->dehydrated(false)
                            ->columnSpan(5),
                        Select::make('presence')
                            ->label('Status')
                            ->options(Meeting::PRESENCE_OPTIONS)
                            ->placeholder('Belum diabsen')
                            ->native(false)
                            ->columnSpan(3),
                        TextInput::make('presence_note')
                            ->label('Keterangan')
                            ->maxLength(255)
                            ->columnSpan(4),
                    ]),
            ])
            ->action(function (Meeting $record, array $data): void {
                $user = auth()->user();

                // Cek ulang di server: jendela bisa saja sudah tertutup saat modal disimpan.
                if (! $record->canRecordAttendance($user)) {
                    Notification::make()
                        ->title('Absensi sudah ditutup')
                        ->body('Absensi hanya bisa diisi saat rapat berlangsung hingga '.Meeting::ATTENDANCE_GRACE_MINUTES.' menit setelah selesai.')
                        ->danger()
                        ->send();

                    return;
                }

                $participantIds = $record->participants()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
                $now = Carbon::now();
                $changed = 0;

                foreach ($data['rows'] ?? [] as $row) {
                    $userId = (int) ($row['user_id'] ?? 0);

                    if (! in_array($userId, $participantIds, true)) {
                        continue;
                    }

                    $presence = array_key_exists($row['presence'] ?? null, Meeting::PRESENCE_OPTIONS) ? $row['presence'] : null;

                    $record->participants()->updateExistingPivot($userId, [
                        'presence' => $presence,
                        'presence_note' => filled($row['presence_note'] ?? null) ? $row['presence_note'] : null,
                        'presence_at' => $presence ? $now : null,
                        'presence_by' => $presence ? $user->id : null,
                    ]);
                    $changed++;
                }

                activity()
                    ->performedOn($record)
                    ->causedBy($user)
                    ->log("Absensi rapat '{$record->title}' diperbarui ({$changed} peserta)");

                Notification::make()->title('Absensi tersimpan')->success()->send();
            });
    }
}
