<?php

namespace App\Providers;

use App\Http\Responses\KeycloakLogoutResponse;
use App\Policies\TwoFactorPolicy;
use App\Services\TwoFactorService;
use App\Support\Sso\KeycloakProvider;
use App\Support\Sso\KeycloakUserSync;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Filament\Support\Enums\Width;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Syifa\KeycloakSso\Events\KeycloakLoginSucceeded;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->register(WebPushServiceProvider::class);

        // TwoFactorService sebagai singleton agar tidak dibuat ulang per request
        $this->app->singleton(TwoFactorService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // URL file disk "public" mengikuti host yang sedang dibuka, bukan APP_URL statis.
        // Tanpa ini, akses lewat domain/HTTPS menghasilkan <img> ke http://IP:8000/storage/...
        // yang salah alamat atau diblokir browser (mixed content) → gambar rusak.
        if (! $this->app->runningInConsole()) {
            config(['filesystems.disks.public.url' => rtrim(request()->getSchemeAndHttpHost().request()->getBaseUrl(), '/').'/storage']);
        }

        // Standar semua tabel data: filter langsung terlihat & langsung diterapkan,
        // filter/urutan diingat selama sesi, dan pilihan jumlah baris yang wajar.
        Table::configureUsing(fn (Table $table) => $table
            // Tombol "Filter" sebaris dengan kotak Cari; panel filter lebar & langsung diterapkan.
            ->filtersLayout(FiltersLayout::Dropdown)
            ->filtersFormWidth(Width::FourExtraLarge)
            ->filtersFormColumns(['md' => 2, 'lg' => 3])
            ->filtersTriggerAction(fn (Action $action) => $action
                ->button()
                ->outlined()
                ->size('sm')
                ->color('gray')
                ->label('Filter'))
            ->deferFilters(false)
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->searchDebounce('400ms')
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
        );

        // SSO Keycloak: sinkron unit organisasi & role setiap login berhasil.
        Event::listen(KeycloakLoginSucceeded::class, KeycloakUserSync::class);

        // Catat riwayat login & deteksi login dari perangkat/IP baru
        Event::listen(\Illuminate\Auth\Events\Login::class, \App\Listeners\RecordLoginHistory::class);

        // Livewire component 2FA & Active Sessions
        Livewire::component('two-factor-settings', \App\Filament\Components\TwoFactorSettings::class);
        Livewire::component('active-sessions', \App\Filament\Components\ActiveSessions::class);

        // Policy 2FA: Gate::policy mengikat User model ke TwoFactorPolicy
        Gate::define('resetTwoFactor', [TwoFactorPolicy::class, 'resetTwoFactor']);

        // Logout dari sesi SSO juga mengakhiri sesi di Keycloak (lihat KeycloakLogoutResponse).
        // Driver keycloak versi DCMS (simpan id_token) — didaftarkan setelah listener package, jadi menimpanya.
        Event::listen(SocialiteWasCalled::class, function (SocialiteWasCalled $event): void {
            $event->extendSocialite('keycloak', KeycloakProvider::class);
        });
        Event::listen(Logout::class, function (): void {
            request()->attributes->set('keycloak_sso_logout', (bool) session('keycloak.sso'));
            request()->attributes->set('keycloak_id_token', session('keycloak.id_token'));
        });
        $this->app->bind(LogoutResponseContract::class, KeycloakLogoutResponse::class);
    }
}
