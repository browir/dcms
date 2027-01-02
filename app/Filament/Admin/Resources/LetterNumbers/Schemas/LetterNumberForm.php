<?php

namespace App\Filament\Admin\Resources\LetterNumbers\Schemas;

use App\Models\DocumentCategory;
use App\Models\LetterNumber;
use App\Models\Unit;
use App\Models\User;
use App\Services\LetterNumberManualService;
use App\Services\LetterNumberService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Form "Ambil Nomor Dokumen" — dipakai di halaman Nomor Dokumen dan langsung dari form
 * Tambah Dokumen (tombol + pada pilihan nomor dokumen).
 *
 * Mendukung dua mode:
 *  - Otomatis (default): nomor dihasilkan sistem dari counter per (perusahaan, tahun).
 *  - Manual: pengguna mengisi nomor sendiri; hanya untuk role tertentu.
 */
class LetterNumberForm
{
    /**
     * @param  string|null  $kelompok  batasi pilihan kategori ke Dokumen Resmi / Surat Keluar
     * @return array<int, Component|Field>
     */
    public static function components(?string $kelompok = null): array
    {
        $canManual = LetterNumberManualService::canCreateManual(Auth::user());

        return [
            // ── Mode pemilihan nomor ────────────────────────────────────────────
            Radio::make('numbering_type')
                ->label('Metode Penomoran')
                ->options([
                    LetterNumber::NUMBERING_AUTO   => 'Otomatis (Sistem)',
                    LetterNumber::NUMBERING_MANUAL => 'Manual (Kustom)',
                ])
                ->default(LetterNumber::NUMBERING_AUTO)
                ->inline()
                ->live()
                ->visible($canManual),

            // ── Pratinjau nomor otomatis ────────────────────────────────────────
            // Disimpan sebagai state (bukan Text statis) supaya ikut berubah di browser setiap
            // kategori/unit/tanggal diganti; nilainya tidak ikut disimpan (dehydrated false).
            TextInput::make('nomor_preview')
                ->label('Nomor yang akan terbit')
                ->disabled()
                ->dehydrated(false)
                ->extraInputAttributes(['style' => 'font-family:ui-monospace,monospace;font-weight:700;letter-spacing:.02em'])
                ->afterStateHydrated(fn (Get $get, Set $set) => self::refreshPreview($get, $set))
                ->visible(fn (Get $get): bool => ($get('numbering_type') ?? LetterNumber::NUMBERING_AUTO) === LetterNumber::NUMBERING_AUTO),

            // ── Input nomor manual ──────────────────────────────────────────────
            TextInput::make('nomor_manual')
                ->label('Nomor Dokumen')
                ->placeholder('Contoh: 001/SOP.2/SGG/VII/2026 atau format kustom')
                ->required(fn (Get $get): bool => ($get('numbering_type') ?? LetterNumber::NUMBERING_AUTO) === LetterNumber::NUMBERING_MANUAL)
                ->visible(fn (Get $get): bool => ($get('numbering_type') ?? LetterNumber::NUMBERING_AUTO) === LetterNumber::NUMBERING_MANUAL)
                ->maxLength(255)
                ->live(onBlur: true)
                ->helperText(function (?string $state): HtmlString {
                    if (blank($state)) {
                        return new HtmlString('<span style="font-size:.75rem;color:#64748b">Format nomor bebas. Standar sistem: <code>{urut}/{jenis}.{unit}/{perusahaan}/{bulan_romawi}/{tahun}</code></span>');
                    }

                    $warning = LetterNumberManualService::getPatternWarning($state);

                    if ($warning) {
                        return new HtmlString('<span style="font-size:.75rem;color:#d97706;font-weight:500">⚠️ '.e($warning).'</span>');
                    }

                    return new HtmlString('<span style="font-size:.75rem;color:#16a34a;font-weight:500">✓ Format sesuai pola standar</span>');
                }),

            // ── Field-field bersama (auto & manual) — layout 2 kolom persis Foto 2 ───────────
            Grid::make(2)
                ->schema([
                    Select::make('category_id')
                        ->label('Kategori Dokumen')
                        ->helperText('Kode kategori dipakai di nomor dokumen.')
                        ->options(fn (Get $get): array => self::categoryOptions($get('unit_id'), $kelompok))
                        ->searchable()
                        ->native(false)
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::refreshPreview($get, $set)),

                    Select::make('unit_id')
                        ->label('Unit')
                        ->helperText(fn () => ! Auth::user()?->hasRole(['super_admin', 'direktur', 'Sekretaris']) && filled(Auth::user()?->unit_id)
                            ? 'Unit terkunci sesuai unit kerja bawaan akun Anda.'
                            : 'Perusahaan penerbit mengikuti unit.')
                        ->options(fn () => self::groupedUnitOptions())
                        // Bawaan Filament hanya menampilkan 50 opsi pertama pada select yang bisa dicari;
                        // super admin punya ratusan unit lintas perusahaan, jadi tampilkan semuanya.
                        ->optionsLimit(1000)
                        ->default(fn () => Auth::user()?->unit_id ?? self::defaultUnitId())
                        ->disabled(fn () => ! Auth::user()?->hasRole(['super_admin', 'direktur', 'Sekretaris']) && filled(Auth::user()?->unit_id))
                        ->dehydrated()
                        ->searchable()
                        ->native(false)
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::refreshPreview($get, $set)),

                    DatePicker::make('tanggal_surat')
                        ->label('Tanggal Dokumen')
                        ->helperText('Menentukan bulan & tahun di nomor. Hanya hari ini atau tanggal mundur.')
                        ->maxDate(fn () => today()->endOfDay())
                        ->validationMessages(['before_or_equal' => 'Tanggal dokumen tidak boleh melewati hari ini.'])
                        ->native(false)
                        ->displayFormat('d M Y')
                        ->default(fn () => today())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::refreshPreview($get, $set)),

                    TextInput::make('judul_surat')
                        ->label('Judul')
                        ->required()
                        ->maxLength(255),

                    TextInput::make('tujuan')
                        ->label('Tujuan')
                        ->placeholder('Contoh: Dinas Kesehatan Kota Banjarbaru')
                        ->required()
                        ->maxLength(255),

                    Textarea::make('deskripsi')
                        ->label('Deskripsi')
                        ->rows(2),

                    Toggle::make('is_external')
                        ->label('Surat dibuat di luar sistem')
                        ->helperText('Aktifkan bila surat diketik di luar DCMS (mis. Word) dan hanya butuh nomor. Nomor tidak akan masuk daftar "Belum diisi".')
                        ->default(false),
                ]),
        ];
    }

    /**
     * Terbitkan nomor dari data form di atas.
     * Merutekan ke auto atau manual berdasarkan pilihan numbering_type.
     */
    public static function issue(array $data): LetterNumber
    {
        /** @var User|null $user */
        $user = Auth::user();

        // Otorisasi fitur penomoran dokumen
        if ($user && ! $user->can('create', LetterNumber::class)) {
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'Anda tidak memiliki hak akses untuk menerbitkan nomor dokumen.'
            );
        }

        // Kunci unit ke unit bawaan akun untuk user biasa (mencegah manipulasi input)
        if ($user && ! $user->hasRole(['super_admin', 'direktur', 'Sekretaris']) && $user->unit_id) {
            $data['unit_id'] = $user->unit_id;
        }

        $mode = $data['numbering_type'] ?? LetterNumber::NUMBERING_AUTO;

        $unit     = Unit::query()->findOrFail($data['unit_id']);
        $category = DocumentCategory::query()->findOrFail($data['category_id']);
        $tanggal  = Carbon::parse($data['tanggal_surat']);

        // Pertahanan kedua selain maxDate() di form: nomor tidak boleh diterbitkan untuk tanggal depan.
        if ($tanggal->isAfter(today()->endOfDay())) {
            throw ValidationException::withMessages([
                'tanggal_surat' => 'Tanggal dokumen tidak boleh melewati hari ini.',
            ]);
        }

        if ($mode === LetterNumber::NUMBERING_MANUAL) {
            // Otorisasi ganda (defensive): visible() hanya menyembunyikan UI.
            if (! LetterNumberManualService::canCreateManual($user)) {
                throw new \Illuminate\Auth\Access\AuthorizationException(
                    'Anda tidak memiliki hak akses untuk menerbitkan nomor dokumen manual.'
                );
            }

            $letter = LetterNumberManualService::issue(
                unit: $unit,
                jenis: $category,
                tanggal: $tanggal,
                nomorManual: $data['nomor_manual'] ?? '',
                judul: $data['judul_surat'],
                deskripsi: $data['deskripsi'] ?? null,
                by: $user,
            );
        } else {
            // Mode otomatis — perilaku identik dengan sebelum fitur ini ditambahkan.
            $letter = app(LetterNumberService::class)->issue(
                $unit,
                $category,
                $tanggal,
                $data['judul_surat'],
                deskripsi: $data['deskripsi'] ?? null,
                by: $user,
            );
        }

        if (filled($data['tujuan'] ?? null)) {
            $letter->update(['tujuan' => $data['tujuan']]);
        }

        // Surat dibuat di luar sistem: hanya butuh nomor, tidak perlu diisi dokumen resmi.
        if (! empty($data['is_external'])) {
            $letter->forceFill(['is_external' => true])->save();
        }

        return $letter;
    }

    private static function refreshPreview(Get $get, Set $set): void
    {
        $set('nomor_preview', self::preview($get));
    }

    private static function preview(Get $get): string
    {
        $unitId = $get('unit_id') ?: self::defaultUnitId();
        $unit = $unitId ? Unit::query()->with(['company', 'department.company'])->find($unitId) : null;
        $company = $unit?->company ?? $unit?->department?->company ?? Auth::user()?->company;

        return app(LetterNumberService::class)->preview(
            $company,
            DocumentCategory::query()->find($get('category_id'))?->code,
            $unit,
            filled($get('tanggal_surat')) ? Carbon::parse($get('tanggal_surat')) : today(),
        );
    }

    /**
     * Kategori aktif untuk perusahaan unit terpilih (atau perusahaan user), dikelompokkan
     * per Dokumen Resmi / Surat Keluar.
     *
     * @return array<string, array<int, string>>|array<int, string>
     */
    public static function categoryOptions(mixed $unitId, ?string $kelompok = null): array
    {
        $unitId = $unitId ?: self::defaultUnitId();
        $unit = $unitId ? Unit::query()->with(['company', 'department.company'])->find($unitId) : null;
        $companyId = $unit?->company_id
            ?? $unit?->department?->company_id
            ?? Auth::user()?->company_id;

        $categories = DocumentCategory::query()
            ->usableFor($companyId)
            ->when($kelompok, fn (Builder $q) => $q->where('kelompok', $kelompok))
            ->orderByRaw('LENGTH(code), code ASC')
            ->get();

        if ($kelompok) {
            return $categories->mapWithKeys(fn (DocumentCategory $c) => [$c->id => $c->option_label])->all();
        }

        // Jika perusahaan memiliki kategori khusus kode A-Z (seperti RSUSM), tampilkan urut A..Z langsung agar mudah dicari
        $hasCompanySpecific = $companyId && DocumentCategory::where('company_id', $companyId)->where('is_active', true)->whereNotNull('code')->exists();
        if ($hasCompanySpecific) {
            return $categories->mapWithKeys(fn (DocumentCategory $c) => [
                $c->id => $c->option_label . ' (' . (DocumentCategory::KELOMPOK[$c->kelompok] ?? '') . ')',
            ])->all();
        }

        return $categories
            ->groupBy(fn (DocumentCategory $c) => DocumentCategory::KELOMPOK[$c->kelompok] ?? 'Lainnya')
            ->map(fn ($group) => $group->mapWithKeys(fn (DocumentCategory $c) => [$c->id => $c->option_label])->all())
            ->all();
    }

    /** Unit default berdasarkan profil user atau unit pertama dari perusahaan user */
    public static function defaultUnitId(): ?int
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user?->unit_id) {
            return $user->unit_id;
        }

        if ($user?->company_id) {
            return Unit::query()
                ->where('is_active', true)
                ->where(function (Builder $q) use ($user) {
                    $q->where('company_id', $user->company_id)
                        ->orWhereHas('department', fn ($d) => $d->where('company_id', $user->company_id));
                })
                ->orderByRaw(self::unitSortSql())
                ->value('id');
        }

        return null;
    }

    /**
     * Urutan unit dalam satu perusahaan: unit resmi bernomor (units.kode terisi: 01, 02, ...)
     * lebih dulu, lalu unit lama tanpa kode; masing-masing urut alami (2 sebelum 10).
     */
    private static function unitSortSql(): string
    {
        return "CASE WHEN units.kode IS NULL OR units.kode = '' THEN 1 ELSE 0 END ASC, "
            .'LENGTH(COALESCE(units.kode, units.prefix, units.name)) ASC, '
            .'COALESCE(units.kode, units.prefix, units.name) ASC';
    }


    /**
     * Opsi unit untuk select: dikelompokkan per perusahaan (judul grup = nama perusahaan)
     * bila pengguna bisa melihat lebih dari satu perusahaan; daftar datar bila hanya satu.
     *
     * @return array<string, array<int, string>>|array<int, string>
     */
    public static function groupedUnitOptions(): array
    {
        $units = self::selectableUnits();
        $groupOf = fn (Unit $unit): string => ($unit->company ?? $unit->department?->company)?->name ?? 'Tanpa Perusahaan';

        if ($units->map($groupOf)->unique()->count() <= 1) {
            return self::unitLabels($units);
        }

        // Urutan grup & isi mengikuti urutan selectableUnits() (perusahaan pengguna lebih dulu).
        return $units
            ->groupBy($groupOf)
            ->map(fn (Collection $group): array => self::unitLabels($group))
            ->all();
    }

    /** Unit yang boleh dipilih: disaring berdasarkan perusahaan bawaan akun */
    public static function unitOptions(): array
    {
        return self::unitLabels(self::selectableUnits());
    }

    /**
     * Unit aktif yang boleh dipilih pengguna, terurut per perusahaan lalu unit bernomor lebih dulu.
     *
     * @return Collection<int, Unit>
     */
    private static function selectableUnits(): Collection
    {
        /** @var User|null $user */
        $user = Auth::user();
        $all  = $user?->hasRole('super_admin') || $user?->can('view_all_companies_data');
        $userCompanyId = $user?->company_id;

        // Perusahaan efektif unit = units.company_id, atau perusahaan departemennya bila kosong.
        // Unit lama (mis. ACC-BJB) sering hanya terhubung lewat departemen (company_id NULL);
        // tanpa ini mereka terurut paling atas dan menutupi unit resmi bernomor (01, 02, ...).
        $companyExpr = 'COALESCE(units.company_id, unit_dept.company_id)';

        return Unit::query()
            ->select('units.*')
            ->leftJoin('departments as unit_dept', 'unit_dept.id', '=', 'units.department_id')
            ->with(['company', 'department.company'])
            ->where('units.is_active', true)
            ->when(! $all && $userCompanyId, fn (Builder $q) => $q->whereRaw("{$companyExpr} = ?", [$userCompanyId]))
            ->when($all && $userCompanyId, fn (Builder $q) => $q->orderByRaw("CASE WHEN {$companyExpr} = ? THEN 0 ELSE 1 END", [$userCompanyId]))
            ->orderByRaw("{$companyExpr} ASC")
            ->orderByRaw(self::unitSortSql())
            ->get();
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @return array<int, string>
     */
    private static function unitLabels(Collection $units): array
    {
        $service = app(LetterNumberService::class);

        return $units
            ->mapWithKeys(function (Unit $unit) use ($service) {
                $comp = $unit->company ?? $unit->department?->company;
                $compCode = $comp ? $service->companyCode($comp) : '-';

                return [$unit->id => "{$compCode} · {$service->unitCode($unit)} — {$unit->name}"];
            })
            ->all();
    }
}