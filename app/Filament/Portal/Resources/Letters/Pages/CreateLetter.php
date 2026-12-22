<?php

namespace App\Filament\Portal\Resources\Letters\Pages;

use App\Filament\Portal\Resources\Letters\LetterResource;
use App\Models\User;
use App\Services\IncomingLetterWorkflow;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateLetter extends CreateRecord
{
    protected static string $resource = LetterResource::class;

    protected static ?string $title = 'Kirim Surat';

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = Auth::user();

        return app(IncomingLetterWorkflow::class)->submit($user, $data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Surat terkirim. Kode lacak: '.$this->getRecord()->tracking_code;
    }

    protected function getRedirectUrl(): string
    {
        return LetterResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
