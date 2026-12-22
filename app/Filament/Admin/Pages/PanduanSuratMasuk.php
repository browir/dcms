<?php

namespace App\Filament\Admin\Pages;

use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

/** Panduan alur surat masuk untuk sekretariat, direktur, dan PIC (serta gambaran sisi pengirim). */
class PanduanSuratMasuk extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = null;

    protected static string|\UnitEnum|null $navigationGroup = 'Dokumen';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Panduan Surat Masuk';

    protected static ?string $title = 'Panduan Surat Masuk';

    protected static ?string $slug = 'panduan-surat-masuk';

    protected string $view = 'filament.admin.pages.panduan-surat-masuk';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return (bool) $user?->can('ViewAny:IncomingLetter');
    }

    public function getSubheading(): ?string
    {
        return 'Cara memproses surat dari pihak luar: verifikasi, disposisi, penunjukan PIC, sampai selesai.';
    }
}
