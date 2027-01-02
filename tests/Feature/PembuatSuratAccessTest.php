<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\DocumentChangeRequestResource\Pages\CreateDocumentChangeRequest;
use App\Filament\Admin\Resources\Documents\Pages\EditDocument;
use App\Filament\Admin\Resources\Documents\Pages\ListDocuments;
use App\Filament\Admin\Resources\Documents\Pages\ViewDocument;
use App\Filament\Admin\Resources\Documents\Schemas\DocumentForm;
use App\Filament\Admin\Resources\IncomingLetters\IncomingLetterResource;
use App\Filament\Admin\Resources\LetterNumbers\LetterNumberResource;
use App\Filament\Admin\Resources\LetterNumbers\Pages\ListLetterNumbers;
use App\Filament\Admin\Resources\LetterNumbers\Schemas\LetterNumberForm;
use App\Models\Company;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\LetterNumber;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ChangeRequestSubmittedNotification;
use App\Notifications\DocumentCreatedNotification;
use App\Notifications\DocumentSubmittedNotification;
use App\Services\LetterNumberService;
use App\Support\RoleAccess;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Role pembuat_surat: ambil nomor & buat surat keluar, tanpa surat masuk dan tanpa surat user lain. */
class PembuatSuratAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Department $department;

    private Unit $unit;

    private DocumentCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        RoleAccess::sync();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->company = Company::query()->firstOrCreate(['code' => 'RSUSMBJB'], ['name' => 'RSU Syifa Medika Banjarbaru', 'kode_surat' => 'RSUSM']);
        $this->department = Department::create(['name' => 'Uji', 'code' => 'UJI-X', 'company_id' => $this->company->id]);
        $this->unit = Unit::create(['name' => 'Unit Uji', 'prefix' => '991', 'department_id' => $this->department->id, 'company_id' => $this->company->id]);
        $this->category = DocumentCategory::query()->where('code', 'D')->first()
            ?? DocumentCategory::create(['name' => 'Surat Edaran', 'prefix' => 'D', 'code' => 'D', 'is_active' => true]);
    }

    private function user(string $name, ?string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        $user = User::create([
            'name' => $name, 'username' => "uji{$n}", 'email' => "uji{$n}@example.test", 'password' => 'password',
            'company_id' => $this->company->id, 'department_id' => $this->department->id, 'unit_id' => $this->unit->id,
            'is_active' => true, ...$extra,
        ]);

        return $role ? $user->assignRole($role) : $user;
    }

    private function issue(User $user, string $judul): LetterNumber
    {
        $this->actingAs($user);

        return LetterNumberForm::issue([
            'unit_id' => $this->unit->id, 'category_id' => $this->category->id,
            'tanggal_surat' => today()->toDateString(), 'judul_surat' => $judul, 'tujuan' => "Tujuan {$judul}", 'deskripsi' => "Deskripsi {$judul}",
        ]);
    }

    public function test_bisa_ambil_nomor_tanpa_akses_surat_masuk(): void
    {
        $user = $this->user('Pembuat', 'pembuat_surat');
        $letter = $this->issue($user, 'Milik sendiri');

        $this->assertSame($user->id, $letter->created_by);
        $this->assertTrue(LetterNumberResource::canViewAny());
        $this->assertTrue($user->can('view', $letter));
        $this->assertFalse($user->can('update', $letter));
        $this->assertTrue($user->can('View:Agenda') && $user->can('Create:Agenda') && $user->can('Update:Agenda'));
        $this->assertFalse($user->can('ViewAny:IncomingLetter'));
        $this->assertFalse($user->can('View:IncomingLetter'));
        $this->assertFalse(IncomingLetterResource::canAccess());
    }

    public function test_tidak_melihat_nomor_judul_dan_tujuan_user_lain(): void
    {
        $other = $this->issue($this->user('Rekan', 'pembuat_surat'), 'Rahasia rekan');
        $user = $this->user('Pembuat', 'pembuat_surat');
        $own = $this->issue($user, 'Milik sendiri');

        $this->assertSame([$own->id], LetterNumber::query()->access()->pluck('id')->all());
        $this->assertFalse($user->can('view', $other));

        Livewire::test(ListLetterNumbers::class)
            ->assertCanSeeTableRecords([$own, $other])
            ->assertSee($other->nomor)
            ->assertDontSee('dirahasiakan')
            ->assertDontSee('Rahasia rekan')
            ->searchTable('Rahasia')
            ->assertCountTableRecords(0);

        // ?nomor_surat=ID / state form yang dimanipulasi
        $this->assertArrayNotHasKey('title', DocumentForm::letterNumberState($other->id));
        $this->assertSame('Milik sendiri', DocumentForm::letterNumberState($own->id)['title']);
    }

    public function test_tidak_bisa_memakai_nomor_user_lain_untuk_dokumen(): void
    {
        $other = $this->issue($this->user('Rekan', 'pembuat_surat'), 'Rahasia rekan');
        $user = $this->user('Pembuat', 'pembuat_surat');
        $this->actingAs($user);

        $this->expectException(ModelNotFoundException::class);
        Document::create(['title' => 'Coba', 'user_id' => $user->id, 'letter_number_id' => $other->id]);
    }

    public function test_notifikasi_dokumen_baru_tidak_membocorkan_judul(): void
    {
        $creator = $this->user('Rekan', 'pembuat_surat');
        $restricted = $this->user('Pembuat', 'pembuat_surat');
        $kabid = $this->user('Kabid', 'kabid');
        $letter = $this->issue($creator, 'Rahasia rekan');

        Notification::fake();
        Document::create(['title' => 'Rahasia rekan', 'user_id' => $creator->id, 'letter_number_id' => $letter->id]);

        Notification::assertSentTo($kabid, DocumentCreatedNotification::class);
        Notification::assertNotSentTo($restricted, DocumentCreatedNotification::class);
    }

    public function test_direktur_hanya_dinotifikasi_dokumen_perusahaannya(): void
    {
        $director = $this->user('Direktur BJB', 'direktur');
        $other = Company::create(['name' => 'Perusahaan Lain', 'code' => 'LAIN-X']);
        $dept = Department::create(['name' => 'Lain', 'code' => 'LAIN-D', 'company_id' => $other->id]);
        $unit = Unit::create(['name' => 'Unit Lain', 'prefix' => '992', 'department_id' => $dept->id, 'company_id' => $other->id]);
        Role::findOrCreate('Sekretaris', 'web');
        $outsider = $this->user('Sekretaris Lain', 'Sekretaris', ['company_id' => $other->id, 'department_id' => $dept->id, 'unit_id' => $unit->id]);
        $insider = $this->user('Sekretaris BJB', 'Sekretaris');

        $submit = function (User $by, Unit $from): void {
            $this->actingAs($by);
            $letter = app(LetterNumberService::class)->issue($from, 'D', today(), 'Uji', by: $by);
            $document = Document::create(['title' => 'Uji', 'user_id' => $by->id, 'letter_number_id' => $letter->id]);
            $document->submitForReview();
            $document->resubmit();
        };

        Notification::fake();
        $submit($outsider, $unit);
        Notification::assertNotSentTo($director, DocumentSubmittedNotification::class);

        $submit($insider, $this->unit);
        Notification::assertSentTo($director, DocumentSubmittedNotification::class);
    }

    public function test_dokumen_tersimpan_hanya_diedit_sekretaris_dan_super_admin(): void
    {
        Notification::fake();
        Storage::fake('documents');
        Storage::disk('documents')->put('sk.pdf', '%PDF-1.4 uji');
        $owner = $this->user('Komite', RoleAccess::PEMBUAT_SURAT_ROLE);
        $letter = $this->issue($owner, 'SK Uji');
        $document = Document::create(['title' => 'SK Uji', 'user_id' => $owner->id, 'letter_number_id' => $letter->id, 'status' => 'draft', 'file_path' => 'sk.pdf', 'file_name' => 'sk.pdf']);

        $other = Company::create(['name' => 'Perusahaan Lain', 'code' => 'LAIN-Y']);

        foreach ([$owner, $this->user('Kabid', 'kabid'), $this->user('Direktur', 'direktur')] as $user) {
            $this->actingAs($user);
            $this->assertFalse($user->can('update', $document), $user->name);
            Livewire::test(ViewDocument::class, ['record' => $document->id])->assertActionHidden('edit');
            Livewire::test(ListDocuments::class)->assertTableActionHidden('edit', $document);
            Livewire::test(EditDocument::class, ['record' => $document->id])->assertForbidden();
        }

        // Pemilik tetap bisa mengajukan dokumennya untuk review.
        $this->actingAs($owner);
        Livewire::test(ViewDocument::class, ['record' => $document->id])->assertActionVisible('submit_review');

        Role::findOrCreate('Sekretaris', 'web')->givePermissionTo(['ViewAny:Document', 'View:Document', 'Update:Document']);
        $foreign = $this->user('Sekretaris Lain', 'Sekretaris', ['company_id' => $other->id]);
        $this->assertFalse($foreign->can('update', $document));
        $this->actingAs($foreign);
        $this->assertFalse(Document::query()->access()->whereKey($document->id)->exists());

        // Sekretaris satu perusahaan tetapi beda departemen & unit tetap bisa membuka dokumennya.
        $secretaryDept = Department::create(['name' => 'Umum', 'code' => 'UMUM-X', 'company_id' => $this->company->id]);
        $secretary = $this->user('Sekretaris', 'Sekretaris', ['department_id' => $secretaryDept->id, 'unit_id' => null]);
        $this->actingAs($this->user('Kabid Lain', 'kabid', ['department_id' => $secretaryDept->id, 'unit_id' => null]));
        $this->assertFalse(Document::query()->access()->whereKey($document->id)->exists());

        foreach ([$secretary, $this->user('Admin', 'super_admin')] as $user) {
            $this->actingAs($user);
            Livewire::test(ViewDocument::class, ['record' => $document->id])->assertActionVisible('edit');
            Livewire::test(EditDocument::class, ['record' => $document->id])->assertOk()
                ->fillForm(['title' => 'Diperbaiki '.$user->name])->call('save')->assertHasNoFormErrors();
            $this->assertSame('Diperbaiki '.$user->name, $document->refresh()->title);
        }
    }

    public function test_daftar_menampilkan_dokumen_perusahaan_dengan_judul_disamarkan(): void
    {
        Notification::fake();
        $make = function (User $by, string $title): Document {
            $letter = $this->issue($by, $title);

            return Document::create(['title' => $title, 'user_id' => $by->id, 'letter_number_id' => $letter->id, 'status' => 'approved', 'content' => 'isi '.$title]);
        };
        $me = $this->user('Karu', RoleAccess::PEMBUAT_SURAT_ROLE);
        $mine = $make($me, 'Judul Milikku');
        $theirs = $make($this->user('Rekan', RoleAccess::PEMBUAT_SURAT_ROLE), 'Judul Rahasia');

        $other = Company::create(['name' => 'Perusahaan Lain', 'code' => 'LAIN-Z']);
        $dept = Department::create(['name' => 'Lain', 'code' => 'LAIN-Z', 'company_id' => $other->id]);
        $unit = Unit::create(['name' => 'Unit Z', 'prefix' => '993', 'department_id' => $dept->id, 'company_id' => $other->id]);
        $outsider = $this->user('Orang Luar', 'pegawai', ['company_id' => $other->id, 'department_id' => $dept->id, 'unit_id' => $unit->id]);
        $this->actingAs($outsider);
        $letter = app(LetterNumberService::class)->issue($unit, 'D', today(), 'Luar', by: $outsider);
        $foreign = Document::create(['title' => 'Judul Luar', 'user_id' => $outsider->id, 'letter_number_id' => $letter->id, 'status' => 'approved']);

        // Role "user" di server punya izin hapus; baris samaran tetap tidak boleh dihapus.
        $legacy = $this->user('User Lama', 'pegawai');
        $legacy->givePermissionTo(Permission::findOrCreate('Delete:Document', 'web'), Permission::findOrCreate('DeleteAny:Document', 'web'));

        foreach ([$me, $legacy] as $user) {
            $this->actingAs($user);
            Livewire::test(ListDocuments::class)
                ->assertCanSeeTableRecords([$mine, $theirs])
                ->assertCanNotSeeTableRecords([$foreign])
                ->assertSee($theirs->code_number)
                ->assertDontSee('dirahasiakan')
                ->assertDontSee('Judul Rahasia')
                ->searchTable('Ra')->assertCanNotSeeTableRecords([$theirs])
                ->searchTable(mb_substr($theirs->code_number, 1, 2))->assertCanSeeTableRecords([$theirs]);
            // Cache visibilitas Filament dikosongkan karena memakai spl_object_id dari baris yang sudah dirender.
            $list = Livewire::test(ListDocuments::class)->instance();
            foreach (['view', 'edit', 'delete', 'convert', 'download', 'toggle_bookmark', 'process'] as $name) {
                $action = $list->getTable()->getAction($name)->record($list->getTableRecord((string) $theirs->id));
                $action->clearVisibilityCache();
                $this->assertTrue($action->isHidden(), $name);
            }
            Livewire::test(ListDocuments::class)->mountTableAction('delete', $theirs->getKey())->assertTableActionNotMounted('delete');
            $row = Document::query()->listed()->find($theirs->id);
            $this->assertSame([$theirs->code_number, 'approved', $this->unit->id], [$row->code_number, $row->status, $row->unit_id]);
            $this->assertSame([null, null, null, null], [$row->content, $row->user_id, $row->user, $row->department]);
            try {
                Livewire::test(ViewDocument::class, ['record' => $theirs->id]);
                $this->fail('Halaman detail dokumen orang lain tidak boleh terbuka.');
            } catch (ModelNotFoundException) {
            }
            $this->assertFalse(Document::query()->access()->whereKey($theirs->id)->exists());
        }

        Livewire::test(ListDocuments::class)->callTableBulkAction('delete', [$theirs]);
        $this->assertNotSoftDeleted($theirs);
        $this->assertSame('Judul Rahasia', $theirs->refresh()->title);

        $this->actingAs($me);
        Livewire::test(ListDocuments::class)->assertSee('Judul Milikku')->assertTableActionVisible('view', $mine);
    }

    public function test_kabid_hanya_dinotifikasi_dokumen_perusahaannya(): void
    {
        $other = Company::create(['name' => 'Perusahaan Lain', 'code' => 'LAIN-X']);
        $dept = Department::create(['name' => 'Lain', 'code' => 'LAIN-D', 'company_id' => $other->id]);
        $unit = Unit::create(['name' => 'Unit Lain', 'prefix' => '992', 'department_id' => $dept->id, 'company_id' => $other->id]);
        // Departemen kabid sengaja berbeda, supaya yang diuji jalur fallback, bukan anggota departemen.
        $kabidDept = Department::create(['name' => 'Kabid', 'code' => 'KBD-X', 'company_id' => $this->company->id]);
        $kabid = $this->user('Kabid BJB', 'kabid', ['department_id' => $kabidDept->id, 'unit_id' => null]);
        $admin = $this->user('Admin', 'super_admin', ['company_id' => $other->id, 'department_id' => null, 'unit_id' => null]);
        $outsider = $this->user('Pegawai Lain', 'pegawai', ['company_id' => $other->id, 'department_id' => $dept->id, 'unit_id' => $unit->id]);
        $insider = $this->user('Pegawai BJB', 'pegawai');

        $create = function (User $by, Unit $from): Document {
            $this->actingAs($by);
            $letter = app(LetterNumberService::class)->issue($from, 'D', today(), 'Uji', by: $by);

            return Document::create(['title' => 'Uji', 'user_id' => $by->id, 'letter_number_id' => $letter->id, 'status' => 'approved']);
        };

        Notification::fake();
        $foreign = $create($outsider, $unit);
        Notification::assertNotSentTo($kabid, DocumentCreatedNotification::class);
        Notification::assertSentTo($admin, DocumentCreatedNotification::class);

        $own = $create($insider, $this->unit);
        Notification::assertSentTo($kabid, DocumentCreatedNotification::class);

        // Usulan revisi mengikuti perusahaan pemilik dokumen.
        $propose = fn (Document $d) => Livewire::test(CreateDocumentChangeRequest::class)
            ->fillForm(['document_id' => $d->id, 'proposed_change' => 'Ubah'])
            ->call('create')->assertHasNoFormErrors();

        $propose($foreign);
        Notification::assertNotSentTo($kabid, ChangeRequestSubmittedNotification::class);
        Notification::assertSentTo($admin, ChangeRequestSubmittedNotification::class);

        $propose($own);
        Notification::assertSentTo($kabid, ChangeRequestSubmittedNotification::class);
    }

    public function test_manajemen_tetap_melihat_semua_dan_surat_masuk(): void
    {
        $other = $this->issue($this->user('Rekan', 'pembuat_surat'), 'Surat rekan');
        $boss = $this->user('Direktur', 'direktur')->assignRole('akses_penomoran');
        $this->actingAs($boss);

        $this->assertTrue($boss->can('create', LetterNumber::class));
        $this->assertTrue($boss->can('ViewAny:IncomingLetter'));
        $this->assertContains($other->id, LetterNumber::query()->access()->pluck('id')->all());
    }

    public function test_command_dry_run_lalu_terapkan(): void
    {
        $unitHead = $this->user('Lita Iriyanti, S.Kep, Ns', 'kepala_unit');
        $doctor = $this->user('dr. Mida Ridayanti', 'pegawai');
        $dimas = $this->user('Muhammad Dimas Septian Anugerah S., Amd.Kep', 'pegawai');
        $boss = $this->user('dr. Hj. Puga Sharaz Wangi, M.A.R.S.', 'user');
        $latif = $this->user('Abdul Latif', 'user');
        $committee = $this->user('SYARIF HIDAYAT', 'user');
        $laila = $this->user('Laila Rahmi Jamilah', 'user', ['unit_id' => null]);
        $lab = Unit::query()->where('prefix', '16')->where('company_id', $this->company->id)->first()
            ?? Unit::create(['name' => 'Instalasi Laboratorium', 'prefix' => '16', 'department_id' => $this->department->id, 'company_id' => $this->company->id, 'is_active' => true]);
        $komkep = Unit::query()->where('prefix', '38')->where('company_id', $this->company->id)->first()
            ?? Unit::create(['name' => 'Komite Keperawatan', 'prefix' => '38', 'department_id' => Department::create(['name' => 'Komite Banjarbaru', 'code' => 'KOM-X', 'company_id' => $this->company->id])->id, 'company_id' => $this->company->id, 'is_active' => true]);
        $noUnit = $this->user('Geby Pathia, S.Tr.K.L', 'pegawai', ['unit_id' => null]);
        $hasOther = $this->user('Haifi Ribani, S.Kom', 'kabid');
        $similar = $this->user('Risma Yanti', 'pegawai');
        $twins = [$this->user('Siti Rahmah', 'pegawai'), $this->user('Siti Rahmah, S.Tr.Gz', 'pegawai')];

        $this->artisan('surat:beri-akses', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(['kepala_unit'], $unitHead->fresh()->getRoleNames()->all());
        $this->assertSame($this->unit->id, $committee->fresh()->unit_id);

        $this->artisan('surat:beri-akses', ['--pilih' => ["Siti Rahmah={$twins[1]->id}"]])
            ->expectsConfirmation('Terapkan ke 8 akun di atas?', 'yes')
            ->assertSuccessful();

        foreach ([$unitHead, $doctor, $dimas, $committee, $laila, $twins[1]] as $user) {
            $this->assertSame(['pembuat_surat'], $user->fresh()->getRoleNames()->all(), $user->name);
        }
        $boss = $boss->fresh();
        $this->assertEqualsCanonicalizing(['user', 'direktur', 'akses_penomoran'], $boss->getRoleNames()->all());
        $this->assertSame('direktur', $boss->mainRoleName());
        $this->assertSame('Direktur RSUSM Banjarbaru', $boss->roleLabel('direktur'));
        $this->assertStringContainsString('Direktur RSUSM Banjarbaru', Document::reviewerOptions()[$boss->id]);
        $this->assertTrue($latif->fresh()->hasRole('kabid'));
        $this->assertSame('Kabid Uji RSUSM Banjarbaru', $latif->fresh()->roleLabel('kabid'));

        $this->assertSame($lab->id, $laila->fresh()->unit_id);

        // Nomor surat komite memakai kode komite, bukan kode unit asal.
        $committee = $committee->fresh();
        $this->assertSame([$komkep->id, $komkep->department_id], [$committee->unit_id, $committee->department_id]);
        $this->assertStringContainsString('/D.38/', $this->issue($committee, 'Surat komite')->nomor);
        foreach ([$noUnit, $similar, $twins[0]] as $user) {
            $this->assertSame(['pegawai'], $user->fresh()->getRoleNames()->all(), $user->name);
        }
        $this->assertSame(['kabid'], $hasOther->fresh()->getRoleNames()->all());
    }
}
