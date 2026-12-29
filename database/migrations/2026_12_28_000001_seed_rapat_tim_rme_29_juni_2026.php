<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Input susulan: Rakor Bulanan Tim RME 29 Juni 2026.
 *
 * Rapat ini benar terjadi tetapi belum pernah dimasukkan ke DCMS. created_at sengaja
 * memakai waktu migration dijalankan (bukan Juni 2026) karena PDF undangan memakai
 * created_at sebagai tanggal surat. Memakai query builder agar tidak ada event model,
 * email, atau notifikasi yang terpicu.
 */
return new class extends Migration
{
    private const TITLE = 'Rakor Bulanan Tim RME';

    private const DATE_TIME = '2026-06-29 09:15:00';

    private const LOCATION = 'Ruang Rapat RSU Syifa Medika Banjarbaru';

    private const MARKER = 'Input susulan';

    private const COMPANY_CODE = 'RSUSMBJB';

    /** Nama peserta => kode perusahaan tempat akunnya terdaftar. */
    private const PARTICIPANTS = [
        'Abdul Latif' => 'RSUSMBJB',
        'Lutfi Salisa Setiawati' => 'SGG',
        'Lita Iriyanti' => 'RSUSMBJB',
        'Muhammad Khairil Amin' => 'SGG',
        'Muhammad Wira Margono' => 'SGG',
        'Muhammad Fadlie' => 'RSUSMBJB',
        'Nur Indra' => 'RSUSMBJB',
    ];

    /** [pembahasan, action_plan, nama PIC] */
    private const ACTION_ITEMS = [
        ['Formulir', 'Review isi formulir dan kop di seluruh sistem rumah sakit. Tenggat: 31 Oktober 2026', 'Nur Indra'],
        ['Buku kehamilan', 'Koordinasi dengan dr. Mida terkait buku kehamilan di Poli Obgyn. Tenggat: 31 Agustus 2026', 'Nur Indra'],
        ['SATUSEHAT', 'Diskusi mapping data laboratorium, farmasi, dan radiologi bersama IT dan unit terkait. Waktu: 3 Juli 2026, 09.00 WITA', 'Abdul Latif'],
        ['SIMGOS', 'Pembuatan surat edaran pembaruan SIMGOS. Tenggat: 4 Juli 2026', 'Lutfi Salisa Setiawati'],
        ['SIMGOS', 'Pembaruan SIMGOS. Waktu: 7 Juli 2026', 'Muhammad Khairil Amin'],
        ['SIMGOS', 'Review serta penyusunan daftar hak akses dan ruangan untuk seluruh unit. Tenggat: 31 Juli 2026', 'Muhammad Wira Margono'],
        ['Jaringan', 'Pengajuan langganan aplikasi Ekahau untuk pemetaan jaringan di seluruh rumah sakit. Tenggat: 15 Juli 2026', 'Lutfi Salisa Setiawati'],
        ['Perangkat', 'Pembuatan SK penggunaan PC/laptop di unit. Tenggat: 31 Juli 2026', 'Lutfi Salisa Setiawati'],
        ['Kepegawaian', 'Koordinasi terkait daftar jabatan tambahan koordinator/staf. Tenggat: 31 Juli 2026', 'Abdul Latif'],
    ];

    public function up(): void
    {
        // Instalasi baru atau database test: tidak ada yang perlu disusulkan.
        if (! DB::table('meetings')->exists() || ! DB::table('users')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $companyId = $this->companyId(self::COMPANY_CODE);

            $alreadyRecorded = DB::table('meetings')
                ->where('company_id', $companyId)
                ->where('title', self::TITLE)
                ->whereDate('date_time', substr(self::DATE_TIME, 0, 10))
                ->exists();

            if ($alreadyRecorded) {
                return;
            }

            // Departemen dan unit mengikuti rapat Tim RME yang sudah tercatat.
            $reference = DB::table('meetings')
                ->where('company_id', $companyId)
                ->where('title', self::TITLE)
                ->orderByDesc('date_time')
                ->first(['department_id', 'unit_id']);

            if (! $reference) {
                throw new RuntimeException('Rapat acuan "'.self::TITLE.'" tidak ditemukan, departemen dan unit tidak dapat ditentukan.');
            }

            $userIds = [];
            foreach (self::PARTICIPANTS as $name => $companyCode) {
                $userIds[$name] = $this->userId($name, $companyCode);
            }

            $actionItems = array_map(fn (array $item): array => [
                'pembahasan' => $item[0],
                'action_plan' => $item[1],
                'pic_ids' => [$userIds[$item[2]]],
            ], self::ACTION_ITEMS);

            $picIds = array_values(array_unique(array_merge(...array_column($actionItems, 'pic_ids'))));

            $now = now();

            $meetingId = DB::table('meetings')->insertGetId([
                'title' => self::TITLE,
                'doc_number' => null,
                'agenda' => implode("\n", [
                    '- Review isi formulir dan kop di seluruh sistem rumah sakit',
                    '- Pembaruan SIMGOS serta review hak akses dan ruangan',
                    '- Perkembangan unggahan PACS',
                ]),
                'content' => $this->content($now->copy()->locale('id')->translatedFormat('j F Y')),
                'action_items' => json_encode($actionItems, JSON_THROW_ON_ERROR),
                // Ditandai sudah dinotifikasi agar mengedit rapat tidak mengirim notifikasi PIC.
                'notified_pic_user_ids' => json_encode($picIds, JSON_THROW_ON_ERROR),
                'file_path' => null,
                'attachments' => null,
                'date_time' => self::DATE_TIME,
                'end_time' => null,
                'location' => self::LOCATION,
                'meeting_location_id' => $this->meetingLocationId(),
                'status' => 'completed',
                'company_id' => $companyId,
                'department_id' => $reference->department_id,
                'unit_id' => $reference->unit_id,
                'created_by' => $userIds['Muhammad Wira Margono'],
                'notulis_id' => $userIds['Lutfi Salisa Setiawati'],
                'reminder_sent_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($userIds as $name => $userId) {
                DB::table('meeting_participants')->insert([
                    'meeting_id' => $meetingId,
                    'user_id' => $userId,
                    'attendance' => 'confirmed',
                    'presence' => 'hadir',
                    'presence_note' => $name === 'Lita Iriyanti'
                        ? 'Input susulan dari notulen; menggantikan Novie Karina'
                        : 'Input susulan dari notulen',
                    'presence_at' => null,
                    'presence_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $ids = DB::table('meetings')
                ->where('title', self::TITLE)
                ->where('date_time', self::DATE_TIME)
                ->where('content', 'like', '%'.self::MARKER.'%')
                ->pluck('id');

            DB::table('meeting_participants')->whereIn('meeting_id', $ids)->delete();
            DB::table('meetings')->whereIn('id', $ids)->delete();
        });
    }

    private function content(string $inputDate): string
    {
        return '<p><em>'.self::MARKER.': rapat dilaksanakan 29 Juni 2026 dan dimasukkan ke DCMS pada '.$inputDate.'.</em></p>'
            .'<p>Rapat dipimpin oleh dr. Abdul Latif, M.M. PACS belum aktif diunggah tiap minggu karena masih membutuhkan data DR dan data lainnya.</p>'
            .'<p>Kesimpulan: isi formulir dan kop di seluruh sistem rumah sakit perlu direview.</p>';
    }

    private function companyId(string $code): int
    {
        $ids = DB::table('companies')->where('code', $code)->pluck('id');

        if ($ids->count() !== 1) {
            throw new RuntimeException("Perusahaan dengan kode {$code} harus tepat satu, ditemukan {$ids->count()}.");
        }

        return (int) $ids->first();
    }

    /** Hanya nama yang persis sama; perbandingan di PHP karena collation MySQL longgar. */
    private function meetingLocationId(): ?int
    {
        $id = DB::table('meeting_locations')->pluck('name', 'id')->search(self::LOCATION, true);

        return $id === false ? null : (int) $id;
    }

    /**
     * Nama harus sama utuh (tidak peka huruf besar/kecil). Gelar setelah koma diabaikan,
     * misalnya "Muhammad Fadlie, A.Md.RMIK".
     */
    private function userId(string $name, string $companyCode): int
    {
        /** @var Collection<int, int> $ids */
        $ids = DB::table('users')
            ->where('company_id', $this->companyId($companyCode))
            ->get(['id', 'name'])
            ->filter(fn (object $user): bool => $this->normalizeName((string) $user->name) === $this->normalizeName($name))
            ->pluck('id');

        if ($ids->isEmpty()) {
            throw new RuntimeException("User \"{$name}\" tidak ditemukan di perusahaan {$companyCode}.");
        }

        if ($ids->count() > 1) {
            throw new RuntimeException("User \"{$name}\" di perusahaan {$companyCode} cocok lebih dari satu (ID: {$ids->implode(', ')}).");
        }

        return (int) $ids->first();
    }

    private function normalizeName(string $name): string
    {
        return Str::lower(Str::squish(Str::before($name, ',')));
    }
};
