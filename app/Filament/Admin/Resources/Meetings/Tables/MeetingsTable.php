<?php

namespace App\Filament\Admin\Resources\Meetings\Tables;

use App\Filament\Admin\Resources\Meetings\MeetingResource;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MeetingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'creator:id,name',
                'notulis:id,name',
                'participants' => fn ($q) => $q->select('users.id', 'users.name', 'users.avatar_url'),
            ]))
            ->columns([
                // Satu kolom kartu (desktop & mobile) dalam grid
                Stack::make([
                    TextColumn::make('date_time')
                        ->label('Tanggal & Waktu')
                        ->searchable(['title', 'location'])
                        ->view('filament.tables.columns.meeting-card'),
                ]),
            ])
            ->contentGrid([
                'md' => 2,
                'xl' => 3,
            ])
            ->recordUrl(fn ($record) => MeetingResource::getUrl('view', ['record' => $record]))
            ->defaultSort('date_time', 'desc')
            ->searchPlaceholder('Cari judul atau lokasi rapat…')
            // Kelipatan 2 & 3 agar baris grid (md: 2 kolom, xl: 3 kolom) selalu penuh
            ->paginated([12, 24, 48])
            ->defaultPaginationPageOption(12)
            ->emptyStateIcon(fn ($livewire): string => match ($livewire->activeTab ?? null) {
                'hari_ini' => 'heroicon-o-sun',
                'perlu_notulen' => 'heroicon-o-document-check',
                'batal' => 'heroicon-o-x-circle',
                'berakhir' => 'heroicon-o-check-badge',
                default => 'heroicon-o-calendar-days',
            })
            ->emptyStateHeading(fn ($livewire): string => match ($livewire->activeTab ?? null) {
                'hari_ini' => 'Tidak ada rapat hari ini',
                'terjadwal' => 'Belum ada rapat mendatang',
                'undangan' => 'Belum ada rapat yang melibatkan Anda',
                'perlu_notulen' => 'Semua notulen sudah lengkap',
                'berakhir' => 'Belum ada rapat yang selesai',
                'batal' => 'Tidak ada rapat yang dibatalkan',
                default => 'Belum ada rapat',
            })
            ->emptyStateDescription(fn ($livewire): string => match ($livewire->activeTab ?? null) {
                'hari_ini' => 'Jadwal Anda kosong hari ini. Buat rapat baru atau lihat rapat mendatang.',
                'undangan' => 'Rapat tempat Anda menjadi pembuat, notulis, atau peserta akan muncul di sini.',
                'perlu_notulen' => 'Tidak ada rapat selesai yang masih menunggu notulen.',
                'batal' => 'Rapat yang dibatalkan akan tercatat di sini.',
                default => 'Coba ubah filter atau kata kunci pencarian, atau buat rapat baru.',
            })
            ->emptyStateActions([
                CreateAction::make()
                    ->label('Tambah Rapat')
                    ->icon('heroicon-o-plus')
                    ->createAnother(false),
            ])
            ->filters([
                Filter::make('is_invited')
                    ->label('Rapat Undangan Saya')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('participants', fn ($q) => $q->where('users.id', auth()->id()))),
                SelectFilter::make('status')->label('Status')->native(false)->options([
                    'scheduled' => 'Terjadwal',
                    'completed' => 'Selesai',
                    'cancelled' => 'Batal',
                ]),
                SelectFilter::make('company_id')
                    ->label('Perusahaan')
                    ->relationship('company', 'name')
                    ->native(false)
                    ->visible(fn () => auth()->user()->hasRole('super_admin')),
                SelectFilter::make('meeting_location_id')
                    ->label('Ruangan')
                    ->relationship('meetingLocation', 'name')
                    ->preload()
                    ->native(false),
                Filter::make('date_filter')
                    ->label('Periode')
                    ->schema([
                        DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                        DatePicker::make('date_until')->label('Sampai')->native(false),
                    ])
                    ->columns(2)
                    ->columnSpan(2)
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['date_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('date_time', '>=', $date),
                            )
                            ->when(
                                $data['date_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('date_time', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['date_from'] ?? null) {
                            $indicators[] = 'Mulai: '.Carbon::parse($data['date_from'])->translatedFormat('d M Y');
                        }
                        if ($data['date_until'] ?? null) {
                            $indicators[] = 'Sampai: '.Carbon::parse($data['date_until'])->translatedFormat('d M Y');
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning'),
                Action::make('viewNotulen')
                    ->label('Hasil Notulen')
                    ->color('success')
                    ->icon('heroicon-o-document')
                    ->visible(fn ($record) => ! empty($record->file_path) &&
                        (auth()->user()->hasRole(['super_admin', 'Sekretaris']) ||
                         $record->created_by === auth()->id() ||
                         $record->participants->contains('id', auth()->id()))
                    )
                    ->url(fn ($record) => route('notulen.view', $record))
                    ->openUrlInNewTab(),
                // Aksi jarang dipakai & berisiko (batal) di menu, agar footer kartu satu baris
                ActionGroup::make([
                    Action::make('undanganPdf')
                        ->label('Unduh Undangan (PDF)')
                        ->color('gray')
                        ->icon('heroicon-o-envelope')
                        ->url(fn ($record) => route('rapat.undangan', $record->id))
                        ->openUrlInNewTab(),
                    Action::make('cancel')
                        ->label('Batalkan Rapat')
                        ->color('danger')
                        ->icon('heroicon-o-x-circle')
                        ->requiresConfirmation()
                        ->modalIcon('heroicon-o-exclamation-triangle')
                        ->modalHeading('Batalkan Rapat')
                        ->modalDescription('Apakah Anda yakin ingin membatalkan rapat ini? Tindakan ini tidak dapat dibatalkan.')
                        ->modalSubmitActionLabel('Ya, Batalkan')
                        ->modalCancelActionLabel('Tidak')
                        ->visible(fn ($record) => in_array($record->status, ['terjadwal', 'scheduled']) &&
                            (auth()->user()->hasRole(['super_admin', 'Sekretaris']) || $record->created_by === auth()->id())
                        )
                        ->action(function ($record) {
                            $record->update([
                                'status' => 'cancelled',
                            ]);

                            Notification::make()
                                ->title('Meeting berhasil dibatalkan')
                                ->success()
                                ->send();
                        }),
                ])
                    ->label('Lainnya')
                    ->tooltip('Aksi lainnya')
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->extraAttributes(['class' => 'mcard-more-btn']),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
