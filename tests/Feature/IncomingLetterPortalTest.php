<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\ExternalSenders\Pages\ManageExternalSenders;
use App\Filament\Admin\Resources\IncomingLetters\Pages\ViewIncomingLetter;
use App\Filament\Portal\Resources\Letters\LetterResource;
use App\Filament\Portal\Resources\Letters\Pages\CreateLetter;
use App\Models\Company;
use App\Models\Department;
use App\Models\IncomingLetter;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\IncomingLetterWorkflowNotification;
use App\Services\IncomingLetterWorkflow;
use App\Support\RoleAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Alur portal: pengirim eksternal → sekre → direktur → PIC → selesai, dengan timeline transparan. */
class IncomingLetterPortalTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $otherCompany;

    private Unit $unit;

    private User $secretary;

    private User $director;

    private User $pic;

    private User $sender;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('documents');
        RoleAccess::sync();

        Role::findOrCreate('sekretariat', 'web')->givePermissionTo(
            collect(['ViewAny', 'View', 'Create', 'Update'])->map(fn ($a) => Permission::findOrCreate("{$a}:IncomingLetter", 'web'))
        );

        $this->company = Company::create(['name' => 'PT Syifa Global Group', 'code' => 'SYIFA', 'kode_surat' => 'SGG']);
        $this->otherCompany = Company::create(['name' => 'RSU Banjarbaru', 'code' => 'RSUB', 'kode_surat' => 'RSUB']);
        $department = Department::create(['name' => 'Umum', 'code' => 'UMM', 'company_id' => $this->company->id]);
        $this->unit = Unit::create(['name' => 'Kepegawaian', 'prefix' => '2', 'department_id' => $department->id, 'is_active' => true]);

        $this->secretary = $this->user('sekre', 'sekretariat');
        $this->director = $this->user('direktur', 'direktur');
        $this->pic = $this->user('pic', 'pegawai');
        $this->sender = $this->user('ext-dinkes', null, ['is_external' => true, 'instansi' => 'Dinas Kesehatan', 'unit_id' => null, 'department_id' => null]);
        $this->sender->assignRole(RoleAccess::ensureExternalRole());
    }

    private function user(string $username, ?string $role, array $extra = [], ?Company $company = null): User
    {
        $user = User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'email' => "{$username}@example.test",
            'password' => 'password',
            'company_id' => ($company ?? $this->company)->id,
            'department_id' => $this->unit->department_id,
            'unit_id' => $this->unit->id,
            'is_active' => true,
            ...$extra,
        ]);
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function submit(): IncomingLetter
    {
        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($this->sender);

        Livewire::test(CreateLetter::class)
            ->fillForm([
                'company_id' => $this->company->id,
                'nomor_surat' => '445/1/DINKES/2026',
                'tanggal_surat' => '2026-12-20',
                'perihal' => 'Permohonan data akreditasi',
                'sifat' => 'penting',
                'file_path' => UploadedFile::fake()->create('surat.pdf', 30, 'application/pdf'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        return IncomingLetter::query()->latest('id')->firstOrFail();
    }

    public function test_alur_lengkap_portal_sampai_selesai(): void
    {
        $workflow = app(IncomingLetterWorkflow::class);

        // 1. Pengirim upload: belum ada nomor agenda, sekre diberi tahu.
        $letter = $this->submit();
        $this->assertSame(IncomingLetter::STATUS_DIAJUKAN, $letter->status);
        $this->assertSame(IncomingLetter::SOURCE_PORTAL, $letter->source);
        $this->assertSame($this->company->id, $letter->company_id);
        $this->assertSame('Dinas Kesehatan', $letter->pengirim);
        $this->assertNull($letter->nomor_agenda);
        $this->assertNotNull($letter->tracking_code);
        Notification::assertSentTo($this->secretary, IncomingLetterWorkflowNotification::class);

        // 2. Sekre kembalikan, pengirim perbaiki.
        $workflow->returnToSender($letter, $this->secretary, 'Lampiran belum ditandatangani');
        $this->assertSame(IncomingLetter::STATUS_DIKEMBALIKAN, $letter->fresh()->status);
        $workflow->resubmit($letter->fresh(), $this->sender, ['perihal' => 'Permohonan data akreditasi (rev)']);
        $this->assertSame(IncomingLetter::STATUS_DIAJUKAN, $letter->fresh()->status);

        // 3. Sekre terima: nomor agenda terbit.
        $workflow->accept($letter->fresh(), $this->secretary);
        $letter->refresh();
        $this->assertSame(IncomingLetter::STATUS_DITERIMA, $letter->status);
        $this->assertMatchesRegularExpression('#^001/SM/SGG/[IVX]+/\d{4}$#', $letter->nomor_agenda);

        // 4. Disposisi ke direktur.
        $workflow->dispatchToDirector($letter, $this->secretary, $this->director, 'Mohon arahan');
        $this->assertSame(IncomingLetter::STATUS_DISPOSISI_DIREKTUR, $letter->fresh()->status);
        Notification::assertSentTo($this->director, IncomingLetterWorkflowNotification::class);
        $this->assertTrue($this->director->can('view', $letter->fresh()));

        // 5. Direktur tunjuk PIC: PIC langsung dinotif & bisa melihat surat.
        $workflow->assignPic($letter->fresh(), $this->director, [$this->pic->id], 'Segera siapkan data', 'Kirim data dalam 3 hari', today()->addDays(3)->toDateString(), false);
        $this->assertSame(IncomingLetter::STATUS_DITINDAKLANJUTI, $letter->fresh()->status);
        Notification::assertSentTo($this->pic, IncomingLetterWorkflowNotification::class, fn ($n) => $n->type === 'incoming_letter_pic_assigned');
        $this->assertTrue($letter->fresh()->isPic($this->pic));

        // 6. PIC progres + selesai.
        $workflow->addProgress($letter->fresh(), $this->pic, 'Data sedang dikumpulkan');
        $workflow->complete($letter->fresh(), $this->pic, 'Data telah dikirim via email');
        $letter->refresh();
        $this->assertSame(IncomingLetter::STATUS_SELESAI, $letter->status);
        $this->assertSame('Data telah dikirim via email', $letter->completion_note);

        // Timeline: pengirim hanya melihat event publik (tanpa catatan internal & tanggapan privat).
        $public = $letter->events()->where('is_public', true)->pluck('event')->all();
        $this->assertContains('diajukan', $public);
        $this->assertContains('diterima', $public);
        $this->assertContains('disposisi_direktur', $public);
        $this->assertContains('progres', $public);
        $this->assertContains('selesai', $public);
        $this->assertNotContains('tanggapan_direktur', $public);
        $this->assertNotContains('catatan_sekre', $public);
        $this->assertNotContains('pic_ditunjuk', $public);
    }

    public function test_dropdown_direktur_sesuai_perusahaan_dan_pic_satu_perusahaan(): void
    {
        $otherDirector = $this->user('direktur2', 'direktur', company: $this->otherCompany);
        $otherStaff = $this->user('staf2', 'pegawai', company: $this->otherCompany);

        $this->assertSame([$this->director->id], array_keys(IncomingLetterWorkflow::directorOptions($this->company->id)));
        $this->assertSame([$otherDirector->id], array_keys(IncomingLetterWorkflow::directorOptions($this->otherCompany->id)));
        $this->assertArrayNotHasKey($otherStaff->id, IncomingLetterWorkflow::picOptions($this->director));
        $this->assertArrayNotHasKey($this->sender->id, IncomingLetterWorkflow::picOptions($this->director));

        $workflow = app(IncomingLetterWorkflow::class);
        $letter = $this->submit();
        $workflow->accept($letter, $this->secretary);
        $workflow->dispatchToDirector($letter->fresh(), $this->secretary, $this->director);

        $this->expectException(ValidationException::class);
        $workflow->assignPic($letter->fresh(), $this->director, [$otherStaff->id]);
    }

    /** Satu akun bisa mengirim ke beberapa perusahaan (induk/anak), dibatasi "Boleh mengirim ke". */
    public function test_pengirim_bisa_kirim_ke_beberapa_perusahaan_sesuai_izin(): void
    {
        $workflow = app(IncomingLetterWorkflow::class);
        $third = Company::create(['name' => 'RSU Barabai', 'code' => 'RSUBB', 'kode_surat' => 'RSUBB']);
        $otherSecretary = $this->user('sekre2', 'sekretariat', company: $this->otherCompany);
        $data = ['nomor_surat' => '1', 'tanggal_surat' => '2026-12-20', 'perihal' => 'Uji', 'sifat' => 'biasa'];

        // Tanpa batasan: semua perusahaan.
        $this->assertCount(3, $this->sender->sendableCompanyOptions());

        // Dibatasi ke induk + RSU Banjarbaru.
        $this->sender->forceFill(['allowed_company_ids' => [$this->company->id, $this->otherCompany->id]])->save();
        $this->assertEqualsCanonicalizing([$this->company->id, $this->otherCompany->id], array_keys($this->sender->fresh()->sendableCompanyOptions()));

        $letter = $workflow->submit($this->sender->fresh(), [...$data, 'company_id' => $this->otherCompany->id]);
        $this->assertSame($this->otherCompany->id, $letter->company_id);
        // Sekre perusahaan tujuan yang diberi tahu & bisa memproses, bukan sekre perusahaan pengelola akun.
        Notification::assertSentTo($otherSecretary, IncomingLetterWorkflowNotification::class);
        $this->assertTrue($otherSecretary->can('view', $letter));
        $this->assertFalse($this->secretary->can('view', $letter));

        $this->expectException(ValidationException::class);
        $workflow->submit($this->sender->fresh(), [...$data, 'company_id' => $third->id]);
    }

    public function test_halaman_login_portal_dan_tombol_panduan(): void
    {
        $this->get('/portal/login')
            ->assertOk()
            ->assertSee('Masuk ke portal')
            ->assertSee('Belum punya akun?')
            ->assertSee('Cara mengirim surat lewat portal')
            ->assertDontSee('Masuk lewat halaman pegawai')
            // Spinner tersembunyi sampai tombol diklik (tidak ada display inline pada elemen loading).
            ->assertSee('class="pl-loading" wire:loading.inline-flex', false);

        // Pengirim: login berhasil lewat form baru.
        Filament::setCurrentPanel(Filament::getPanel('portal'));
        Livewire::test(\App\Filament\Portal\Pages\Auth\Login::class)
            ->fillForm(['login' => 'ext-dinkes', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($this->sender);

        // Tombol Panduan (panel samping) di halaman Surat Masuk portal & admin.
        Livewire::test(\App\Filament\Portal\Resources\Letters\Pages\ListLetters::class)
            ->assertActionVisible('panduan')
            ->mountAction('panduan')
            ->assertActionMounted('panduan');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->secretary);
        Livewire::test(\App\Filament\Admin\Resources\IncomingLetters\Pages\ListIncomingLetters::class)
            ->assertActionVisible('panduan')
            ->mountAction('panduan')
            ->assertActionMounted('panduan');
    }

    public function test_status_tidak_valid_ditolak(): void
    {
        $letter = $this->submit();

        $this->expectException(ValidationException::class);
        app(IncomingLetterWorkflow::class)->dispatchToDirector($letter, $this->secretary, $this->director);
    }

    public function test_pengirim_hanya_melihat_surat_sendiri_dan_tidak_bisa_masuk_admin(): void
    {
        $mine = $this->submit();
        $otherSender = $this->user('ext-lain', null, ['is_external' => true, 'unit_id' => null, 'department_id' => null]);
        $otherSender->assignRole(RoleAccess::ensureExternalRole());

        // Surat internal perusahaan yang sama tidak terlihat oleh pengirim.
        $this->actingAs($this->secretary);
        IncomingLetter::create(['pengirim' => 'X', 'perihal' => 'Internal', 'tanggal_terima' => today(), 'unit_id' => $this->unit->id]);

        $this->assertSame([$mine->id], IncomingLetter::query()->access($this->sender)->pluck('id')->all());
        $this->assertSame(0, IncomingLetter::query()->access($otherSender)->count());
        $this->assertFalse($otherSender->can('view', $mine));

        // Panel: eksternal hanya portal, internal tidak ke portal.
        $this->assertFalse($this->sender->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($this->sender->canAccessPanel(Filament::getPanel('portal')));
        $this->assertFalse($this->secretary->canAccessPanel(Filament::getPanel('portal')));

        // File: pemilik boleh, pengirim lain 403.
        Storage::disk('documents')->put('surat-masuk/portal/x.pdf', '%PDF-1.4');
        $mine->forceFill(['file_path' => 'surat-masuk/portal/x.pdf'])->save();
        $this->actingAs($this->sender)->get(route('surat-masuk.file', $mine))->assertOk();
        $this->actingAs($otherSender)->get(route('surat-masuk.file', $mine))->assertForbidden();

        // Halaman portal: daftar & detail milik sendiri.
        $this->actingAs($this->sender)->get(LetterResource::getUrl('view', ['record' => $mine], panel: 'portal'))->assertOk();
        $this->actingAs($this->sender)->get('/admin')->assertForbidden();
        $this->actingAs($this->sender)->get(LetterResource::getUrl('index', panel: 'portal'))->assertOk()->assertSee('Kirim Surat');
        $this->actingAs($this->sender)->get('/portal/panduan')->assertOk()->assertSee('Simpan kode lacak')->assertDontSee('Buat akun pengirim');
        // Ganti user: buang sesi lama supaya AuthenticateSession tidak menendang keluar.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->secretary)->get('/admin/panduan-surat-masuk')->assertOk()->assertSee('Buat akun pengirim')->assertSee('Tanggapi &amp; Tunjuk PIC', false);
        $this->actingAs($this->secretary)->get(\App\Filament\Admin\Resources\IncomingLetters\IncomingLetterResource::getUrl('view', ['record' => $mine], panel: 'admin'))
            ->assertOk()->assertSee('Timeline');
    }

    /** Akun pengirim hanya melihat menu surat masuk (Surat Saya, Panduan, Profil); fitur DCMS lain tertutup. */
    public function test_akun_pengirim_hanya_punya_menu_surat_masuk(): void
    {
        $html = $this->actingAs($this->sender)->get('/portal/surat')->assertOk()->getContent();

        preg_match_all('#href="'.preg_quote(url('/'), '#').'(/[^"]*)"#', $html, $m);
        $paths = collect($m[1])->reject(fn (string $p) => preg_match('#^/(branding|fonts|css|js|vendor|build)/#', $p))->unique()->sort()->values()->all();

        $this->assertSame(['/portal', '/portal/panduan', '/portal/profile', '/portal/surat', '/portal/surat/kirim'], $paths);

        foreach (['/admin', '/admin/documents', '/admin/meetings', '/admin/surat-masuk', '/admin/users', '/admin/pengirim-eksternal'] as $url) {
            $this->actingAs($this->sender)->get($url)->assertForbidden();
        }
    }

    public function test_tombol_buat_akun_pengirim_hanya_untuk_sekre(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->secretary);
        Livewire::test(\App\Filament\Admin\Resources\IncomingLetters\Pages\ListIncomingLetters::class)
            ->assertActionVisible('buat_akun_pengirim')
            ->assertActionHasUrl('buat_akun_pengirim', \App\Filament\Admin\Resources\ExternalSenders\ExternalSenderResource::getUrl('index', ['action' => 'create']));

        // ?action=create: halaman terbuka dan form "Buat Akun" dibuka otomatis oleh Filament di browser.
        $this->get(\App\Filament\Admin\Resources\ExternalSenders\ExternalSenderResource::getUrl('index', ['action' => 'create']))
            ->assertOk()
            ->assertSee('Salin Link Portal')
            ->assertDontSee('Link portal disalin');

        Livewire::test(ManageExternalSenders::class)
            ->mountAction('copy_portal_link')
            ->assertActionMounted('copy_portal_link');

        $this->actingAs($this->pic);
        Livewire::test(\App\Filament\Admin\Resources\IncomingLetters\Pages\ListIncomingLetters::class)
            ->assertActionHidden('buat_akun_pengirim');
    }

    public function test_sekre_membuat_akun_pengirim_dikelola_perusahaannya(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->secretary);

        Livewire::test(ManageExternalSenders::class)
            ->callAction('create', [
                'name' => 'Budi',
                'instansi' => 'PT Mitra',
                'email' => 'budi@mitra.test',
                'username' => 'ext-budi',
                'password' => 'rahasia123',
                'company_id' => $this->otherCompany->id, // diabaikan: sekre biasa dikunci ke perusahaannya
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $user = User::where('username', 'ext-budi')->firstOrFail();
        $this->assertTrue($user->is_external);
        $this->assertSame($this->company->id, $user->company_id);
        $this->assertTrue($user->hasRole(RoleAccess::PENGIRIM_EKSTERNAL_ROLE));
    }

    public function test_halaman_detail_admin_menampilkan_aksi_sesuai_peran(): void
    {
        $letter = $this->submit();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->secretary);
        Livewire::test(ViewIncomingLetter::class, ['record' => $letter->getKey()])
            ->assertActionVisible('accept')
            ->callAction('accept')
            ->assertActionVisible('dispatch_director')
            ->callAction('dispatch_director', ['company_id' => $this->company->id, 'director_id' => $this->director->id]);

        $this->actingAs($this->director);
        Livewire::test(ViewIncomingLetter::class, ['record' => $letter->getKey()])
            ->assertActionVisible('assign_pic')
            ->callAction('assign_pic', ['pic_ids' => [$this->pic->id], 'tanggapan' => 'OK']);

        $this->actingAs($this->pic);
        Livewire::test(ViewIncomingLetter::class, ['record' => $letter->getKey()])
            ->assertActionHidden('assign_pic')
            ->assertActionVisible('progress')
            ->callAction('complete', ['note' => 'Beres']);

        $this->assertSame(IncomingLetter::STATUS_SELESAI, $letter->fresh()->status);
    }
}
