<?php

use App\Support\RoleAccess;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/**
 * Role "pengirim_eksternal" untuk akun portal surat masuk, supaya langsung tampil di
 * Peran & Hak Akses tanpa menunggu akun pertama dibuat / seeder dijalankan.
 * Izin: ViewAny & View:IncomingLetter (cakupan dikunci ke surat yang diupload sendiri).
 */
return new class extends Migration
{
    public function up(): void
    {
        RoleAccess::ensureExternalRole();
    }

    public function down(): void
    {
        Role::query()->where('name', RoleAccess::PENGIRIM_EKSTERNAL_ROLE)->where('guard_name', 'web')->delete();
    }
};
