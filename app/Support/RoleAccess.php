<?php

namespace App\Support;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Izin dasar per role DCMS. Hanya MENAMBAH izin (tidak mencabut), jadi aman dijalankan
 * ulang dan tidak menimpa pengaturan yang dibuat admin di Peran & Hak Akses.
 *
 * - pegawai  : role default karyawan (SSO). Cakupan data tetap dibatasi scope access() di model.
 * - kepala_unit : pegawai + ambil nomor dokumen/surat keluar (tanpa ubah nomor/surat terbit).
 * - pembuat_surat : pegawai tanpa surat masuk + ambil nomor; hanya melihat nomor miliknya sendiri
 *   (lihat User::seesOnlyOwnLetterNumbers()).
 * - akses_penomoran : hanya izin register nomor, dipasang sebagai tambahan role lain (manajemen).
 * - kabid    : pegawai + review/ACC dokumen tingkat Kabid + kirim pengingat.
 * - direktur : kabid + ACC dokumen tingkat Direktur.
 * - super_admin : semua izin (config Shield define_via_gate=false, jadi harus eksplisit).
 */
class RoleAccess
{
    /** Widget Beranda. Atur tampil/tidaknya per role di Peran & Hak Akses → Widget. */
    public const DASHBOARD_WIDGETS = [
        'View:EmployeeActivityHubWidget',
        'View:ModuleOverviewWidget',
        'View:AgendaRoomsWidget',
        'View:FollowUpWidget',
        'View:NumberingDocumentsWidget',
        'View:MyCalendarWidget',
    ];

    public const PEGAWAI = [
        ...self::DASHBOARD_WIDGETS,
        // Dokumen: lihat, ambil nomor & isi dokumen, revisi dokumen sendiri, usulan revisi
        'ViewAny:Document',
        'View:Document',
        'Create:Document',
        'Update:Document',
        'ViewAny:DocumentChangeRequest',
        'View:DocumentChangeRequest',
        'Create:DocumentChangeRequest',
        'View:ComplianceHub',
        'View:MyBookmarks',
        // Surat masuk: membaca surat untuk unitnya (mencatat surat diatur per role)
        'ViewAny:IncomingLetter',
        'View:IncomingLetter',
        // Rapat: buat & ikuti rapat; notulis perlu Update untuk mengisi notulen
        'ViewAny:Meeting',
        'View:Meeting',
        'Create:Meeting',
        'Update:Meeting',
        // Pengingat pribadi
        'access_reminder_hub',
        'create_own_reminder',
        'create_personal_reminder',
    ];

    /**
     * Kepala Unit/Ruangan: pegawai + akses register Nomor Dokumen (ambil nomor untuk dokumen
     * maupun surat keluar, termasuk surat yang dibuat di luar sistem). Sengaja TIDAK diberi
     * CreateManual:*, edit_letter_perihal maupun Delete:*, jadi nomor/surat yang sudah
     * terbit tidak bisa diubah.
     */
    public const KEPALA_UNIT = [
        ...self::PEGAWAI,
        'ViewAny:LetterNumber',
        'View:LetterNumber',
        'Create:LetterNumber',
    ];

    public const PEMBUAT_SURAT_ROLE = 'pembuat_surat';

    public const AKSES_PENOMORAN_ROLE = 'akses_penomoran';

    /** Izin register Nomor Dokumen: lihat & ambil nomor, tanpa ubah/hapus/nomor manual. */
    public const AKSES_PENOMORAN = [
        'ViewAny:LetterNumber',
        'View:LetterNumber',
        'Create:LetterNumber',
    ];

    public const KABID = [
        ...self::PEGAWAI,
        'review_document',
        'approve_document_kabid',
        'View:AuditTrail',
        'View:RecycleBin',
        'send_mandatory_read_reminder',
        'send_meeting_reminder',
        'send_expiry_reminder',
    ];

    public const DIREKTUR = [
        ...self::KABID,
        'approve_document_direktur',
    ];

    public const PENGIRIM_EKSTERNAL_ROLE = 'pengirim_eksternal';

    /**
     * Pengirim surat eksternal (panel /portal): hanya melihat surat yang ia upload sendiri.
     * Cakupan data dikunci di IncomingLetter::scopeAccess (submitted_by), upload lewat
     * resource portal (bukan izin Create:IncomingLetter, yang berarti akses seluruh perusahaan).
     */
    public const PENGIRIM_EKSTERNAL = [
        'ViewAny:IncomingLetter',
        'View:IncomingLetter',
    ];

