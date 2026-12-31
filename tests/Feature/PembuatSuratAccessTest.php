<?php

namespace Tests\Feature;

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
use App\Notifications\DocumentCreatedNotification;
use App\Support\RoleAccess;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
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
            'tanggal_surat' => today()->toDateString(), 'judul_surat' => $judul, 'perihal' => "Perihal {$judul}",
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
        $this->assertFalse($user->can('ViewAny:IncomingLetter'));
        $this->assertFalse($user->can('View:IncomingLetter'));
        $this->assertFalse(IncomingLetterResource::canAccess());
    }

    public function test_tidak_melihat_nomor_judul_dan_perihal_user_lain(): void
    {
        $other = $this->issue($this->user('Rekan', 'pembuat_surat'), 'Rahasia rekan');
        $user = $this->user('Pembuat', 'pembuat_surat');
        $own = $this->issue($user, 'Milik sendiri');

        $this->assertSame([$own->id], LetterNumber::query()->access()->pluck('id')->all());
        $this->assertFalse($user->can('view', $other));

        Livewire::test(ListLetterNumbers::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other])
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
        $boss = $this->user('dr. Hj. Puga Sharaz Wangi, M.A.R.S.', 'direktur');
        $noUnit = $this->user('Geby Pathia, S.Tr.K.L', 'pegawai', ['unit_id' => null]);
        $hasOther = $this->user('Haifi Ribani, S.Kom', 'kabid');
        $similar = $this->user('Risma Yanti', 'pegawai');
        $twins = [$this->user('Siti Rahmah', 'pegawai'), $this->user('Siti Rahmah, S.Tr.Gz', 'pegawai')];

        $this->artisan('surat:beri-akses', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(['kepala_unit'], $unitHead->fresh()->getRoleNames()->all());

        $this->artisan('surat:beri-akses', ['--pilih' => ["Siti Rahmah={$twins[1]->id}"]])
            ->expectsConfirmation('Terapkan role ke 5 akun di atas?', 'yes')
            ->assertSuccessful();

        foreach ([$unitHead, $doctor, $dimas, $twins[1]] as $user) {
            $this->assertSame(['pembuat_surat'], $user->fresh()->getRoleNames()->all(), $user->name);
        }
        $this->assertEqualsCanonicalizing(['direktur', 'akses_penomoran'], $boss->fresh()->getRoleNames()->all());
        foreach ([$noUnit, $similar, $twins[0]] as $user) {
            $this->assertSame(['pegawai'], $user->fresh()->getRoleNames()->all(), $user->name);
        }
        $this->assertSame(['kabid'], $hasOther->fresh()->getRoleNames()->all());
    }
}
