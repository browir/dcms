<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi kehadiran rapat yang diisi notulis selama rapat berlangsung.
 * Terpisah dari kolom `attendance` (konfirmasi RSVP undangan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_participants', function (Blueprint $table): void {
            $table->enum('presence', ['hadir', 'izin', 'sakit', 'alpa'])->nullable()->after('attendance');
            $table->string('presence_note')->nullable()->after('presence');
            $table->timestamp('presence_at')->nullable()->after('presence_note');
            $table->foreignId('presence_by')->nullable()->after('presence_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('meeting_participants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('presence_by');
            $table->dropColumn(['presence', 'presence_note', 'presence_at']);
        });
    }
};
