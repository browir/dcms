<?php

namespace App\Filament\Portal\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

/**
 * Login portal pengirim surat eksternal (username atau email). Akun internal ditolak oleh
 * User::canAccessPanel('portal') di BaseLogin::authenticate().
 */
class Login extends BaseLogin
{
    protected string $view = 'filament.portal.login';

    public function getHeading(): string|Htmlable
    {
        return 'Portal Pengirim Surat';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Masuk dengan akun yang dibuatkan sekretariat.';
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('login')
            ->label('Nama pengguna / Email')
            ->placeholder('contoh: ext-dinkes')
            ->prefixIcon('heroicon-o-user')
            ->required()
            ->autocomplete()
            ->autofocus();
    }

    protected function getCredentialsFromFormData(array $data): array
    {
        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        return [$field => $data['login'], 'password' => $data['password'], 'is_external' => true];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.login' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }
}
