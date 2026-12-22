<?php

namespace App\Services;

use App\Models\IncomingLetter;
use App\Models\IncomingLetterDisposition;
use App\Models\User;
use App\Notifications\IncomingLetterWorkflowNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu perpindahan status surat masuk alur portal:
 *
 *   diajukan ──terima──▶ diterima ──disposisi──▶ disposisi_direktur ──tunjuk PIC──▶ ditindaklanjuti
 *      │  ▲                                                                   │
 *   kembalikan│ upload ulang                                         progres PIC ▼
 *      ▼  │                                                              diproses ──▶ selesai
 *   dikembalikan            diajukan ──tolak──▶ ditolak
 *
 * Tiap langkah: validasi status asal → update → catat event timeline → kirim notifikasi.
 * Surat internal (dicatat sekre, status baru/dibaca) juga bisa didisposisikan ke direktur.
 */
class IncomingLetterWorkflow
{
    /** Sekre bisa mendisposisikan surat dengan status ini ke direktur. */
    public const DISPATCHABLE = [
        IncomingLetter::STATUS_DITERIMA,
        IncomingLetter::STATUS_BARU,
        IncomingLetter::STATUS_DIBACA,
        IncomingLetter::STATUS_DISPOSISI_DIREKTUR,
    ];

    public const PIC_ASSIGNABLE = [
        IncomingLetter::STATUS_DISPOSISI_DIREKTUR,
        IncomingLetter::STATUS_DITINDAKLANJUTI,
        IncomingLetter::STATUS_DIPROSES,
    ];

    /**
     * Pengirim eksternal mengupload surat (status diajukan) ke perusahaan tujuan pilihannya
     * (harus termasuk allowed_company_ids akun). Sekre perusahaan tujuan diberi tahu.
     */
    public function submit(User $sender, array $data): IncomingLetter
    {
        abort_unless($sender->is_external, 403);

        $companyId = isset($data['company_id']) ? (int) $data['company_id'] : null;
        if (! $sender->canSendLetterTo($companyId)) {
            throw ValidationException::withMessages(['company_id' => 'Akun Anda tidak diizinkan mengirim surat ke perusahaan ini.']);
        }

        return DB::transaction(function () use ($sender, $data, $companyId): IncomingLetter {
            $letter = IncomingLetter::create([
                ...collect($data)->only(['nomor_surat', 'tanggal_surat', 'perihal', 'ringkasan', 'sifat', 'file_path'])->all(),
                'pengirim' => $sender->instansi ?: $sender->name,
                'company_id' => $companyId,
                'source' => IncomingLetter::SOURCE_PORTAL,
                'submitted_by' => $sender->id,
            ]);

            $this->log($letter, $sender, 'diajukan', 'Surat diajukan oleh pengirim', "Kode lacak {$letter->tracking_code}");

            $this->notify(
                $this->secretaries($letter->company_id),
                $letter,
                'incoming_letter_submitted',
                'Surat masuk baru dari portal',
                "{$letter->pengirim} mengirim surat \"{$letter->perihal}\". Mohon diverifikasi.",
            );

            return $letter;
        });
    }

    /** Pengirim memperbaiki surat yang dikembalikan lalu mengajukan ulang. */
    public function resubmit(IncomingLetter $letter, User $sender, array $data): void
    {
        abort_unless($letter->submitted_by === $sender->id, 403);
        $this->expect($letter, [IncomingLetter::STATUS_DIKEMBALIKAN]);

        DB::transaction(function () use ($letter, $sender, $data): void {
            $letter->fill(collect($data)->only(['nomor_surat', 'tanggal_surat', 'perihal', 'ringkasan', 'sifat'])->all());
            if (filled($data['file_path'] ?? null)) {
                $letter->file_path = $data['file_path'];
            }
            $letter->forceFill(['status' => IncomingLetter::STATUS_DIAJUKAN, 'return_reason' => null])->save();

            $this->log($letter, $sender, 'diajukan_ulang', 'Surat diperbaiki dan diajukan ulang');
            $this->notify(
                $this->secretaries($letter->company_id),
                $letter,
                'incoming_letter_resubmitted',
                'Surat portal diajukan ulang',
                "{$letter->pengirim} memperbaiki surat \"{$letter->perihal}\".",
            );
        });
    }

