<?php

namespace App\Filament\Admin\Resources\ExternalSenders\Pages;

use App\Filament\Admin\Resources\ExternalSenders\ExternalSenderResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageExternalSenders extends ManageRecords
{
    protected static string $resource = ExternalSenderResource::class;

    protected ?string $subheading = 'Akun untuk pihak luar yang mengirim surat lewat portal /portal.';

    protected function getHeaderActions(): array
    {
        $portal = url('/portal');

        return [
            \Filament\Actions\Action::make('copy_portal_link')
                ->label('Salin Link Portal')
                ->icon('heroicon-m-link')
                ->color('gray')
                ->modalHeading('Link Portal Pengirim')
                ->modalDescription('Kirim link ini ke pengirim bersama nama pengguna dan kata sandinya.')
                ->modalWidth('lg')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('portal_link')
                        ->label('Alamat login portal')
                        ->state($portal)
                        ->fontFamily('mono')
                        ->weight('bold')
                        ->copyable()
                        ->copyMessage('Link disalin')
                        ->helperText('Klik link di atas untuk menyalin.'),
                ])
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup'),
            CreateAction::make()
                ->label('Buat Akun')
                ->icon('heroicon-m-user-plus')
                ->mutateDataUsing(function (array $data): array {
                    // Simpan kata sandi polos sementara untuk ditampilkan sekali ke sekre.
                    $this->plainPassword = $data['password'] ?? null;

                    return ExternalSenderResource::lockCompany($data);
                })
                ->after(function (User $record): void {
                    ExternalSenderResource::afterCreate($record);

                    Notification::make()
                        ->title('Akun pengirim dibuat')
                        ->body("Login: ".url('/portal')."\nPengguna: {$record->username}\nKata sandi: {$this->plainPassword}")
                        ->success()
                        ->persistent()
                        ->send();
                    $this->plainPassword = null;
                })
                ->successNotification(null),
        ];
    }

    /** Non-publik: tidak ikut dikirim ke browser sebagai state Livewire. */
    protected ?string $plainPassword = null;
}
