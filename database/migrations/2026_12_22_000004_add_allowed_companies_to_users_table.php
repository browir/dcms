<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengirim eksternal bisa mengirim ke beberapa perusahaan (induk / anak perusahaan).
 * allowed_company_ids = daftar company_id tujuan yang diizinkan; NULL = semua perusahaan.
 * users.company_id untuk akun eksternal berarti perusahaan pengelola akun (sekretariatnya).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'allowed_company_ids')) {
                $table->json('allowed_company_ids')->nullable()
                    ->comment('Pengirim eksternal: perusahaan tujuan yang diizinkan, NULL = semua');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('allowed_company_ids');
        });
    }
};
