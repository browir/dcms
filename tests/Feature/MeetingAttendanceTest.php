<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\Meetings\Pages\ViewMeeting;
use App\Http\Controllers\MeetingVerificationController;
use App\Models\Company;
use App\Models\Department;
use App\Models\Meeting;
use App\Models\Unit;
use App\Models\User;
use App\Services\DocumentConversionService;
use App\Support\RoleAccess;
use chillerlan\QRCode\QRCode;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Absensi rapat oleh notulis (terbuka selama rapat + 30 menit) dan ekspor PDF undangan/absensi. */
class MeetingAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Unit $unit;

    private User $notulis;

    private User $peserta;

    private Meeting $meeting;

    protected function setUp(): void
    {
        parent::setUp();

        RoleAccess::sync();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Carbon::setTestNow('2026-12-20 08:00');

        $this->company = Company::create(['name' => 'RSU Syifa Medika Banjarbaru', 'code' => 'RSUSMBJB', 'kode_surat' => 'RSUSM', 'nomor_digit' => 4]);
        $department = Department::create(['name' => 'Umum', 'code' => 'UMM', 'company_id' => $this->company->id]);
        $this->unit = Unit::create(['name' => 'Kepegawaian', 'prefix' => '2', 'department_id' => $department->id]);

        $this->notulis = $this->user('Notulis Rapat', 'notulis');
        $this->peserta = $this->user('Peserta Rapat', 'peserta');

        $this->meeting = Meeting::create([
            'title' => 'Rapat Koordinasi',
            'doc_number' => '0001/G.2/RSUSM/XII/2026',
            'agenda' => 'Evaluasi pelayanan',
            'date_time' => '2026-12-20 09:00',
            'end_time' => '2026-12-20 10:00',
            'location' => 'Aula',
            'status' => 'scheduled',
            'company_id' => $this->company->id,
            'department_id' => $department->id,
            'unit_id' => $this->unit->id,
            'created_by' => $this->notulis->id,
            'notulis_id' => $this->notulis->id,
        ]);
        $this->meeting->participants()->attach([$this->notulis->id, $this->peserta->id]);
    }

    private function user(string $name, string $username): User
    {
        $user = User::create([
            'name' => $name,
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => 'password',
            'company_id' => $this->company->id,
            'department_id' => $this->unit->department_id,
            'unit_id' => $this->unit->id,
        ]);
        $user->assignRole('pegawai');

        return $user;
    }

    public function test_jendela_absensi_mulai_rapat_sampai_selesai_plus_30_menit(): void
    {
        $this->assertFalse($this->meeting->isAttendanceOpen(Carbon::parse('2026-12-20 08:59')));
        $this->assertTrue($this->meeting->isAttendanceOpen(Carbon::parse('2026-12-20 09:00')));
        $this->assertTrue($this->meeting->isAttendanceOpen(Carbon::parse('2026-12-20 10:29')));
        $this->assertTrue($this->meeting->isAttendanceOpen(Carbon::parse('2026-12-20 10:30')));
        $this->assertFalse($this->meeting->isAttendanceOpen(Carbon::parse('2026-12-20 10:31')));
    }

    public function test_hanya_notulis_yang_bisa_mengisi_absensi(): void
    {
        $now = Carbon::parse('2026-12-20 09:15');

        $this->assertTrue($this->meeting->canRecordAttendance($this->notulis, $now));
        $this->assertFalse($this->meeting->canRecordAttendance($this->peserta, $now));
        $this->assertFalse($this->meeting->canRecordAttendance($this->notulis, Carbon::parse('2026-12-20 11:00')));
    }

    public function test_notulis_mengisi_absensi_saat_rapat_berlangsung(): void
    {
        Carbon::setTestNow('2026-12-20 09:15');
        $this->actingAs($this->notulis);

        Livewire::test(ViewMeeting::class, ['record' => $this->meeting->getRouteKey()])
            ->assertOk()
            ->callAction('isi_absensi', [
                'rows' => [
                    ['user_id' => $this->notulis->id, 'presence' => 'hadir', 'presence_note' => null],
                    ['user_id' => $this->peserta->id, 'presence' => 'izin', 'presence_note' => 'Dinas luar'],
                ],
            ])
            ->assertHasNoActionErrors();

        $pivot = $this->meeting->participants()->where('users.id', $this->peserta->id)->first()->pivot;
        $this->assertSame('izin', $pivot->presence);
        $this->assertSame('Dinas luar', $pivot->presence_note);
        $this->assertSame($this->notulis->id, (int) $pivot->presence_by);
        $this->assertNotNull($pivot->presence_at);
    }

    public function test_absensi_tidak_tersimpan_di_luar_jendela(): void
    {
        Carbon::setTestNow('2026-12-20 11:00');
        $this->actingAs($this->notulis);

        Livewire::test(ViewMeeting::class, ['record' => $this->meeting->getRouteKey()])
            ->assertOk()
            ->assertActionDisabled('isi_absensi');

        $this->assertFalse($this->meeting->hasPresenceData());
    }

    public function test_pdf_undangan_dan_absensi_bisa_diunduh(): void
    {
        $this->meeting->participants()->updateExistingPivot($this->peserta->id, ['presence' => 'hadir', 'presence_at' => now()]);
        $this->actingAs($this->peserta);

        $this->get(route('rapat.undangan', $this->meeting->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('rapat.absensi', $this->meeting->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_jabatan_penanda_tangan_undangan_mengikuti_unit_pembuat_rapat(): void
    {
        $sekretaris = Unit::create(['name' => 'Sekretaris Banjarbaru', 'prefix' => '3', 'department_id' => $this->unit->department_id]);
        $this->meeting->update(['unit_id' => $sekretaris->id]);
        $meeting = $this->meeting->fresh();

        $rsu = view('pdf.meeting-invitation-rsu', ['meeting' => $meeting])->render();
        $this->assertStringContainsString('Hormat kami,<br><strong>Kepegawaian,</strong>', $rsu);

        $umum = view('pdf.meeting-invitation', ['meeting' => $meeting])->render();
        $this->assertStringContainsString('<div>Kepegawaian</div>', $umum);
        $this->assertStringNotContainsString('<div>Sekretaris Banjarbaru</div>', $umum);
    }

    public function test_pdf_rapat_memuat_keterangan_dan_qr_dcms(): void
    {
        $keterangan = [
            'pdf.meeting-attendance-rsu' => 'Absensi ini dicatat melalui aplikasi DCMS.',
            'pdf.meeting-attendance' => 'Absensi ini dicatat melalui aplikasi DCMS.',
            'pdf.meeting-invitation-rsu' => 'Undangan ini dibuat melalui aplikasi DCMS.',
            'pdf.meeting-invitation' => 'Undangan ini dibuat melalui aplikasi DCMS.',
        ];

        foreach ($keterangan as $view => $teks) {
            $html = view($view, ['meeting' => $this->meeting])->render();
            if (str_ends_with($view, '-rsu')) {
                // Pembangun surat RSU menulis ulang tabel tanda tangan; QR harus tetap ada.
                $html = DocumentConversionService::normalizeDocumentTables(DocumentConversionService::alignSignatureBlockToRight($html));
            }
            $this->assertStringContainsString($teks, $html);

            $this->assertStringNotContainsString('Pindai untuk', $html);
            $this->assertSame(1, preg_match('#data:image/png;base64,([^"]+)" alt="QR DCMS"#', $html, $qr));
            $this->assertSame(
                MeetingVerificationController::url($this->meeting, str_contains($view, 'attendance') ? 'absensi' : 'undangan'),
                (string) (new QRCode)->readFromBlob(base64_decode($qr[1])),
            );
        }
    }

    public function test_halaman_verifikasi_bisa_dibuka_tanpa_login(): void
    {
        foreach (['undangan' => 'Undangan Rapat', 'absensi' => 'Daftar Hadir Rapat'] as $jenis => $label) {
            $this->get(MeetingVerificationController::url($this->meeting, $jenis))
                ->assertOk()
                ->assertSee('Dokumen Terverifikasi')
                ->assertSee('Dokumen ini terbit dari aplikasi DCMS.')
                ->assertSee($label)
                ->assertSee('0001/G.2/RSUSM/XII/2026')
                ->assertDontSee('Peserta Rapat')
                ->assertDontSee('Rapat ini telah dibatalkan.');
        }

        $this->assertGuest();
    }

    public function test_halaman_verifikasi_menandai_rapat_dibatalkan(): void
    {
        $this->meeting->update(['status' => 'cancelled']);

        $this->get(MeetingVerificationController::url($this->meeting, 'undangan'))
            ->assertOk()
            ->assertSee('Rapat ini telah dibatalkan.');
    }

    public function test_halaman_verifikasi_menolak_tautan_palsu_dan_rapat_terhapus(): void
    {
        $url = MeetingVerificationController::url($this->meeting, 'undangan');
        $tidakSah = [
            route('rapat.verifikasi', ['meeting' => $this->meeting->id, 'jenis' => 'undangan']),
            str_replace('/undangan', '/absensi', $url),
            str_replace("/{$this->meeting->id}/", '/999/', $url),
        ];

        foreach ($tidakSah as $tautan) {
            $this->get($tautan)
                ->assertNotFound()
                ->assertSee('Dokumen Tidak Terverifikasi')
                ->assertDontSee('Rapat Koordinasi');
        }

        $this->meeting->delete();
        $this->get($url)->assertNotFound()->assertSee('Dokumen Tidak Terverifikasi');
    }

    public function test_hanya_rsu_banjarbaru_memakai_kop_rsu(): void
    {
        $this->assertTrue($this->company->usesRsuLetterhead());
        $this->assertFalse((new Company(['name' => 'RSU Syifa Medika Barabai']))->usesRsuLetterhead());
        $this->assertFalse((new Company(['name' => 'PT Syifa Global Group']))->usesRsuLetterhead());
    }

    public function test_pdf_rapat_perusahaan_non_rsu_tetap_bisa_diunduh(): void
    {
        $this->company->update(['name' => 'PT Syifa Global Group']);
        $this->actingAs($this->peserta);

        $this->get(route('rapat.undangan', $this->meeting->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('rapat.absensi', $this->meeting->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_pdf_rapat_ditolak_untuk_user_di_luar_rapat(): void
    {
        $otherCompany = Company::create(['name' => 'PT Lain', 'code' => 'LAIN', 'kode_surat' => 'LAIN']);
        $outsider = User::create([
            'name' => 'Orang Luar',
            'username' => 'luar',
            'email' => 'luar@example.test',
            'password' => 'password',
            'company_id' => $otherCompany->id,
        ]);
        $outsider->assignRole('pegawai');

        $this->actingAs($outsider)
            ->get(route('rapat.undangan', $this->meeting->id))
            ->assertNotFound();
    }
}
