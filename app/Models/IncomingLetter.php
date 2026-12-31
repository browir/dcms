<?php

namespace App\Models;

use App\Notifications\IncomingLetterForwardedNotification;
use App\Services\LetterNumberService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Surat Masuk dari pihak luar. Nomornya dari pengirim (nomor_surat); di DCMS dicatat dengan
 * nomor agenda masuk per perusahaan per tahun: {urut}/SM/{kode_perusahaan}/{bulan_romawi}/{tahun}.
 */
class IncomingLetter extends Model
{
    public const STATUS_BARU = 'baru';

    public const STATUS_DIBACA = 'dibaca';

    public const STATUS_SELESAI = 'selesai';

    /** Alur portal: diupload pengirim eksternal, menunggu verifikasi sekretariat. */
    public const STATUS_DIAJUKAN = 'diajukan';

    public const STATUS_DIKEMBALIKAN = 'dikembalikan';

    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_DITERIMA = 'diterima';

    public const STATUS_DISPOSISI_DIREKTUR = 'disposisi_direktur';

    /** Direktur sudah menunjuk PIC. */
    public const STATUS_DITINDAKLANJUTI = 'ditindaklanjuti';

    /** PIC sudah mencatat progres. */
    public const STATUS_DIPROSES = 'diproses';

    public const STATUS = [
        self::STATUS_DIAJUKAN => 'Diajukan',
        self::STATUS_DIKEMBALIKAN => 'Dikembalikan',
        self::STATUS_DITERIMA => 'Diterima',
        self::STATUS_BARU => 'Baru',
        self::STATUS_DIBACA => 'Sudah dibaca',
        self::STATUS_DISPOSISI_DIREKTUR => 'Disposisi Direktur',
        self::STATUS_DITINDAKLANJUTI => 'PIC ditunjuk',
        self::STATUS_DIPROSES => 'Diproses PIC',
        self::STATUS_SELESAI => 'Selesai',
        self::STATUS_DITOLAK => 'Ditolak',
    ];

    /** Status akhir: tidak ada aksi lanjutan. */
    public const FINAL_STATUSES = [self::STATUS_SELESAI, self::STATUS_DITOLAK];

    public const SOURCE_INTERNAL = 'internal';

    public const SOURCE_PORTAL = 'portal';

    public const SIFAT = [
        'biasa' => 'Biasa',
        'penting' => 'Penting',
        'segera' => 'Segera',
        'rahasia' => 'Rahasia',
    ];

    protected $fillable = [
        'company_id', 'pengirim', 'nomor_surat', 'tanggal_surat', 'tanggal_terima', 'perihal',
        'ringkasan', 'sifat', 'file_path', 'department_id', 'unit_id', 'created_by',
        'forwarded_to', 'forwarded_at', 'forward_notes', 'forwarded_by',
        'source', 'submitted_by',
    ];

    protected $casts = [
        'tanggal_surat'  => 'date',
        'tanggal_terima' => 'date',
        'read_at'        => 'datetime',
        'completed_at'   => 'datetime',
        'forwarded_at'   => 'datetime',
        'nomor_urut'     => 'integer',
        'tahun'          => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (IncomingLetter $letter): void {
            $letter->department_id ??= $letter->unit?->department_id;
            $letter->company_id ??= $letter->department?->company_id ?? Auth::user()?->company_id;
            $letter->source ??= self::SOURCE_INTERNAL;

            if ($letter->source === self::SOURCE_PORTAL) {
                // Upload pengirim eksternal: nomor agenda baru terbit saat diterima sekretariat,
                // supaya surat yang dikembalikan/ditolak tidak meninggalkan nomor bolong.
                $letter->submitted_by ??= Auth::id();
                $letter->status ??= self::STATUS_DIAJUKAN;
                $letter->tanggal_terima ??= today();
                $letter->tracking_code ??= self::newTrackingCode();

                return;
            }

            $letter->created_by ??= Auth::id();
            $letter->status ??= self::STATUS_BARU;
            $letter->assignAgendaNumber();
        });

