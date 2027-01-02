<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tujuan surat menggantikan isian Perihal di form pengambilan nomor dokumen. Kolom perihal
 * tetap disimpan karena berisi data nomor lama dan surat kegiatan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('letter_numbers', function (Blueprint $table): void {
            $table->string('tujuan')->nullable()->after('perihal');
        });
    }

    public function down(): void
    {
        Schema::table('letter_numbers', function (Blueprint $table): void {
            $table->dropColumn('tujuan');
        });
    }
};
