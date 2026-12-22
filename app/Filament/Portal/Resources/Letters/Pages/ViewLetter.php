<?php

namespace App\Filament\Portal\Resources\Letters\Pages;

use App\Filament\Portal\Resources\Letters\LetterResource;
use App\Models\IncomingLetter;
use App\Models\User;
use App\Services\IncomingLetterWorkflow;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewLetter extends ViewRecord
{
    protected static string $resource = LetterResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->perihal;
    }

    protected function getHeaderActions(): array
    {
        return [
            \App\Support\PanduanSuratMasukAction::make(\App\Support\PanduanSuratMasukAction::EXTERNAL, \App\Filament\Portal\Pages\Panduan::getUrl())
                ->iconButton()->tooltip('Panduan'),
            Action::make('file')
                ->label('Lihat File')
                ->icon('heroicon-m-paper-clip')
                ->color('gray')
                ->visible(fn (IncomingLetter $record): bool => filled($record->file_path))
                ->url(fn (IncomingLetter $record): string => route('surat-masuk.file', $record), shouldOpenInNewTab: true),

            Action::make('resubmit')
                ->label('Perbaiki & Ajukan Ulang')
                ->icon('heroicon-m-arrow-path')
                ->color('warning')
                ->visible(fn (IncomingLetter $record): bool => $record->status === IncomingLetter::STATUS_DIKEMBALIKAN)
                ->modalHeading('Perbaiki Surat')
                ->modalDescription(fn (IncomingLetter $record): string => 'Catatan sekretariat: '.$record->return_reason)
                ->fillForm(fn (IncomingLetter $record): array => $record->only(['nomor_surat', 'tanggal_surat', 'perihal', 'sifat', 'ringkasan']))
                ->schema(LetterResource::letterFields(fileRequired: false))
                ->modalSubmitActionLabel('Ajukan Ulang')
                ->action(function (IncomingLetter $record, array $data): void {
                    /** @var User $user */
                    $user = Auth::user();
                    app(IncomingLetterWorkflow::class)->resubmit($record, $user, $data);
                    Notification::make()->title('Surat diajukan ulang')->success()->send();
                    $this->refreshFormData(['status', 'return_reason']);
                }),
        ];
    }
}
