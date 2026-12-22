<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alur surat masuk lewat portal: pengirim eksternal upload → sekre terima/kembalikan →
 * disposisi ke direktur → direktur tunjuk PIC → PIC tindak lanjut → selesai.
 * Setiap langkah dicatat di incoming_letter_events (timeline) dan disposisinya di
 * incoming_letter_dispositions (banyak baris, riwayat tidak tertimpa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incoming_letters', function (Blueprint $table) {
            // Surat dari portal belum punya nomor agenda sampai diterima sekretariat.
            $table->string('nomor_agenda', 50)->nullable()->change();
            $table->unsignedInteger('nomor_urut')->nullable()->change();
            $table->unsignedSmallInteger('tahun')->nullable()->change();

            $table->string('source', 20)->default('internal')->after('company_id')
                ->comment('internal = dicatat sekre, portal = diupload pengirim eksternal');
            $table->string('tracking_code', 20)->nullable()->unique()->after('source');
            $table->foreignId('submitted_by')->nullable()->after('created_by')
                ->constrained('users')->nullOnDelete()->comment('Akun pengirim eksternal');
            $table->foreignId('director_id')->nullable()->after('submitted_by')
                ->constrained('users')->nullOnDelete()->comment('Direktur tujuan disposisi');
            $table->text('return_reason')->nullable()->after('status')
                ->comment('Alasan dikembalikan/ditolak sekretariat');
            $table->text('completion_note')->nullable()->after('completed_at')
                ->comment('Hasil tindak lanjut');
        });

        Schema::create('incoming_letter_dispositions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incoming_letter_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->comment('direktur | pic | terusan');
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('instruksi')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['to_user_id', 'completed_at']);
            $table->index(['incoming_letter_id', 'type']);
        });

        Schema::create('incoming_letter_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incoming_letter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40);
            $table->string('title');
            $table->text('note')->nullable();
            $table->boolean('is_public')->default(true)->comment('Tampil di timeline pengirim eksternal');
            $table->timestamps();

            $table->index(['incoming_letter_id', 'created_at']);
        });

        $this->backfill();
    }

    /** Surat lama: buat event pencatatan + disposisi dari kolom forwarded_* supaya timeline-nya tidak kosong. */
    private function backfill(): void
    {
        DB::table('incoming_letters')->orderBy('id')->chunkById(200, function ($letters): void {
            $events = [];
            $dispositions = [];

            foreach ($letters as $letter) {
                $events[] = [
                    'incoming_letter_id' => $letter->id,
                    'actor_id' => $letter->created_by,
                    'event' => 'dicatat',
                    'title' => 'Surat dicatat sekretariat',
                    'note' => $letter->nomor_agenda ? "Nomor agenda {$letter->nomor_agenda}" : null,
                    'is_public' => true,
                    'created_at' => $letter->created_at,
                    'updated_at' => $letter->created_at,
                ];

                if ($letter->forwarded_to) {
                    $dispositions[] = [
                        'incoming_letter_id' => $letter->id,
                        'type' => 'terusan',
                        'from_user_id' => $letter->forwarded_by,
                        'to_user_id' => $letter->forwarded_to,
                        'instruksi' => $letter->forward_notes,
                        'created_at' => $letter->forwarded_at ?? $letter->updated_at,
                        'updated_at' => $letter->forwarded_at ?? $letter->updated_at,
                    ];
                    $events[] = [
                        'incoming_letter_id' => $letter->id,
                        'actor_id' => $letter->forwarded_by,
                        'event' => 'diteruskan',
                        'title' => 'Surat diteruskan untuk ditindaklanjuti',
                        'note' => $letter->forward_notes,
                        'is_public' => false,
                        'created_at' => $letter->forwarded_at ?? $letter->updated_at,
                        'updated_at' => $letter->forwarded_at ?? $letter->updated_at,
                    ];
                }

                if ($letter->status === 'selesai') {
                    $events[] = [
                        'incoming_letter_id' => $letter->id,
                        'actor_id' => null,
                        'event' => 'selesai',
                        'title' => 'Surat selesai ditindaklanjuti',
                        'note' => null,
                        'is_public' => true,
                        'created_at' => $letter->completed_at ?? $letter->updated_at,
                        'updated_at' => $letter->completed_at ?? $letter->updated_at,
                    ];
                }
            }

            DB::table('incoming_letter_events')->insert($events);
            if ($dispositions) {
                DB::table('incoming_letter_dispositions')->insert($dispositions);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_letter_events');
        Schema::dropIfExists('incoming_letter_dispositions');

        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->dropForeign(['submitted_by']);
            $table->dropForeign(['director_id']);
            $table->dropUnique(['tracking_code']);
            $table->dropColumn(['source', 'tracking_code', 'submitted_by', 'director_id', 'return_reason', 'completion_note']);
        });
    }
};
