<?php

namespace App\Filament\Admin\Resources\IncomingLetters\Pages;

use App\Filament\Admin\Resources\ExternalSenders\ExternalSenderResource;
use App\Filament\Admin\Resources\IncomingLetters\IncomingLetterResource;
use App\Models\IncomingLetter;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListIncomingLetters extends ListRecords
{
    protected static string $resource = IncomingLetterResource::class;

    protected ?string $subheading = 'Surat dari pihak luar: dicatat dengan nomor agenda masuk dan diteruskan ke unit tujuan.';

    protected function getHeaderActions(): array
    {
        return [
            \App\Support\PanduanSuratMasukAction::make(
                \App\Support\PanduanSuratMasukAction::INTERNAL,
                \App\Filament\Admin\Pages\PanduanSuratMasuk::getUrl(),
            ),
            // Khusus sekretariat: langsung buka form buat akun pengirim eksternal (?action=create).
            \Filament\Actions\Action::make('buat_akun_pengirim')
                ->label('Buat Akun Pengirim')
                ->icon('heroicon-m-user-plus')
                ->color('gray')
                ->visible(fn (): bool => ExternalSenderResource::canCreate())
                ->url(fn (): string => ExternalSenderResource::getUrl('index', ['action' => 'create'])),
            CreateAction::make()
                ->label('Catat Surat Masuk')
                ->icon('heroicon-m-plus'),
        ];
    }

    public function getTabs(): array
    {
        /** @var User $user */
        $user = Auth::user();
        $forUnit = fn (Builder $query): Builder => $query->where('unit_id', $user->unit_id ?? 0);
        $count = fn (callable $scope): ?int => ($n = $scope(IncomingLetter::query()->access())->count()) > 0 ? $n : null;

        $myDisposition = fn (Builder $query): Builder => $query->whereHas(
            'dispositions',
            fn (Builder $d) => $d->where('to_user_id', $user->id)->whereNull('completed_at'),
        )->whereNotIn('status', IncomingLetter::FINAL_STATUSES);
        $pending = fn (Builder $query): Builder => $query->where('status', IncomingLetter::STATUS_DIAJUKAN);

        $tabs = [];

        if ($user->can('Create:IncomingLetter')) {
            $tabs['perlu_verifikasi'] = Tab::make('Perlu Verifikasi')
                ->icon('heroicon-m-inbox-arrow-down')
                ->modifyQueryUsing($pending)
                ->badge(fn () => $count($pending))
                ->badgeColor('warning');
        }

        return $tabs + [
            'disposisi_saya' => Tab::make('Disposisi untuk Saya')
                ->icon('heroicon-m-user-circle')
                ->modifyQueryUsing($myDisposition)
                ->badge(fn () => $count($myDisposition))
                ->badgeColor('danger'),
            'unit_saya' => Tab::make('Untuk Unit Saya')
                ->icon('heroicon-m-inbox')
                ->modifyQueryUsing($forUnit)
                ->badge(fn () => $count(fn (Builder $q) => $forUnit($q)->where('status', IncomingLetter::STATUS_BARU)))
                ->badgeColor('warning'),
            'diteruskan_ke_saya' => Tab::make('Diteruskan ke Saya')
                ->icon('heroicon-m-arrow-right-circle')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('forwarded_to', $user->id))
                ->badge(fn () => $count(fn (Builder $q) => $q->where('forwarded_to', $user->id)->where('status', '!=', IncomingLetter::STATUS_SELESAI)))
                ->badgeColor('info'),
            'belum_selesai' => Tab::make('Belum Selesai')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotIn('status', IncomingLetter::FINAL_STATUSES)),
            'selesai' => Tab::make('Selesai')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', IncomingLetter::STATUS_SELESAI)),
            'semua' => Tab::make('Semua'),
        ];
    }

    /** Ada surat untuk unit user → buka tab itu, selain itu "Semua". */
    public function getDefaultActiveTab(): string|int|null
    {
        /** @var User|null $user */
        $user = Auth::user();
        $unitId = $user?->unit_id;

        if ($user && IncomingLetterResource::myDispositionCount($user) > 0) {
            return 'disposisi_saya';
        }
        if ($user?->can('Create:IncomingLetter') && IncomingLetter::query()->access()->where('status', IncomingLetter::STATUS_DIAJUKAN)->exists()) {
            return 'perlu_verifikasi';
        }

        return $unitId && IncomingLetter::query()->access()->where('unit_id', $unitId)->exists() ? 'unit_saya' : 'semua';
    }
}
