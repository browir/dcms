<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panjang digit nomor urut surat/dokumen per perusahaan (zero-padding).
 * Default 3 (001). RSU Syifa Medika Banjarbaru memakai 4 digit (0001).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->unsignedTinyInteger('nomor_digit')->default(3)->after('kode_surat');
        });

        DB::table('companies')
            ->where('name', 'like', '%Syifa Medika Banjarbaru%')
            ->update(['nomor_digit' => 4]);
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('nomor_digit');
        });
    }
};
