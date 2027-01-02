<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\Documents\Pages\EditDocument;
use App\Filament\Admin\Resources\Documents\Pages\ListDocuments;
use App\Filament\Admin\Resources\Documents\Pages\ViewDocument;
use App\Filament\Admin\Resources\LetterNumbers\Pages\ListLetterNumbers;
use App\Filament\Admin\Resources\LetterNumbers\Schemas\LetterNumberForm;
use App\Models\Company;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\LetterNumber;
use App\Models\Unit;
use App\Models\User;
use App\Support\RoleAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Sekretaris mengelola dokumen buatan user lain, dan nomor surat tidak bisa bertanggal depan. */
class SekretarisKelolaDokumenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Unit $unit;

    private DocumentCategory $category;

    private User $staff;

    private User $secretary;

    protected function setUp(): void
    {
        parent::setUp();

        RoleAccess::sync();
        Notification::fake();
        Storage::fake('documents');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Tanpa Update:/Delete:Document dan edit_letter_perihal: wewenangnya berasal dari role.
        Role::findOrCreate('Sekretaris', 'web')->givePermissionTo([
            'ViewAny:Document', 'View:Document', 'Create:Document', 'ViewAny:LetterNumber', 'View:LetterNumber', 'Create:LetterNumber',
        ]);

        $this->company = Company::query()->firstOrCreate(['code' => 'RSUSMBJB'], ['name' => 'RSU Syifa Medika Banjarbaru', 'kode_surat' => 'RSUSM']);
        $department = Department::create(['name' => 'Uji', 'code' => 'UJI-X', 'company_id' => $this->company->id]);
        $this->unit = Unit::create(['name' => 'Unit Uji', 'prefix' => '991', 'department_id' => $department->id, 'company_id' => $this->company->id]);
        $this->category = DocumentCategory::query()->where('code', 'D')->first()
            ?? DocumentCategory::create(['name' => 'Surat Edaran', 'prefix' => 'D', 'code' => 'D', 'is_active' => true]);

        $this->staff = $this->user('staf', 'pembuat_surat');
        $this->secretary = $this->user('sekretaris', 'Sekretaris');
    }

    private function user(string $username, string $role, ?Company $company = null): User
    {
        return User::create([
            'name' => $username, 'username' => $username, 'email' => $username.'@example.test', 'password' => 'password',
            'company_id' => ($company ?? $this->company)->id, 'is_active' => true,
            'department_id' => $company ? null : $this->unit->department_id, 'unit_id' => $company ? null : $this->unit->id,
        ])->assignRole($role);
    }

    private function numberData(string $date): array
    {
        return ['unit_id' => $this->unit->id, 'category_id' => $this->category->id, 'tanggal_surat' => $date, 'judul_surat' => 'Judul lama', 'tujuan' => 'Tujuan lama'];
    }

    private function staffDocument(): Document
    {
        $this->actingAs($this->staff);
        $letter = LetterNumberForm::issue($this->numberData(today()->toDateString()));
        Storage::disk('documents')->put('sk.pdf', '%PDF-1.4 uji');

        return Document::create([
            'title' => 'Judul lama', 'user_id' => $this->staff->id, 'letter_number_id' => $letter->id,
            'status' => 'draft', 'document_type' => 'file', 'file_path' => 'sk.pdf', 'file_name' => 'sk.pdf',
        ]);
    }

    public function test_sekretaris_mengubah_judul_dan_tujuan_dokumen_user_lain(): void
    {
        $document = $this->staffDocument();
        $this->actingAs($this->secretary);

        Livewire::test(ViewDocument::class, ['record' => $document->id])
            ->callAction('edit_tujuan', ['judul_surat' => 'Judul baru', 'tujuan' => 'Tujuan baru', 'deskripsi' => 'Deskripsi baru'])
            ->assertHasNoActionErrors();
        $this->assertSame('Judul baru', $document->refresh()->title);
        $this->assertSame(['Judul baru', 'Tujuan baru'], [$document->letterNumber->judul_surat, $document->letterNumber->tujuan]);

        $this->assertSame('Deskripsi baru', $document->letterNumber->deskripsi);

        Livewire::test(ListLetterNumbers::class)
            ->callTableAction('ubahTujuan', $document->letterNumber, ['judul_surat' => 'Judul register', 'tujuan' => 'Tujuan register', 'deskripsi' => 'Deskripsi register'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Judul register', $document->refresh()->title);
        $this->assertSame('Tujuan register', $document->letterNumber->refresh()->tujuan);
        $this->assertSame('Deskripsi register', $document->letterNumber->deskripsi);

        Livewire::test(EditDocument::class, ['record' => $document->id])
            ->fillForm(['title' => 'Judul form'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Judul form', $document->letterNumber->refresh()->judul_surat);
    }

    public function test_sekretaris_menghapus_dokumen_user_lain_ke_recycle_bin(): void
    {
        $document = $this->staffDocument();
        $second = $this->staffDocument();
        $this->actingAs($this->secretary);

        Livewire::test(ListDocuments::class)->callTableAction('delete', $document);
        Livewire::test(ListDocuments::class)->callTableBulkAction('delete', [$second]);

        $this->assertSoftDeleted($document);
        $this->assertSoftDeleted($second);
        $this->assertFalse($this->secretary->can('forceDelete', $document));
    }

    public function test_pembuat_dan_sekretaris_perusahaan_lain_tetap_ditolak(): void
    {
        $document = $this->staffDocument();
        $other = Company::create(['name' => 'Perusahaan Lain', 'code' => 'LAIN-X']);

        foreach ([$this->staff, $this->user('luar', 'Sekretaris', $other)] as $user) {
            $this->assertFalse($user->can('update', $document), $user->name);
            $this->assertFalse($user->can('delete', $document), $user->name);
            $this->assertFalse($user->can('updateJudul', $document->letterNumber), $user->name);
            $this->assertFalse($user->can('updatePerihal', $document->letterNumber), $user->name);
        }

        // Izin edit_letter_perihal saja tidak ikut membuka judul, walau input dimanipulasi.
        $this->staff->givePermissionTo('edit_letter_perihal');
        $this->actingAs($this->staff);
        Livewire::test(ViewDocument::class, ['record' => $document->id])
            ->callAction('edit_tujuan', ['judul_surat' => 'Diretas', 'tujuan' => 'Tujuan staf', 'deskripsi' => 'Diretas']);
        $this->assertSame('Judul lama', $document->refresh()->title);
        $this->assertNull($document->letterNumber->deskripsi);
        $this->assertSame(['Judul lama', 'Tujuan staf'], [$document->letterNumber->judul_surat, $document->letterNumber->tujuan]);
    }

    public function test_tujuan_wajib_diisi_saat_mengambil_nomor(): void
    {
        $this->actingAs($this->staff);
        $data = $this->numberData(today()->toDateString());

        Livewire::test(ListLetterNumbers::class)
            ->callAction('create', [...$data, 'tujuan' => null])
            ->assertHasActionErrors(['tujuan' => 'required']);
        $this->assertSame(0, LetterNumber::query()->count());

        Livewire::test(ListLetterNumbers::class)
            ->callAction('create', [...$data, 'tujuan' => 'Dinas Kesehatan, u.p. Kabid Yankes'])
            ->assertHasNoActionErrors();
        $this->assertSame('Dinas Kesehatan, u.p. Kabid Yankes', LetterNumber::query()->sole()->tujuan);
        Livewire::test(ListLetterNumbers::class)->assertSee('Belum diisi')->mountAction('create')->assertDontSee('Surat dibuat di luar sistem');
    }

    public function test_nomor_surat_hanya_untuk_hari_ini_atau_tanggal_mundur(): void
    {
        foreach ([$this->staff, $this->secretary, $this->user('admin', 'super_admin')] as $user) {
            $this->actingAs($user);
            $before = LetterNumber::query()->count();

            Livewire::test(ListLetterNumbers::class)
                ->callAction('create', $this->numberData(today()->addDay()->toDateString()))
                ->assertHasActionErrors(['tanggal_surat']);

            try {
                LetterNumberForm::issue($this->numberData(today()->addDay()->toDateString()));
                $this->fail('Tanggal depan harus ditolak.');
            } catch (ValidationException) {
            }
            $this->assertSame($before, LetterNumber::query()->count());

            foreach ([today(), today()->subDays(40)] as $date) {
                Livewire::test(ListLetterNumbers::class)
                    ->callAction('create', $this->numberData($date->toDateString()))
                    ->assertHasNoActionErrors();
            }
            $this->assertSame($before + 2, LetterNumber::query()->count());
        }
    }
}
