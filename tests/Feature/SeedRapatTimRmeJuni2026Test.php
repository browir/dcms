<?php

namespace Tests\Feature;

use App\Http\Controllers\MeetingVerificationController;
use App\Models\Company;
use App\Models\Department;
use App\Models\Meeting;
use App\Models\MeetingLocation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/** Migration input susulan rapat Tim RME 29 Juni 2026. */
class SeedRapatTimRmeJuni2026Test extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-12-28 10:00:00';

    private Company $rsu;

    private Company $sgg;

    private Unit $unit;

    /** @var array<string, User> */
    private array $users = [];

    private Meeting $november;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        Mail::fake();
        Notification::fake();
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_28_000001_seed_rapat_tim_rme_29_juni_2026.php');
    }

    private function seedData(): void
    {
        $this->sgg = Company::create(['name' => 'PT. Syifa Global Group', 'code' => 'SGG']);
        $this->rsu = Company::create(['name' => 'RSU Syifa Medika Banjarbaru', 'code' => 'RSUSMBJB']);
        $department = Department::create(['name' => 'Penunjang Medik', 'code' => 'JANGMEDBJB', 'company_id' => $this->rsu->id]);
        $this->unit = Unit::create(['name' => 'Instalasi Rekam Medik', 'prefix' => '25', 'department_id' => $department->id]);

        // Ejaan nama mengikuti data asli.
        $this->user('salisa', $this->sgg);
        $this->user('novie', $this->rsu);
        $this->user('Abdul Latif', $this->rsu);
        $this->user('LUTFI SALISA SETIAWATI', $this->sgg);
        $this->user('Lita Iriyanti', $this->rsu);
        $this->user('Muhammad Khairil Amin', $this->sgg);
        $this->user('Muhammad Wira Margono', $this->sgg);
        $this->user('Muhammad Fadlie, A.Md.RMIK', $this->rsu);
        $this->user('Nur indra', $this->rsu);

        $this->november = $this->meeting('2026-11-13 14:30:00');
    }

    private function user(string $name, Company $company): User
    {
        $username = 'user'.(count($this->users) + 1);

        return $this->users[$name] = User::create([
            'name' => $name,
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => 'password',
            'company_id' => $company->id,
        ]);
    }

    private function meeting(string $dateTime, array $attributes = []): Meeting
    {
        return Meeting::create($attributes + [
            'title' => 'Rakor Bulanan Tim RME',
            'date_time' => $dateTime,
            'status' => 'completed',
            'company_id' => $this->rsu->id,
            'department_id' => $this->unit->department_id,
            'unit_id' => $this->unit->id,
            'created_by' => $this->users['salisa']->id,
        ]);
    }

    private function seeded(): Meeting
    {
        return Meeting::where('date_time', '2026-06-29 09:15:00')->sole();
    }

    public function test_rapat_terbuat_dengan_data_yang_benar(): void
    {
        $this->seedData();

        $this->migration()->up();

        $meeting = $this->seeded();
        $this->assertSame('Rakor Bulanan Tim RME', $meeting->title);
        $this->assertSame('Ruang Rapat RSU Syifa Medika Banjarbaru', $meeting->location);
        $this->assertSame('completed', $meeting->status);
        $this->assertEquals($this->rsu->id, $meeting->company_id);
        $this->assertEquals($this->unit->department_id, $meeting->department_id);
        $this->assertEquals($this->unit->id, $meeting->unit_id);
        $this->assertEquals($this->users['Muhammad Wira Margono']->id, $meeting->created_by);
        $this->assertEquals($this->users['LUTFI SALISA SETIAWATI']->id, $meeting->notulis_id);
        $this->assertSame(self::NOW, $meeting->created_at->toDateTimeString());
        $this->assertSame(self::NOW, $meeting->updated_at->toDateTimeString());
        $this->assertStringContainsString('dimasukkan ke DCMS pada 28 Desember 2026.', $meeting->content);

        foreach (['doc_number', 'end_time', 'meeting_location_id', 'reminder_sent_at', 'file_path', 'attachments'] as $column) {
            $this->assertNull($meeting->{$column}, $column);
        }
    }

    public function test_tujuh_peserta_hadir(): void
    {
        $this->seedData();

        $this->migration()->up();

        $participants = $this->seeded()->participants;
        $this->assertEqualsCanonicalizing([
            'Abdul Latif', 'LUTFI SALISA SETIAWATI', 'Lita Iriyanti', 'Muhammad Khairil Amin',
            'Muhammad Wira Margono', 'Muhammad Fadlie, A.Md.RMIK', 'Nur indra',
        ], $participants->pluck('name')->all());

        foreach ($participants as $participant) {
            $this->assertSame('confirmed', $participant->pivot->attendance);
            $this->assertSame('hadir', $participant->pivot->presence);
            $this->assertNull($participant->pivot->presence_at);
            $this->assertNull($participant->pivot->presence_by);
            $this->assertSame(
                $participant->name === 'Lita Iriyanti'
                    ? 'Input susulan dari notulen; menggantikan Novie Karina'
                    : 'Input susulan dari notulen',
                $participant->pivot->presence_note,
            );
        }
    }

    public function test_sembilan_action_item_dengan_pic_yang_sudah_ditandai_dinotifikasi(): void
    {
        $this->seedData();

        $this->migration()->up();

        $meeting = $this->seeded();
        $latif = $this->users['Abdul Latif']->id;
        $lutfi = $this->users['LUTFI SALISA SETIAWATI']->id;
        $indra = $this->users['Nur indra']->id;
        $khairil = $this->users['Muhammad Khairil Amin']->id;
        $wira = $this->users['Muhammad Wira Margono']->id;

        $this->assertCount(9, $meeting->action_items);
        $this->assertSame(
            [[$indra], [$indra], [$latif], [$lutfi], [$khairil], [$wira], [$lutfi], [$lutfi], [$latif]],
            array_column($meeting->action_items, 'pic_ids'),
        );
        $this->assertSame('Formulir', $meeting->action_items[0]['pembahasan']);
        $this->assertStringEndsWith('Tenggat: 31 Oktober 2026', $meeting->action_items[0]['action_plan']);
        $this->assertEqualsCanonicalizing([$latif, $lutfi, $indra, $khairil, $wira], $meeting->notified_pic_user_ids);
        $this->assertSame([], array_diff($meeting->uniqueActionItemPicUserIds(), $meeting->notified_pic_user_ids));
    }

    public function test_aman_dijalankan_dua_kali(): void
    {
        $this->seedData();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(2, Meeting::count());
        $this->assertSame(7, DB::table('meeting_participants')->count());
    }

    public function test_tidak_menduplikasi_rapat_yang_sudah_diinput_manual_pada_tanggal_sama(): void
    {
        $this->seedData();
        $manual = $this->meeting('2026-06-29 13:00:00');

        $this->migration()->up();

        $this->assertEqualsCanonicalizing([$this->november->id, $manual->id], Meeting::pluck('id')->all());
    }

    public function test_tidak_ada_email_atau_notifikasi_terkirim(): void
    {
        $this->seedData();

        $this->migration()->up();

        $this->seeded();
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_down_hanya_menghapus_rapat_susulan(): void
    {
        $this->seedData();
        $this->migration()->up();
        $this->november->participants()->attach($this->users['Abdul Latif']->id);
        // Judul dan waktu sama, tetapi bukan input susulan.
        $manual = $this->meeting('2026-06-29 09:15:00', ['content' => '<p>Notulen biasa</p>']);

        $this->migration()->down();

        $this->assertEqualsCanonicalizing([$this->november->id, $manual->id], Meeting::pluck('id')->all());
        $this->assertSame([$this->november->id], DB::table('meeting_participants')->pluck('meeting_id')->all());
    }

    public function test_user_tidak_ditemukan_melempar_exception_dan_tidak_menyimpan_apa_pun(): void
    {
        $this->seedData();
        $this->users['Nur indra']->delete();

        try {
            $this->migration()->up();
            $this->fail('Migration seharusnya melempar exception.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Nur Indra', $e->getMessage());
        }

        $this->assertSame([$this->november->id], Meeting::pluck('id')->all());
    }

    public function test_user_ganda_melempar_exception(): void
    {
        $this->seedData();
        $this->user('ABDUL LATIF', $this->rsu);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('"Abdul Latif" di perusahaan RSUSMBJB cocok lebih dari satu');

        $this->migration()->up();
    }

    public function test_lokasi_ditautkan_hanya_jika_nama_persis_sama(): void
    {
        $this->seedData();
        MeetingLocation::create(['name' => 'RUANG RAPAT RSU SYIFA MEDIKA BANJARBARU']);
        $exact = MeetingLocation::create(['name' => 'Ruang Rapat RSU Syifa Medika Banjarbaru']);

        $this->migration()->up();

        $this->assertEquals($exact->id, $this->seeded()->meeting_location_id);
    }

    public function test_tanggal_undangan_asli_dan_catatan_susulan_dipindah_ke_pdf(): void
    {
        $this->seedData();
        $tanggalUndangan = require database_path('migrations/2026_12_29_000001_add_invitation_date_to_meetings_table.php');
        $tanggalUndangan->down();
        $this->migration()->up();

        $tanggalUndangan->up();

        $meeting = $this->seeded();
        $this->assertSame('2026-06-27', $meeting->invitation_date->toDateString());
        $this->assertSame(self::NOW, $meeting->created_at->toDateTimeString());
        $this->assertStringStartsWith('<p>Rapat dipimpin oleh', $meeting->content);
        $this->assertNull($this->november->fresh()->invitation_date);

        $keterangan = 'Undangan asli tertanggal 27 Juni 2026, dicatat di DCMS 28 Desember 2026.';
        foreach (['pdf.meeting-invitation-rsu', 'pdf.meeting-invitation'] as $view) {
            $this->assertStringContainsString($keterangan, view($view, ['meeting' => $meeting])->render());
        }
        $this->get(MeetingVerificationController::url($meeting, 'undangan'))->assertOk()->assertSee($keterangan);

        // Rollback berurutan tetap mengenali dan menghapus rapat susulan.
        $tanggalUndangan->down();
        $this->migration()->down();
        $this->assertSame([$this->november->id], Meeting::pluck('id')->all());
    }

    public function test_database_kosong_berhenti_tanpa_error(): void
    {
        $this->migration()->up();

        $this->assertSame(0, Meeting::count());
    }
}
