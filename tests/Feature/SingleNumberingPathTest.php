<?php

namespace Tests\Feature;

use App\Enum\JenisSurat;
use App\Models\Company;
use App\Models\Department;
use App\Models\LetterNumber;
use App\Models\Surat;
use App\Models\Unit;
use App\Services\LetterNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Satu jalur penomoran: semua nomor (dokumen & surat keluar, termasuk surat di luar sistem)
 * diambil lewat register Nomor Dokumen. Menu Surat Keluar lama ditutup.
 */
class SingleNumberingPathTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::create(['name' => 'RSU Syifa Medika Banjarbaru', 'code' => 'RSUSMBJB', 'kode_surat' => 'RSUSM', 'nomor_digit' => 4]);
        $department = Department::create(['name' => 'Umum', 'code' => 'UMM', 'company_id' => $company->id]);
        $this->unit = Unit::create(['name' => 'Kepegawaian', 'prefix' => '2', 'department_id' => $department->id]);
    }

    public function test_nomor_surat_di_luar_sistem_tidak_masuk_daftar_belum_diisi(): void
    {
        $letter = app(LetterNumberService::class)->issue(
            $this->unit, JenisSurat::SURAT_KEPUTUSAN, Carbon::parse('2026-12-19'), 'Surat ke Dinkes',
        );
        $this->assertSame(1, LetterNumber::query()->available()->count());

        $letter->forceFill(['is_external' => true])->save();

        $this->assertSame(0, LetterNumber::query()->available()->count());
    }

    public function test_nomor_baru_melewati_nomor_lama_dari_menu_surat_keluar(): void
    {
        // Nomor yang dulu terbit lewat menu Surat Keluar (Administrasi).
        Surat::create([
            'nomor' => '0001/E.2/RSUSM/XII/2026',
            'tipe_surat' => 'keluar',
            'jenis' => 'E',
            'unit_id' => $this->unit->id,
            'tanggal' => '2026-12-01',
            'judul_surat' => 'Surat lama',
            'dibuat_oleh_nama' => 'Sistem',
        ]);

        $letter = app(LetterNumberService::class)->issue(
            $this->unit, JenisSurat::SURAT_KEPUTUSAN, Carbon::parse('2026-12-19'), 'SK baru',
        );

        $this->assertSame('0002/E.2/RSUSM/XII/2026', $letter->nomor);
    }
}
