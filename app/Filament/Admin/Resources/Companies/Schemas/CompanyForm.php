<?php

namespace App\Filament\Admin\Resources\Companies\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CompanyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama Perusahaan')
                    ->required(),
                TextInput::make('code')
                    ->label('Kode')
                    ->required(),
                Select::make('nomor_digit')
                    ->label('Digit Nomor Urut')
                    ->helperText('Panjang nomor urut surat/dokumen, mis. 3 → 001, 4 → 0001.')
                    ->options([3 => '3 digit (001)', 4 => '4 digit (0001)'])
                    ->default(3)
                    ->required(),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->required(),
            ]);
    }
}
