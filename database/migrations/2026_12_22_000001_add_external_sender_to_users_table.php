<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun pengirim surat eksternal: dibuat sekretariat, dikunci ke satu perusahaan (company_id),
 * hanya bisa masuk ke panel /portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'is_external')) {
                $table->boolean('is_external')->default(false)->index()
                    ->comment('Akun pengirim surat eksternal (portal)');
            }
            if (! Schema::hasColumn('users', 'instansi')) {
                $table->string('instansi')->nullable()->comment('Instansi pengirim eksternal');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_external']);
            $table->dropColumn(['is_external', 'instansi']);
        });
    }
};
