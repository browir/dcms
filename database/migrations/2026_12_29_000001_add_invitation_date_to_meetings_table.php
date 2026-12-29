<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal surat undangan asli untuk rapat yang baru dicatat belakangan di DCMS.
 * NULL = undangan dibuat di DCMS, tanggal surat mengikuti created_at.
 *
 * Diisi untuk Rakor Bulanan Tim RME 29 Juni 2026 (undangan asli 27 Juni 2026). created_at
 * tidak diubah; PDF undangan mencantumkan tanggal asli beserta tanggal pencatatannya,
 * sehingga kalimat "Input susulan" di catatan rapat tidak diperlukan lagi.
 */
return new class extends Migration
{
    private const NOTE = '#<p>\s*<em>\s*Input susulan:.*?</em>\s*</p>#s';

    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table): void {
            $table->date('invitation_date')->nullable()->after('created_by');
        });

        foreach ($this->rapat()->where('content', 'like', '%Input susulan%')->get(['id', 'content']) as $meeting) {
            DB::table('meetings')->where('id', $meeting->id)->update([
                'invitation_date' => '2026-06-27',
                'content' => preg_replace(self::NOTE, '', $meeting->content, 1),
            ]);
        }
    }

    public function down(): void
    {
        // Kembalikan penanda yang dipakai down() migration input rapat.
        foreach ($this->rapat()->whereNotNull('invitation_date')->get(['id', 'content', 'created_at']) as $meeting) {
            $tanggalInput = Carbon::parse($meeting->created_at)->locale('id')->translatedFormat('j F Y');

            DB::table('meetings')->where('id', $meeting->id)->update([
                'content' => '<p><em>Input susulan: rapat dilaksanakan 29 Juni 2026 dan dimasukkan ke DCMS pada '.$tanggalInput.'.</em></p>'.$meeting->content,
            ]);
        }

        Schema::table('meetings', function (Blueprint $table): void {
            $table->dropColumn('invitation_date');
        });
    }

    private function rapat(): Builder
    {
        return DB::table('meetings')
            ->where('title', 'Rakor Bulanan Tim RME')
            ->where('date_time', '2026-06-29 09:15:00');
    }
};