    /** Sekre menerima surat portal: nomor agenda terbit. */
    public function accept(IncomingLetter $letter, User $secretary): void
    {
        $this->expect($letter, [IncomingLetter::STATUS_DIAJUKAN]);

        DB::transaction(function () use ($letter, $secretary): void {
            $letter->tanggal_terima = today();
            $letter->assignAgendaNumber();
            $letter->forceFill([
                'status' => IncomingLetter::STATUS_DITERIMA,
                'created_by' => $secretary->id,
                'return_reason' => null,
            ])->save();

            $this->log($letter, $secretary, 'diterima', 'Surat diterima sekretariat', "Nomor agenda {$letter->nomor_agenda}");
            $this->notifySubmitter($letter, 'incoming_letter_accepted', 'Surat Anda diterima', "Surat diterima dengan nomor agenda {$letter->nomor_agenda}.");
        });
    }

    /** Sekre mengembalikan surat ke pengirim untuk diperbaiki. */
    public function returnToSender(IncomingLetter $letter, User $secretary, string $reason): void
    {
        $this->expect($letter, [IncomingLetter::STATUS_DIAJUKAN]);

        DB::transaction(function () use ($letter, $secretary, $reason): void {
            $letter->forceFill(['status' => IncomingLetter::STATUS_DIKEMBALIKAN, 'return_reason' => $reason])->save();

            $this->log($letter, $secretary, 'dikembalikan', 'Surat dikembalikan untuk diperbaiki', $reason);
            $this->notifySubmitter($letter, 'incoming_letter_returned', 'Surat perlu diperbaiki', "Surat dikembalikan sekretariat: {$reason}");
        });
    }

    /** Sekre/direktur menolak surat (status akhir). */
    public function reject(IncomingLetter $letter, User $actor, string $reason): void
    {
        $this->expect($letter, [IncomingLetter::STATUS_DIAJUKAN, IncomingLetter::STATUS_DIKEMBALIKAN, IncomingLetter::STATUS_DITERIMA]);

        DB::transaction(function () use ($letter, $actor, $reason): void {
            $letter->forceFill(['status' => IncomingLetter::STATUS_DITOLAK, 'return_reason' => $reason])->save();

            $this->log($letter, $actor, 'ditolak', 'Surat ditolak', $reason);
            $this->notifySubmitter($letter, 'incoming_letter_rejected', 'Surat ditolak', "Surat ditolak: {$reason}");
        });
    }

    /** Sekre mendisposisikan surat ke direktur perusahaan yang dipilih. */
    public function dispatchToDirector(IncomingLetter $letter, User $secretary, User $director, ?string $instruksi = null): void
    {
        $this->expect($letter, self::DISPATCHABLE);

        if (! $director->hasRole('direktur') || $director->is_external) {
            throw ValidationException::withMessages(['director_id' => 'User yang dipilih bukan direktur.']);
        }

        DB::transaction(function () use ($letter, $secretary, $director, $instruksi): void {
            $letter->forceFill([
                'director_id' => $director->id,
                'status' => IncomingLetter::STATUS_DISPOSISI_DIREKTUR,
            ])->save();

            $letter->dispositions()->create([
                'type' => IncomingLetterDisposition::TYPE_DIREKTUR,
                'from_user_id' => $secretary->id,
                'to_user_id' => $director->id,
                'instruksi' => $instruksi,
            ]);

            $company = $director->company?->name;
            $this->log($letter, $secretary, 'disposisi_direktur', 'Didisposisikan ke Direktur'.($company ? " {$company}" : ''), null);
            if (filled($instruksi)) {
                $this->log($letter, $secretary, 'catatan_sekre', 'Catatan sekretariat untuk direktur', $instruksi, false);
            }

            $this->notify(
                collect([$director]),
                $letter,
                'incoming_letter_to_director',
                'Disposisi surat masuk untuk Anda',
                "{$secretary->name} mendisposisikan surat \"{$letter->perihal}\" dari {$letter->pengirim}.",
            );
            $this->notifySubmitter($letter, 'incoming_letter_progress', 'Surat diteruskan ke Direktur', 'Surat Anda sedang ditelaah Direktur.');
        });
    }

