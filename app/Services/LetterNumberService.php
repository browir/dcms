<?php

namespace App\Services;

use App\Enum\JenisSurat;
use App\Models\Company;
use App\Models\DocumentCategory;
use App\Models\LetterNumber;
use App\Models\Surat;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penomoran surat format HRIS (lihat PENOMORAN-SURAT-HRIS.md):
 *
 *   {urut:3 digit}/{kode_jenis}.{kode_unit}/{kode_surat_perusahaan}/{bulan_romawi}/{tahun}
 *   contoh: 001/A.2/SGG/VII/2025
 *
 * - Counter per (perusahaan, tahun tanggal surat): semua jenis & unit berbagi satu urutan,
 *   tidak reset per bulan, lewat 999 jadi 4 digit.
 * - Bulan & tahun diambil dari tanggal surat, bukan hari ini.
 * - generate() wajib dipanggil di dalam transaksi yang sama dengan INSERT dokumen, supaya
 *   row lock menahan user lain sampai commit dan nomor tidak bocor kalau insert gagal.
 */
class LetterNumberService
{
    public const ROMAWI = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * Ambil nomor urut berikutnya dan kunci counter-nya.
     *
     * Jika nomor yang dihasilkan sudah dipakai oleh nomor manual, counter di-increment lagi
     * sampai nomor yang belum terpakai ditemukan. Ini mencegah crash tanpa menimpa data.
     *
     * @return array{number: string, sequence: int}
     */
    public function generate(Company $company, JenisSurat|string $jenis, ?Unit $unit, Carbon $tanggal): array
    {
        if (DB::transactionLevel() === 0) {
            return DB::transaction(fn () => $this->generate($company, $jenis, $unit, $tanggal));
        }

        $key = ['company_id' => $company->id, 'year' => $tanggal->year];

        // Loop sampai nomor yang dihasilkan belum dipakai (collision dengan nomor manual).
        do {
            // Satu perintah atomik: buat counter (mulai 1) atau naikkan 1, sekaligus mengunci barisnya
            // sampai commit. Jangan dipecah jadi INSERT IGNORE + SELECT ... FOR UPDATE: INSERT IGNORE
            // mengambil shared lock, sehingga user yang bersamaan saling deadlock dan gagal dapat nomor.
            DB::table('letter_number_counters')->upsert(
                [[...$key, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]],
                ['company_id', 'year'],
                ['last_number' => DB::raw('letter_number_counters.last_number + 1'), 'updated_at' => now()],
            );
            $sequence = (int) DB::table('letter_number_counters')->where($key)->lockForUpdate()->value('last_number');

            $number = $this->format($sequence, $jenis, $this->unitCode($unit), $this->companyCode($company), $tanggal, $company->nomorDigit());
        } while (
            LetterNumber::query()->whereRaw('LOWER(nomor) = ?', [mb_strtolower($number)])->exists()
            // Nomor lama dari menu Surat Keluar (Administrasi) yang sudah ditutup juga dihindari.
            || Surat::withTrashed()->whereRaw('LOWER(nomor) = ?', [mb_strtolower($number)])->exists()
        );

        return [
            'number'   => $number,
            'sequence' => $sequence,
        ];
    }

