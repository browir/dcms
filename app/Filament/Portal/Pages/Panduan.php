<?php

namespace App\Filament\Portal\Pages;

use Filament\Pages\Page;

/** Panduan portal untuk pengirim surat eksternal. */
class Panduan extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Panduan';

    protected static ?string $title = 'Panduan Mengirim Surat';

    protected static ?string $slug = 'panduan';

    protected string $view = 'filament.portal.pages.panduan';
}