    /**
     * Direktur menanggapi + menunjuk PIC (satu perusahaan dengan direktur). PIC langsung dapat notifikasi.
     *
     * @param  array<int, int>  $picIds
     */
    public function assignPic(
        IncomingLetter $letter,
        User $director,
        array $picIds,
        ?string $tanggapan = null,
        ?string $instruksi = null,
        ?string $dueDate = null,
        bool $tanggapanPublik = false,
    ): Collection {
        $this->expect($letter, self::PIC_ASSIGNABLE);
        abort_unless($letter->isDirector($director) || $director->hasRole('super_admin'), 403);

        $pics = User::query()
            ->whereIn('id', $picIds)
            ->where('company_id', $director->company_id)
            ->where('is_external', false)
            ->where('is_active', true)
            ->get();

        if ($pics->isEmpty() || $pics->count() !== count(array_unique($picIds))) {
            throw ValidationException::withMessages(['pic_ids' => 'PIC harus user aktif di perusahaan yang sama dengan direktur.']);
        }

        return DB::transaction(function () use ($letter, $director, $pics, $tanggapan, $instruksi, $dueDate, $tanggapanPublik): Collection {
            $letter->dispositions()
                ->where('type', IncomingLetterDisposition::TYPE_DIREKTUR)
                ->where('to_user_id', $director->id)
                ->whereNull('completed_at')
                ->update(['completed_at' => now(), 'read_at' => DB::raw('COALESCE(read_at, CURRENT_TIMESTAMP)')]);

            foreach ($pics as $pic) {
                $letter->dispositions()->create([
                    'type' => IncomingLetterDisposition::TYPE_PIC,
                    'from_user_id' => $director->id,
                    'to_user_id' => $pic->id,
                    'instruksi' => $instruksi,
                    'due_date' => $dueDate,
                ]);
            }

            if ($letter->status === IncomingLetter::STATUS_DISPOSISI_DIREKTUR) {
                $letter->forceFill(['status' => IncomingLetter::STATUS_DITINDAKLANJUTI])->save();
            }

            if (filled($tanggapan)) {
                $this->log($letter, $director, 'tanggapan_direktur', 'Tanggapan Direktur', $tanggapan, $tanggapanPublik);
            }
            $this->log($letter, $director, 'pic_ditunjuk', 'PIC ditunjuk: '.$pics->pluck('name')->join(', '), $instruksi, false);
            $this->log($letter, $director, 'pic_ditunjuk_publik', 'Direktur menunjuk penanggung jawab tindak lanjut');

            $this->notify(
                $pics,
                $letter,
                'incoming_letter_pic_assigned',
                'Anda ditunjuk sebagai PIC surat masuk',
                "{$director->name} menunjuk Anda menindaklanjuti \"{$letter->perihal}\"".($dueDate ? ' (tenggat '.\Illuminate\Support\Carbon::parse($dueDate)->format('d M Y').')' : '').'.',
            );
            $this->notifySubmitter($letter, 'incoming_letter_progress', 'Surat sedang ditindaklanjuti', 'Direktur telah menunjuk penanggung jawab untuk surat Anda.');

            return $pics;
        });
    }

    /** PIC (atau direktur) mencatat progres tindak lanjut. */
    public function addProgress(IncomingLetter $letter, User $actor, string $note, bool $public = true): void
    {
        $this->expect($letter, [IncomingLetter::STATUS_DITINDAKLANJUTI, IncomingLetter::STATUS_DIPROSES]);
        abort_unless($letter->isPic($actor) || $letter->isDirector($actor), 403);

        DB::transaction(function () use ($letter, $actor, $note, $public): void {
            $letter->forceFill(['status' => IncomingLetter::STATUS_DIPROSES])->save();
            $letter->dispositions()->where('to_user_id', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);

            $this->log($letter, $actor, 'progres', 'Progres tindak lanjut', $note, $public);

            if ($letter->director && $letter->director_id !== $actor->id) {
                $this->notify(collect([$letter->director]), $letter, 'incoming_letter_progress', 'Progres PIC surat masuk', "{$actor->name}: {$note}");
            }
            if ($public) {
                $this->notifySubmitter($letter, 'incoming_letter_progress', 'Update tindak lanjut surat', $note);
            }
        });
    }

