<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor untuk surat yang dibuat di luar sistem (mis. diketik di Word). Nomor seperti ini
 * tidak perlu diisi dokumen resmi, jadi tidak dihitung "Belum diisi".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('letter_numbers', function (Blueprint $table): void {
            $table->boolean('is_external')->default(false)->after('deskripsi');
        });
    }

    public function down(): void
    {
        Schema::table('letter_numbers', function (Blueprint $table): void {
            $table->dropColumn('is_external');
        });
    }
};
