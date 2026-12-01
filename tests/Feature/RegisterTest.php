<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Register;
use App\Models\Company;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pendaftaran akun DCMS mandiri lewat halaman "Buat Akun".
 */
class RegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_pengguna_bisa_mendaftar_akun_dcms(): void
    {
        $company = Company::create(['name' => 'RSU Syifa Medika', 'code' => 'RSUSM']);

        Livewire::test(Register::class)
            ->fillForm([
                'name' => 'Budi Santoso',
                'username' => 'budi',
                'email' => 'budi@dcms.test',
                'password' => 'Rahasia123',
                'passwordConfirmation' => 'Rahasia123',
                'company_id' => $company->id,
            ])
            ->call('register')
            ->assertHasNoFormErrors();

        $user = User::where('username', 'budi')->first();
        $this->assertNotNull($user);
        $this->assertSame($company->id, $user->company_id);
        $this->assertTrue($user->hasRole('user'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_username_harus_unik(): void
    {
        $company = Company::create(['name' => 'RSU Syifa Medika', 'code' => 'RSUSM']);
        User::create(['name' => 'Budi', 'username' => 'budi', 'email' => 'lama@dcms.test', 'password' => 'x']);

        Livewire::test(Register::class)
            ->fillForm([
                'name' => 'Budi Lain',
                'username' => 'budi',
                'email' => 'baru@dcms.test',
                'password' => 'Rahasia123',
                'passwordConfirmation' => 'Rahasia123',
                'company_id' => $company->id,
            ])
            ->call('register')
            ->assertHasFormErrors(['username' => 'unique']);
    }
}