    /** Menutup surat dengan hasil tindak lanjut. */
    public function complete(IncomingLetter $letter, User $actor, ?string $note = null): void
    {
        abort_if($letter->isFinal(), 422, 'Surat sudah ditutup.');

        if ($letter->isPortal() && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Hasil tindak lanjut wajib diisi untuk surat dari portal.']);
        }

        DB::transaction(function () use ($letter, $actor, $note): void {
            $letter->markCompleted($note);
            $letter->dispositions()->whereNull('completed_at')->update(['completed_at' => now()]);

            $this->log($letter, $actor, 'selesai', 'Surat selesai ditindaklanjuti', $note);

            if ($letter->director && $letter->director_id !== $actor->id) {
                $this->notify(collect([$letter->director]), $letter, 'incoming_letter_completed', 'Surat masuk selesai', "{$actor->name} menyelesaikan \"{$letter->perihal}\".");
            }
            $this->notifySubmitter($letter, 'incoming_letter_completed', 'Surat Anda selesai ditindaklanjuti', $note ?: 'Tindak lanjut surat telah selesai.');
        });
    }

    /** Direktur aktif per perusahaan, untuk dropdown disposisi. */
    public static function directorOptions(?int $companyId): array
    {
        if (! $companyId) {
            return [];
        }

        try {
            return User::role('direktur')
                ->where('company_id', $companyId)
                ->where('is_external', false)
                ->where('is_active', true)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        } catch (\Spatie\Permission\Exceptions\RoleDoesNotExist) {
            return [];
        }
    }

    /** Calon PIC: user internal aktif satu perusahaan dengan direktur. */
    public static function picOptions(User $director): array
    {
        return User::query()
            ->with(['unit:id,name', 'department:id,name'])
            ->where('company_id', $director->company_id)
            ->where('is_external', false)
            ->where('is_active', true)
            ->whereKeyNot($director->id)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name.(($u->unit?->name ?? $u->department?->name) ? ' — '.($u->unit?->name ?? $u->department?->name) : '')])
            ->all();
    }

    // ─────────────────────────────────────────────────────────────────────

    private function expect(IncomingLetter $letter, array $statuses): void
    {
        if (! in_array($letter->status, $statuses, true)) {
            throw ValidationException::withMessages([
                'status' => 'Aksi tidak bisa dilakukan pada surat berstatus "'.(IncomingLetter::STATUS[$letter->status] ?? $letter->status).'".',
            ]);
        }
    }

    private function log(IncomingLetter $letter, ?User $actor, string $event, string $title, ?string $note = null, bool $public = true): void
    {
        $letter->events()->create([
            'actor_id' => $actor?->id,
            'event' => $event,
            'title' => $title,
            'note' => $note,
            'is_public' => $public,
        ]);

        activity('surat_masuk')
            ->performedOn($letter)
            ->causedBy($actor)
            ->withProperties(['nomor_agenda' => $letter->nomor_agenda, 'status' => $letter->status, 'note' => $note])
            ->event($event)
            ->log($title);
    }

    private function secretaries(int $companyId): Collection
    {
        try {
            return User::permission('Create:IncomingLetter')
                ->where('company_id', $companyId)
                ->where('is_external', false)
                ->where('is_active', true)
                ->get();
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            return collect();
        }
    }

    private function notifySubmitter(IncomingLetter $letter, string $type, string $title, string $message): void
    {
        if ($letter->submitter) {
            $this->notify(collect([$letter->submitter]), $letter, $type, $title, $message);
        }
    }

    private function notify(Collection $users, IncomingLetter $letter, string $type, string $title, string $message): void
    {
        foreach ($users as $user) {
            try {
                $user->notify(new IncomingLetterWorkflowNotification($letter, $type, $title, $message));
            } catch (\Throwable $e) {
                // Notifikasi gagal (SMTP/n8n) tidak boleh membatalkan perpindahan status.
                Log::error("IncomingLetterWorkflowNotification gagal ({$type}) ke user {$user->id}: ".$e->getMessage());
            }
        }
    }
}