    /**
     * Terbitkan nomor surat baru dan catat ke register. Perusahaan penerbit mengikuti unit
     * (unit → departemen → perusahaan), seperti di HRIS.
     */
    public function issue(
        Unit $unit,
        DocumentCategory|JenisSurat|string $jenis,
        Carbon $tanggal,
        string $judul,
        ?string $perihal = null,
        ?string $deskripsi = null,
        ?User $by = null,
    ): LetterNumber {
        $department = $unit->department;
        $company = $unit->company ?? $department?->company;

        if (! $company) {
            throw new InvalidArgumentException("Unit {$unit->name} belum terhubung ke perusahaan.");
        }

        // Kategori dokumen menentukan kode jenis di nomor; kode saja tetap diterima (mis. surat kegiatan).
        $category = $jenis instanceof DocumentCategory ? $jenis : null;
        $jenis = match (true) {
            $category !== null => $category->jenis() ?? throw new InvalidArgumentException("Kategori {$category->name} belum punya kode jenis."),
            $jenis instanceof JenisSurat => $jenis,
            default => JenisSurat::from($jenis),
        };
        $category ??= DocumentCategory::forCode($jenis, $company->id);

        // Banyak user bisa mengambil nomor bersamaan. Counter dikunci (lockForUpdate) di dalam
        // transaksi, jadi nomor otomatis tidak pernah kembar. Pengaman tambahan:
        //  - deadlock (SQLSTATE 40001) → transaksi diulang otomatis hingga 5x;
        //  - nomor yang sama baru saja diterbitkan manual oleh user lain (index unique `nomor`
        //    menolak) → transaksi dibatalkan, counter ikut rollback, lalu diulang sehingga
        //    generate() melewati nomor yang sudah terpakai itu.
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->issueOnce($unit, $jenis, $category, $tanggal, $judul, $perihal, $deskripsi, $by, $department, $company);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    private function issueOnce(
        Unit $unit,
        JenisSurat $jenis,
        ?DocumentCategory $category,
        Carbon $tanggal,
        string $judul,
        ?string $perihal,
        ?string $deskripsi,
        ?User $by,
        mixed $department,
        Company $company,
    ): LetterNumber {
        return DB::transaction(function () use ($unit, $jenis, $category, $tanggal, $judul, $perihal, $deskripsi, $by, $department, $company) {
            ['number' => $number, 'sequence' => $sequence] = $this->generate($company, $jenis, $unit, $tanggal);

            return LetterNumber::create([
                'nomor' => $number,
                'nomor_urut' => $sequence,
                'jenis_surat' => $jenis,
                'category_id' => $category?->id,
                'company_id' => $company->id,
                'department_id' => $department->id,
                'unit_id' => $unit->id,
                'tanggal_surat' => $tanggal->toDateString(),
                'judul_surat' => $judul,
                'perihal' => $perihal,
                'deskripsi' => $deskripsi,
                'created_by' => $by?->id,
            ]);
        }, 5); // retry otomatis saat deadlock
    }

    /**
     * Mundurkan counter ke nomor terakhir yang tersisa sebelum $letter dihapus. Counter dikunci dulu
     * supaya nomor yang sedang diambil user lain ikut terhitung dan urutannya tidak terpakai dua kali.
     */
    public function rewindCounterFor(LetterNumber $letter): void
    {
        if (! $letter->nomor_urut) {
            return;
        }

        $year = $letter->tanggal_surat?->year ?? now()->year;
        $key = ['company_id' => $letter->company_id, 'year' => $year];

        DB::transaction(function () use ($letter, $year, $key) {
            DB::table('letter_number_counters')->where($key)->lockForUpdate()->value('last_number');

            $last = LetterNumber::query()
                ->where('company_id', $letter->company_id)
                ->whereYear('tanggal_surat', $year)
                ->whereKeyNot($letter->id)
                ->lockForUpdate()
                ->max('nomor_urut') ?? 0;

            DB::table('letter_number_counters')->where($key)->update(['last_number' => $last, 'updated_at' => now()]);
        }, 5);
    }

    /** Pratinjau nomor berikutnya tanpa memakai counter (untuk form). */
    public function preview(?Company $company, JenisSurat|string|null $jenis, ?Unit $unit, ?Carbon $tanggal): string
    {
        $tanggal ??= today();

        $last = $company
            ? (int) DB::table('letter_number_counters')
                ->where(['company_id' => $company->id, 'year' => $tanggal->year])
                ->value('last_number')
            : 0;

        return $this->format(
            $last + 1,
            $jenis ?? '?',
            $unit ? $this->unitCode($unit) : '?',
            $company ? $this->companyCode($company) : '?',
            $tanggal,
            $company?->nomorDigit() ?? 3,
        );
    }

    /** @param int $digit Panjang nomor urut (Company::nomorDigit(), default 3). */
    public function format(int $sequence, JenisSurat|string $jenis, string $unitCode, string $companyCode, Carbon $tanggal, int $digit = 3): string
    {
        return sprintf(
            '%s/%s.%s/%s/%s/%d',
            str_pad((string) $sequence, max(1, $digit), '0', STR_PAD_LEFT),
            $jenis instanceof JenisSurat ? $jenis->value : $jenis,
            $unitCode,
            $companyCode,
            self::ROMAWI[$tanggal->month - 1],
            $tanggal->year,
        );
    }

    /** Kode unit di nomor: kolom kode unit (prefix); cadangan inisial nama unit. */
    public function unitCode(?Unit $unit): string
    {
        if (! $unit) {
            return '-';
        }

        if (filled($unit->prefix)) {
            return strtoupper(trim($unit->prefix));
        }

        $initials = collect(preg_split('/\s+/', trim((string) $unit->name)) ?: [])
            ->filter()
            ->map(fn (string $word) => strtoupper(mb_substr($word, 0, 1)))
            ->implode('');

        return $initials !== '' ? mb_substr($initials, 0, 6) : '-';
    }

    /** Kode penerbit di nomor: kode_surat perusahaan; cadangan kode perusahaan. */
    public function companyCode(Company $company): string
    {
        return strtoupper(trim($company->kode_surat ?: $company->code));
    }
}
