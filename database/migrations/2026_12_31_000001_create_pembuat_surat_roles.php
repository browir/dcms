<?php

use App\Support\RoleAccess;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/**
 * Role "pembuat_surat" (komite, kepala unit/instalasi) dan "akses_penomoran" (tambahan untuk
 * manajemen). Belum diberikan ke siapa pun; pemberian lewat `php artisan surat:beri-akses`.
 */
return new class extends Migration
{
    public function up(): void
    {
        RoleAccess::ensureLetterRoles();
    }

    public function down(): void
    {
        Role::query()
            ->whereIn('name', [RoleAccess::PEMBUAT_SURAT_ROLE, RoleAccess::AKSES_PENOMORAN_ROLE])
            ->where('guard_name', 'web')
            ->delete();
    }
};
