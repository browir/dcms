<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\LetterNumbers\LetterNumberResource;
use App\Filament\Admin\Resources\SuratKeluar\SuratKeluarResource;
use App\Models\Company;
use App\Models\Department;
use App\Models\LetterNumber;
use App\Models\Surat;
use App\Models\Unit;
use App\Models\User;
use App\Services\NomorSuratManualService;
use App\Support\RoleAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Role Kepala Unit/Ruangan: seperti pegawai + ambil nomor dokumen & buat surat keluar,
 * tetapi tidak bisa mengubah surat/nomor yang sudah terbit.
 */
class KepalaUnitAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $kepalaUnit;

    protected function setUp(): void
    {
        parent::setUp();

        RoleAccess::sync();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $company = Company::create(['name' => 'RSU Syifa Medika Banjarbaru', 'code' => 'RSUSMBJB', 'kode_surat' => 'RSUSM', 'nomor_digit' => 4]);
        $department = Department::create(['name' => 'Keperawatan', 'code' => 'KEP', 'company_id' => $company->id]);
        $unit = Unit::create(['name' => 'Ruang Mawar', 'prefix' => '7', 'department_id' => $department->id]);

        $this->kepalaUnit = User::create([
            'name' => 'Kepala Ruang Mawar',
            'username' => 'karu_mawar',
            'email' => 'karu@example.test',
            'password' => 'password',
            'company_id' => $company->id,
            'department_id' => $department->id,
            'unit_id' => $unit->id,
        ]);
        $this->kepalaUnit->assignRole('kepala_unit');
    }

    public function test_role_kepala_unit_tersedia_dengan_izin_pegawai(): void
    {
        $role = Role::findByName('kepala_unit', 'web');

        $this->assertTrue($role->hasAllPermissions(RoleAccess::PEGAWAI));
    }

    public function test_bisa_akses_dokumen_dan_ambil_nomor_lewat_register_nomor_dokumen(): void
    {
        $this->actingAs($this->kepalaUnit);

        $this->assertTrue($this->kepalaUnit->can('ViewAny:Document'));
        $this->assertTrue($this->kepalaUnit->can('Create:Document'));
        $this->assertTrue($this->kepalaUnit->can('viewAny', LetterNumber::class));
        $this->assertTrue($this->kepalaUnit->can('create', LetterNumber::class));
        $this->assertTrue(LetterNumberResource::canViewAny());

        // Surat keluar diambil nomornya lewat Nomor Dokumen; menu Surat Keluar lama ditutup.
        $this->assertFalse(SuratKeluarResource::canAccess());
        $this->assertFalse(SuratKeluarResource::shouldRegisterNavigation());
    }

    public function test_tidak_bisa_mengubah_surat_atau_nomor_yang_sudah_terbit(): void
    {
        $this->actingAs($this->kepalaUnit);

        $surat = new Surat(['nomor' => '0001/G.7/RSUSM/XII/2026']);
        $letter = new LetterNumber(['nomor' => '0001/C.7/RSUSM/XII/2026']);

        $this->assertFalse(NomorSuratManualService::canEditManual($this->kepalaUnit, $surat));
        $this->assertFalse(SuratKeluarResource::canEdit($surat));
        $this->assertFalse($this->kepalaUnit->can('update', $letter));
        $this->assertFalse($this->kepalaUnit->can('updatePerihal', $letter));
        $this->assertFalse($this->kepalaUnit->can('delete', $letter));
        $this->assertFalse($this->kepalaUnit->can('edit_letter_perihal'));
        $this->assertFalse(NomorSuratManualService::canCreateManual($this->kepalaUnit));
    }
}
