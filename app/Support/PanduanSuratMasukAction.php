<?php

namespace App\Support;

use Filament\Actions\Action;

/**
 * Tombol "Panduan" di halaman Surat Masuk (admin & portal): membuka panel samping berisi
 * panduan bergambar (partial filament.partials.panduan-surat-masuk) tanpa pindah halaman.
 */
class PanduanSuratMasukAction
{
    public const INTERNAL = ['alur', 'sekre', 'direktur', 'pic', 'eksternal', 'faq'];

    public const EXTERNAL = ['alur', 'eksternal', 'faq'];

    /** @param  array<int, string>  $sections */
    public static function make(array $sections, ?string $fullPageUrl = null): Action
    {
        return Action::make('panduan')
            ->label('Panduan')
            ->icon('heroicon-o-question-mark-circle')
            ->color('gray')
            ->slideOver()
            ->modalWidth('6xl')
            ->modalHeading('Panduan Surat Masuk')
            ->modalDescription('Alur dan langkah-langkahnya, lengkap dengan gambar.')
            ->modalContent(view('filament.partials.panduan-surat-masuk', ['sections' => $sections]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->extraModalFooterActions($fullPageUrl ? [
                Action::make('panduan_full')
                    ->label('Buka sebagai halaman')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->color('gray')
                    ->url($fullPageUrl, shouldOpenInNewTab: true),
            ] : []);
    }
}