    /** Izin widget yang class-nya sudah dihapus (tampil sebagai sampah di Peran & Hak Akses). */
    public const STALE = [
        'View:DocumentAnalyticsWidget',
        'View:DocumentExpiryWidget',
        'View:MeetingCardsWidget',
        'View:MeetingInvitedWidget',
        'View:MeetingStatsWidget',
        'View:MeetingTodayWidget',
        'View:PriorityActionsWidget',
        'View:QuickAccessHubWidget',
        'View:DocumentManagementDashboard',
        // Halaman yang tidak memakai izin View:<Page> (lihat config filament-shield pages.exclude)
        'View:Dashboard',
        'View:ReminderHub',
    ];

    /**
     * Komite, kepala unit & kepala instalasi yang membuat surat keluar sendiri: seperti pegawai,
     * tanpa menu Surat Masuk. Izin antar-role digabung, jadi role ini harus MENGGANTIKAN
     * pegawai/user/kepala_unit, bukan ditambahkan di atasnya.
     *
     * @return array<int, string>
     */
    public static function pembuatSurat(): array
    {
        return [
            ...array_values(array_diff(self::PEGAWAI, ['ViewAny:IncomingLetter', 'View:IncomingLetter'])),
            ...self::AKSES_PENOMORAN,
            // Agenda: sudah dimiliki role "user" di server, jangan hilang saat rolenya diganti.
            'View:Agenda',
            'Create:Agenda',
            'Update:Agenda',
        ];
    }

    /**
     * Buat role beserta izin dasarnya HANYA kalau belum ada, supaya izin yang diatur admin tidak ditimpa.
     *
     * @param  array<int, string>  $permissions
     */
    public static function ensureExists(string $name, array $permissions): void
    {
        if (Role::query()->where('name', $name)->where('guard_name', 'web')->exists()) {
            return;
        }

        Role::create(['name' => $name, 'guard_name' => 'web'])->givePermissionTo(
            collect($permissions)->unique()->map(fn (string $p) => Permission::findOrCreate($p, 'web'))
        );
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Role pembuat_surat & akses_penomoran + izinnya (dipakai migrasi & command pemberian role). */
    public static function ensureLetterRoles(): void
    {
        $roles = [
            self::PEMBUAT_SURAT_ROLE => self::pembuatSurat(),
            self::AKSES_PENOMORAN_ROLE => self::AKSES_PENOMORAN,
        ];

        foreach ($roles as $name => $permissions) {
            Role::findOrCreate($name, 'web')->givePermissionTo(
                collect($permissions)->map(fn (string $p) => Permission::findOrCreate($p, 'web'))
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Role pengirim eksternal + izinnya, dibuat saat dibutuhkan (tanpa harus menjalankan seeder). */
    public static function ensureExternalRole(): Role
    {
        $role = Role::findOrCreate(self::PENGIRIM_EKSTERNAL_ROLE, 'web');
        $role->givePermissionTo(
            collect(self::PENGIRIM_EKSTERNAL)->map(fn (string $p) => Permission::findOrCreate($p, 'web'))
        );
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    public static function sync(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->whereIn('name', self::STALE)->where('guard_name', 'web')->delete();

        // Semua izin resource/page/widget/custom yang dikenal Shield harus ada, supaya
        // super_admin lengkap dan semuanya bisa dicentang di Peran & Hak Akses.
        foreach (self::shieldPermissions() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $roles = [
            config('keycloak-sso.dcms.default_role', 'pegawai') => self::PEGAWAI,
            'user' => self::PEGAWAI,
            'kepala_unit' => self::KEPALA_UNIT,
            self::PEMBUAT_SURAT_ROLE => self::pembuatSurat(),
            self::AKSES_PENOMORAN_ROLE => self::AKSES_PENOMORAN,
            'kabid' => self::KABID,
            'direktur' => self::DIREKTUR,
            self::PENGIRIM_EKSTERNAL_ROLE => self::PENGIRIM_EKSTERNAL,
        ];

        foreach ($roles as $name => $permissions) {
            Role::findOrCreate($name, 'web')->givePermissionTo(
                collect($permissions)->unique()->map(fn (string $permission) => Permission::findOrCreate($permission, 'web'))
            );
        }

        Role::findOrCreate('super_admin', 'web')->givePermissionTo(Permission::query()->where('guard_name', 'web')->get());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array<int, string> */
    public static function shieldPermissions(): array
    {
        return collect(FilamentShield::getResources() ?? [])
            ->flatMap(fn (array $resource) => collect($resource['permissions'])->pluck('key'))
            ->merge(collect(FilamentShield::getPages() ?? [])->flatMap(fn (array $page) => array_keys($page['permissions'])))
            ->merge(collect(FilamentShield::getWidgets() ?? [])->flatMap(fn (array $widget) => array_keys($widget['permissions'])))
            ->merge(array_keys(FilamentShield::getCustomPermissions() ?? []))
            ->unique()
            ->values()
            ->all();
    }
}
