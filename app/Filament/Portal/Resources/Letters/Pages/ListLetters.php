<?php

namespace App\Filament\Portal\Resources\Letters\Pages;

use App\Filament\Portal\Resources\Letters\LetterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLetters extends ListRecords
{
    protected static string $resource = LetterResource::class;

    protected ?string $subheading = 'Surat yang Anda kirim dan status tindak lanjutnya.';

    protected function getHeaderActions(): array
    {
        return [
            \App\Support\PanduanSuratMasukAction::make(\App\Support\PanduanSuratMasukAction::EXTERNAL, \App\Filament\Portal\Pages\Panduan::getUrl()),
            CreateAction::make()->label('Kirim Surat')->icon('heroicon-m-arrow-up-tray'),
        ];
    }
}