        static::created(function (IncomingLetter $letter): void {
            if ($letter->source === self::SOURCE_INTERNAL) {
                $letter->events()->create([
                    'actor_id' => $letter->created_by,
                    'event' => 'dicatat',
                    'title' => 'Surat dicatat sekretariat',
                    'note' => "Nomor agenda {$letter->nomor_agenda}",
                    'is_public' => true,
                ]);
            }
        });
    }

    public static function newTrackingCode(): string
    {
        do {
            $code = 'SM-'.strtoupper(\Illuminate\Support\Str::random(6));
        } while (static::query()->where('tracking_code', $code)->exists());

        return $code;
    }

    public function isPortal(): bool
    {
        return $this->source === self::SOURCE_PORTAL;
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }

    public function events(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(IncomingLetterEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function dispositions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(IncomingLetterDisposition::class)->orderBy('id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function director(): BelongsTo
    {
        return $this->belongsTo(User::class, 'director_id');
    }

    /** User ini direktur tujuan disposisi surat. */
    public function isDirector(User $user): bool
    {
        return $this->director_id === $user->id;
    }

    /** User ini PIC aktif surat. */
    public function isPic(User $user): bool
    {
        return $this->dispositions()
            ->where('type', IncomingLetterDisposition::TYPE_PIC)
            ->where('to_user_id', $user->id)
            ->exists();
    }

    /**
     * Nomor agenda berikutnya untuk perusahaan & tahun terima. Dipanggil di event creating,
     * di dalam transaksi create() (lihat save) supaya kunci baris bertahan sampai commit.
     */
    public function assignAgendaNumber(): void
    {
        $tanggal = Carbon::parse($this->tanggal_terima ?? today());
        $company = Company::query()->findOrFail($this->company_id);

        $last = static::query()
            ->where('company_id', $company->id)
            ->where('tahun', $tanggal->year)
            ->lockForUpdate()
            ->max('nomor_urut');

        $this->tahun = $tanggal->year;
        $this->nomor_urut = ((int) $last) + 1;
        $this->nomor_agenda = sprintf(
            '%s/SM/%s/%s/%d',
            $company->padNomor($this->nomor_urut),
            app(LetterNumberService::class)->companyCode($company),
            LetterNumberService::ROMAWI[$tanggal->month - 1],
            $tanggal->year,
        );
    }

    public function save(array $options = []): bool
    {
        // INSERT baru dibungkus transaksi supaya lock nomor agenda bertahan sampai commit.
        return $this->exists ? parent::save($options) : DB::transaction(fn () => parent::save($options));
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }

    public function forwardedToUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forwarded_to');
    }

    public function forwarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forwarded_by');
    }

    /**
     * Daftar pilihan user untuk dropdown teruskan surat — semua user aktif kecuali pengirim.
     * Jika $companyId diberikan, dibatasi ke perusahaan yang sama.
     */
    public static function recipientOptions(?int $excludeUserId = null, ?int $companyId = null): array
    {
        return User::query()
            ->with(['roles', 'company', 'department', 'unit'])
            ->when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function (User $u) {
                $role = $u->roleLabel($u->mainRoleName() ?? 'staf');
                $dept = $u->department?->name ?? $u->unit?->name ?? '';
                $label = $u->name . ' — ' . $role . ($dept ? " ({$dept})" : '');

                return [$u->id => $label];
            })
            ->all();
    }

    /**
     * Teruskan surat masuk ke orang tertentu (disposisi manual).
     * Penerima terusan mendapat notifikasi dan bisa melihat surat meski bukan unit aslinya.
     */
    public function forwardTo(User $recipient, User $sender, ?string $notes = null): void
    {
        $this->forceFill([
            'forwarded_to'   => $recipient->id,
            'forwarded_by'   => $sender->id,
            'forwarded_at'   => now(),
            'forward_notes'  => $notes,
        ])->save();

        activity('surat_masuk')
            ->performedOn($this)
            ->causedBy($sender)
            ->withProperties([
                'nomor_agenda'   => $this->nomor_agenda,
                'forwarded_to'   => $recipient->id,
                'recipient_name' => $recipient->name,
                'forward_notes'  => $notes,
            ])
            ->event('forwarded')
            ->log("Meneruskan surat masuk ke {$recipient->name}");

        $this->dispositions()->create([
            'type' => IncomingLetterDisposition::TYPE_TERUSAN,
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
            'instruksi' => $notes,
        ]);
        $this->events()->create([
            'actor_id' => $sender->id,
            'event' => 'diteruskan',
            'title' => "Diteruskan ke {$recipient->name}",
            'note' => $notes,
            'is_public' => false,
        ]);

        try {
            $recipient->notify(new \App\Notifications\IncomingLetterForwardedNotification($this, $sender));
        } catch (\Throwable $e) {
            Log::error('Failed to send IncomingLetterForwardedNotification: ' . $e->getMessage());
        }
    }

    /**
     * Surat masuk yang boleh dilihat user:
     * - admin global / pencatat surat (izin Create:IncomingLetter) / direktur → seluruh perusahaannya,
     * - kabid → departemennya, staf → unitnya, serta surat yang ia catat sendiri.
     * - penerima terusan (forwarded_to) → dapat melihat surat yang diteruskan kepadanya.
     */
    public function scopeAccess(Builder $query, ?User $user = null): Builder
    {
        /** @var User|null $user */
        $user ??= Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $table = (new self)->getTable();

        // Pengirim eksternal: hanya surat yang ia upload sendiri, apa pun role/izinnya.
        if ($user->is_external) {
            return $query->where("{$table}.submitted_by", $user->id);
        }

        if ($user->hasRole('super_admin') || $user->can('view_all_companies_data')) {
            return $query;
        }

        // Bangun kondisi akses sebagai OR-conditions langsung di Builder utama,
        // tanpa nested closure di level pertama (menghindari Filament Builder-clone bug).

        // Kondisi 1: surat yang ia buat sendiri
        $conditions   = ["`{$table}`.`created_by` = ?"];
        $bindings     = [$user->id];

        // Kondisi 2: surat yang diteruskan kepadanya
        $conditions[] = "`{$table}`.`forwarded_to` = ?";
        $bindings[]   = $user->id;

        // Kondisi 2b: direktur tujuan disposisi & PIC / penerima disposisi
        $conditions[] = "`{$table}`.`director_id` = ?";
        $bindings[]   = $user->id;
        $conditions[] = "EXISTS (SELECT 1 FROM `incoming_letter_dispositions` AS `d` WHERE `d`.`incoming_letter_id` = `{$table}`.`id` AND `d`.`to_user_id` = ?)";
        $bindings[]   = $user->id;

        // Kondisi 3: surat di perusahaan yang sama, dengan pembatasan unit/departemen
        if ($user->hasRole('direktur') || $user->can('Create:IncomingLetter')) {
            // Direktur & pencatat: semua surat perusahaan
            $conditions[] = "`{$table}`.`company_id` = ?";
            $bindings[]   = $user->company_id;
        } elseif ($user->hasRole('kabid') && $user->department_id && $user->unit_id) {
            // Kabid punya unit: surat untuk unitnya ATAU departemennya
            $conditions[] = "(`{$table}`.`company_id` = ? AND (`{$table}`.`unit_id` = ? OR `{$table}`.`department_id` = ?))";
            $bindings[]   = $user->company_id;
            $bindings[]   = $user->unit_id;
            $bindings[]   = $user->department_id;
        } elseif ($user->hasRole('kabid') && $user->department_id) {
            // Kabid tanpa unit: surat untuk departemennya
            $conditions[] = "(`{$table}`.`company_id` = ? AND `{$table}`.`department_id` = ?)";
            $bindings[]   = $user->company_id;
            $bindings[]   = $user->department_id;
        } elseif ($user->unit_id) {
            // Staf: surat untuk unitnya
            $conditions[] = "(`{$table}`.`company_id` = ? AND `{$table}`.`unit_id` = ?)";
            $bindings[]   = $user->company_id;
            $bindings[]   = $user->unit_id;
        }
        // else: hanya surat buatan sendiri + yang diteruskan kepadanya

        return $query->whereRaw('(' . implode(' OR ', $conditions) . ')', $bindings);
    }

    /** User yang menjadi tujuan surat (anggota unit tujuan). */
    public function isForUser(User $user): bool
    {
        return $this->unit_id && $this->unit_id === $user->unit_id;
    }

    public function markReadBy(User $user): void
    {
        if ($this->status === self::STATUS_BARU && $this->isForUser($user)) {
            $this->forceFill(['status' => self::STATUS_DIBACA, 'read_at' => now(), 'read_by' => $user->id])->save();
        }
    }

    public function markCompleted(?string $note = null): void
    {
        $this->forceFill([
            'status' => self::STATUS_SELESAI,
            'completed_at' => now(),
            'completion_note' => $note ?? $this->completion_note,
            'read_at' => $this->read_at ?? now(),
        ])->save();
    }
}
