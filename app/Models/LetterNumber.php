<?php

namespace App\Models;

use App\Enum\JenisSurat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Register nomor dokumen. Nomor diterbitkan lebih dulu lewat LetterNumberService::issue(),
 * lalu dokumen resminya diisi ke nomor ini (satu nomor = satu dokumen, lihat
 * documents.letter_number_id). Nomor yang sudah terbit tidak diubah dan tidak dibatalkan.
 */
class LetterNumber extends Model
{
    public const NUMBERING_AUTO   = 'auto';
    public const NUMBERING_MANUAL = 'manual';

    protected $fillable = [
        'nomor',
        'nomor_urut',
        'numbering_type',
        'jenis_surat',
        'category_id',
        'company_id',
        'department_id',
        'unit_id',
        'tanggal_surat',
        'judul_surat',
        'perihal',
        'tujuan',
        'deskripsi',
        'is_external', // penanda lama, sudah tidak dipakai: surat dari luar sistem pun wajib diunggah
        'created_by',
    ];

    protected $casts = [
        'jenis_surat'    => JenisSurat::class,
        'tanggal_surat'  => 'date',
        'nomor_urut'     => 'integer',
        'is_external'    => 'boolean',
    ];

    /** Nomor diterbitkan secara manual oleh pengguna. */
    public function isManual(): bool
    {
        return $this->numbering_type === self::NUMBERING_MANUAL;
    }

    /** Nomor dihasilkan otomatis oleh sistem. */
    public function isAuto(): bool
    {
        return $this->numbering_type === self::NUMBERING_AUTO || $this->numbering_type === null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Kategori dokumen (jenis) nomor ini; kodenya = jenis_surat. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'category_id');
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

    /** Dokumen resmi yang memakai nomor ini (termasuk yang ada di Recycle Bin). */
    public function document(): HasOne
    {
        return $this->hasOne(Document::class)->withTrashed();
    }

    /**
     * Ubah judul/tujuan/deskripsi nomor yang sudah terbit; judul dokumen yang memakai nomor ini ikut disamakan.
     *
     * @param  array{judul_surat?: string, tujuan?: string|null, deskripsi?: string|null}  $data
     */
    public function updateHeading(array $data): void
    {
        DB::transaction(function () use ($data): void {
            $this->update(array_intersect_key($data, array_flip(['judul_surat', 'tujuan', 'deskripsi'])));

            if (isset($data['judul_surat'])) {
                $this->document?->update(['title' => $data['judul_surat']]);
            }
        });
    }

    /** Kegiatan unit yang memakai nomor ini sebagai surat pemberitahuan. */
    public function agenda(): HasOne
    {
        return $this->hasOne(Agenda::class);
    }

    /** Nomor sudah dipakai dokumen resmi atau surat pemberitahuan kegiatan. */
    public function isUsed(): bool
    {
        $document = $this->relationLoaded('document') ? $this->document !== null : $this->document()->exists();
        $agenda = $this->relationLoaded('agenda') ? $this->agenda !== null : $this->agenda()->exists();

        return $document || $agenda;
    }

    /** Nomor yang belum dipakai (dokumen di Recycle Bin tetap dihitung memakai nomor). */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query
            ->whereNotIn('id', DB::table('documents')->whereNotNull('letter_number_id')->select('letter_number_id'))
            ->whereNotIn('id', DB::table('agendas')->whereNotNull('letter_number_id')->select('letter_number_id'));
    }

    public function scopeUsed(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereIn('id', DB::table('documents')->whereNotNull('letter_number_id')->select('letter_number_id'))
            ->orWhereIn('id', DB::table('agendas')->whereNotNull('letter_number_id')->select('letter_number_id')));
    }

    /** Role pembuat_surat hanya nomor miliknya; user lain (dan proses tanpa login) tidak dibatasi. */
    public function scopeOwnedIfRestricted(Builder $query): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user?->seesOnlyOwnLetterNumbers()
            ? $query->where($query->qualifyColumn('created_by'), $user->id)
            : $query;
    }

    /** Nomor yang boleh dilihat user: semua perusahaan untuk admin global, selain itu perusahaannya sendiri. */
    public function scopeAccess(Builder $query): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $query->ownedIfRestricted()->inUserCompany();
    }

    /** Semua perusahaan untuk admin global, selain itu perusahaan user sendiri. */
    public function scopeInUserCompany(Builder $query): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user || $user->hasRole('super_admin') || $user->can('view_all_companies_data')) {
            return $query;
        }

        return $query->where('company_id', $user->company_id);
    }

    /** Judul, tujuan & deskripsi nomor ini milik user lain dan dikosongkan (lihat scopeMaskUnreadable). */
    public bool $isMasked = false;

    /**
     * Khusus halaman Nomor Dokumen: semua nomor di perusahaan user tampil, termasuk untuk
     * pembuat_surat, tetapi judul, tujuan & deskripsi milik user lain dikosongkan, kecuali bagi Sekretaris & super_admin.
     */
    public function scopeListed(Builder $query): Builder
    {
        return $query->inUserCompany()->maskUnreadable();
    }

    /** Nomor yang isinya boleh dibaca: milik sendiri atau dipakai dokumen sendiri; Sekretaris & super_admin semuanya. */
    public function scopeReadable(Builder $query): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user || $user->readsAllLetterNumbers()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where($query->qualifyColumn('created_by'), $user->id)
            ->orWhereHas('document', fn (Builder $d) => $d->where('user_id', $user->id)));
    }

    public function scopeMaskUnreadable(Builder $query): Builder
    {
        return $query->afterQuery(function ($letters): void {
            $letters = collect($letters)->whereInstanceOf(self::class)->filter(fn (self $l) => $l->getKey() !== null);

            if ($letters->isEmpty()) {
                return;
            }

            $readable = self::query()->readable()->whereKey($letters->map->getKey()->all())->pluck('id')->flip();
            $letters->reject(fn (self $l) => $readable->has($l->id))->each(fn (self $l) => $l->mask());
        });
    }

    private function mask(): void
    {
        $this->setRawAttributes([
            ...$this->getAttributes(),
            'judul_surat' => null, 'perihal' => null, 'tujuan' => null, 'deskripsi' => null,
        ], true);
        $this->isMasked = true;
    }

    /** Label pilihan di form dokumen: "001/A.2/SGG/VII/2025 — Judul surat". */
    public function getOptionLabelAttribute(): string
    {
        return filled($this->judul_surat) ? "{$this->nomor} — {$this->judul_surat}" : $this->nomor;
    }
}
