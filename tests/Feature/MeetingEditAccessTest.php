<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\Meetings\Pages\EditMeeting;
use App\Filament\Admin\Resources\Meetings\Pages\ListMeetings;
use App\Filament\Admin\Resources\Meetings\Pages\ViewMeeting;
use App\Filament\Admin\Widgets\MyCalendarWidget;
use App\Models\Company;
use App\Models\Department;
use App\Models\Meeting;
use App\Models\Unit;
use App\Models\User;
use App\Support\RoleAccess;
use Filament\Facades\Filament;
use Guava\Calendar\ValueObjects\EventDropInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Hanya pembuat, notulis, Sekretaris, dan super_admin yang boleh mengedit rapat. */
class MeetingEditAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_hanya_pembuat_notulis_sekretaris_dan_super_admin_yang_bisa_mengedit_rapat(): void
    {
        RoleAccess::sync();
        Role::findOrCreate('Sekretaris', 'web')->givePermissionTo(RoleAccess::PEGAWAI);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $company = Company::create(['name' => 'RSU Uji', 'code' => 'RSU-U', 'kode_surat' => 'RSUU']);
        $department = Department::create(['name' => 'Uji', 'code' => 'UJI-X', 'company_id' => $company->id]);
        $unit = Unit::create(['name' => 'Unit Uji', 'prefix' => '991', 'department_id' => $department->id, 'company_id' => $company->id]);

        $user = fn (string $username, string $role): User => User::create([
            'name' => $username, 'username' => $username, 'email' => $username.'@example.test', 'password' => 'password',
            'company_id' => $company->id, 'department_id' => $department->id, 'unit_id' => $unit->id, 'is_active' => true,
        ])->assignRole($role);

        $creator = $user('pembuat', 'user');
        $notulis = $user('notulis', 'user');
        $participant = $user('peserta', 'user');

        $meeting = Meeting::create([
            'title' => 'Rapat Uji', 'date_time' => now()->addDay(), 'status' => 'scheduled',
            'company_id' => $company->id, 'department_id' => $department->id, 'unit_id' => $unit->id,
            'created_by' => $creator->id, 'notulis_id' => $notulis->id,
        ]);
        $meeting->participants()->attach([$notulis->id, $participant->id]);

        // Peserta & rekan satu unit tetap bisa melihat, tetapi tidak bisa mengedit.
        $denied = [$participant, $user('rekan', 'user'), $user('pegawai', 'pegawai'), $user('karu', 'kepala_unit'), $user('komite', 'pembuat_surat'), $user('kabid', 'kabid'), $user('direktur', 'direktur')];
        foreach ($denied as $actor) {
            $this->actingAs($actor);
            Livewire::test(ListMeetings::class)->assertTableActionHidden('edit', $meeting);
            Livewire::test(ViewMeeting::class, ['record' => $meeting->id])->assertOk()->assertActionHidden('edit');
            Livewire::test(EditMeeting::class, ['record' => $meeting->id])->assertForbidden();

            // Geser jadwal di kalender Beranda juga ditolak.
            $drop = new \ReflectionMethod(MyCalendarWidget::class, 'onEventDrop');
            $info = (new \ReflectionClass(EventDropInfo::class))->newInstanceWithoutConstructor();
            $this->assertFalse($drop->invoke(new MyCalendarWidget, $info, $meeting));
        }

        foreach ([$creator, $notulis, $user('sekretaris', 'Sekretaris'), $user('admin', 'super_admin')] as $actor) {
            $this->actingAs($actor);
            Livewire::test(ViewMeeting::class, ['record' => $meeting->id])->assertActionVisible('edit');
            Livewire::test(EditMeeting::class, ['record' => $meeting->id])->assertOk();
        }
    }
}
