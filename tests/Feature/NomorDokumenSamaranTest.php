<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\Documents\Pages\CreateDocument;
use App\Filament\Admin\Resources\Documents\Schemas\DocumentForm;
use App\Filament\Admin\Resources\LetterNumbers\LetterNumberResource;
use App\Filament\Admin\Resources\LetterNumbers\Pages\ListLetterNumbers;
use App\Models\Company;
use App\Models\Department;
use App\Models\DocumentCategory;
use App\Models\LetterNumber;
use App\Models\Unit;
use App\Models\User;
use App\Services\LetterNumberService;
use App\Support\RoleAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Halaman Nomor Dokumen: semua nomor perusahaan tampil, judul, tujuan & deskripsi milik user lain dikosongkan. */
class NomorDokumenSamaranTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        RoleAccess::sync();
        Role::findOrCreate('Sekretaris', 'web')->givePermissionTo(RoleAccess::KEPALA_UNIT);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        DocumentCategory::query()->where('code', 'D')->first()
            ?? DocumentCategory::create(['name' => 'Surat Edaran', 'prefix' => 'D', 'code' => 'D', 'is_active' => true]);
        $this->company = Company::query()->firstOrCreate(['code' => 'RSUSMBJB'], ['name' => 'RSU Syifa Medika Banjarbaru', 'kode_surat' => 'RSUSM']);
        $this->unit = $this->makeUnit($this->company, '991');
    }

    private function makeUnit(Company $company, string $prefix): Unit
    {
        $department = Department::create(['name' => "Dept {$prefix}", 'code' => "D{$prefix}", 'company_id' => $company->id]);

        return Unit::create(['name' => "Unit {$prefix}", 'prefix' => $prefix, 'department_id' => $department->id, 'company_id' => $company->id]);
    }

    private function user(string $username, string $role, ?Unit $unit = null): User
    {
        $unit ??= $this->unit;

        return User::create([
            'name' => $username, 'username' => $username, 'email' => $username.'@example.test', 'password' => 'password',
            'company_id' => $unit->company_id, 'department_id' => $unit->department_id, 'unit_id' => $unit->id, 'is_active' => true,
        ])->assignRole($role);
    }

    private function letter(User $by, string $judul, ?Unit $unit = null): LetterNumber
    {
        $letter = app(LetterNumberService::class)->issue($unit ?? $this->unit, 'D', today(), $judul, deskripsi: "Deskripsi {$judul}", by: $by);
        $letter->update(['tujuan' => "Tujuan {$judul}"]);

        return $letter;
    }

    public function test_user_lain_melihat_semua_nomor_perusahaan_tanpa_judul_tujuan_dan_deskripsi(): void
    {
        $theirs = $this->letter($this->user('rekan', 'pembuat_surat'), 'Zamrud');
        $outsideUnit = $this->makeUnit(Company::create(['name' => 'Perusahaan Lain', 'code' => 'LAIN-X', 'kode_surat' => 'LAIN']), '992');
        $foreign = $this->letter($this->user('luar', 'pembuat_surat', $outsideUnit), 'Luar', $outsideUnit);

        foreach (['pembuat_surat', 'kepala_unit', 'kabid', 'direktur'] as $role) {
            $me = $this->user($role, $role)->assignRole('akses_penomoran');
            // Izin ubah/hapus pun tidak membuka baris yang disamarkan.
            $me->givePermissionTo(Permission::findOrCreate('Delete:LetterNumber', 'web'), Permission::findOrCreate('edit_letter_perihal', 'web'));
            $mine = $this->letter($me, "Milik {$role}");
            $this->actingAs($me);

            Livewire::test(ListLetterNumbers::class)
                ->assertCanSeeTableRecords([$mine, $theirs])
                ->assertCanNotSeeTableRecords([$foreign])
                ->assertSee([$theirs->nomor, "Milik {$role}", "Tujuan Milik {$role}", "Deskripsi Milik {$role}"])
                ->assertDontSee('Zamrud')
                ->assertDontSee('dirahasiakan');

            // Kolom isi hilang di daftar bersama, tetap ada di tab nomor milik sendiri.
            $page = Livewire::test(ListLetterNumbers::class);
            foreach (['judul_surat', 'deskripsi'] as $column) {
                $page->assertTableColumnHidden($column);
            }
            $page->set('activeTab', 'saya')->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs])
                ->assertTableColumnVisible('judul_surat')->assertTableColumnVisible('deskripsi')
                ->assertSee('Judul / Tujuan')
                ->set('activeTab', 'semua')->assertTableColumnHidden('judul_surat')->assertDontSee('Judul / Tujuan');

            foreach (['Zamrud', 'Tujuan Zam'] as $guess) {
                Livewire::test(ListLetterNumbers::class)->searchTable($guess)->assertCountTableRecords(0);
            }
            Livewire::test(ListLetterNumbers::class)->searchTable($theirs->nomor)->assertCanSeeTableRecords([$theirs])->assertDontSee('Isi Dokumen →');

            $row = LetterNumberResource::getEloquentQuery()->find($theirs->id);
            $this->assertTrue($row->isMasked);
            $this->assertSame([null, null, null, $theirs->nomor], [$row->judul_surat, $row->tujuan, $row->deskripsi, $row->option_label]);
            foreach (['view', 'updatePerihal', 'updateJudul', 'delete'] as $ability) {
                $this->assertFalse($me->can($ability, $row), "{$role} {$ability}");
            }
            foreach (['isiDokumen', 'lihatDokumen', 'ubahTujuan', 'delete'] as $action) {
                Livewire::test(ListLetterNumbers::class)->assertTableActionHidden($action, $theirs);
            }

            // Pilihan nomor & isian otomatis di form dokumen juga tidak membocorkan judul.
            $this->assertNull(DocumentForm::letterNumberState($theirs->id)['title'] ?? null);
            Livewire::test(CreateDocument::class)->assertOk()->assertDontSee('Zamrud');
        }

        $this->assertSame(['Zamrud', 'Tujuan Zamrud'], [$theirs->refresh()->judul_surat, $theirs->tujuan]);
    }

    public function test_sekretaris_dan_super_admin_melihat_semuanya(): void
    {
        $theirs = $this->letter($this->user('rekan', 'pembuat_surat'), 'Zamrud');

        foreach (['Sekretaris', 'super_admin'] as $role) {
            $this->actingAs($this->user($role, $role));
            $page = Livewire::test(ListLetterNumbers::class)->assertTableColumnStateSet('creator.name', 'rekan', $theirs);
            $this->assertSame('md', $page->instance()->getTable()->getColumn('creator.name')->getVisibleFrom());
            $this->assertStringContainsString('Diambil oleh</div>', $page->html()); // kartu HP
            Livewire::test(ListLetterNumbers::class)->assertTableColumnVisible('judul_surat')->assertTableColumnVisible('deskripsi')->assertSee(['Zamrud', 'Tujuan Zamrud', 'Deskripsi Zamrud'])
                ->searchTable('Zamrud')->assertCanSeeTableRecords([$theirs]);
        }
    }
}
