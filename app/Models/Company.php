<?php

// app/Models/Company.php test123 test

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class Company extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['name', 'code', 'kode_surat', 'nomor_digit', 'whatsapp_group', 'is_active'];

    protected $casts = [
        'nomor_digit' => 'integer',
    ];

    /** Panjang digit nomor urut (zero-padding). Default 3; RSU Syifa Medika Banjarbaru 4. */
    public function nomorDigit(): int
    {
        return max(1, (int) ($this->nomor_digit ?: 3));
    }

    /**
     * Perusahaan yang punya kop surat resmi sendiri (public/images/kop-rsusm.*):
     * RSU Syifa Medika Banjarbaru. RSU Syifa Medika Barabai tidak termasuk.
     */
    public function usesRsuLetterhead(): bool
    {
        return str_contains(mb_strtolower((string) $this->name), 'syifa medika banjarbaru');
    }

    /** Format nomor urut sesuai digit perusahaan (mis. 1 → 001 atau 0001). */
    public function padNomor(int $urut): string
    {
        return str_pad((string) $urut, $this->nomorDigit(), '0', STR_PAD_LEFT);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(DocumentCategory::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    // Get document counter untuk bulan ini
    public function getCurrentMonthDocumentCount($departmentId = null): int
    {
        $query = $this->documents()->whereYear('created_at', date('Y'))->whereMonth('created_at', date('m'));

        if ($departmentId) {
            $query->where('department_id', $departmentId);
        }

        return $query->count();
    }
}
