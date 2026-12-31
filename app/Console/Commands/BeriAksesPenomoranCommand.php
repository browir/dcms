<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use App\Support\RoleAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Memberi akses penomoran & surat keluar ke daftar pegawai RSU Syifa Medika Banjarbaru.
 *
 * - Komite & kepala unit/instalasi: role dasar (pegawai/user/kepala_unit) DIGANTI pembuat_surat.
 * - Manajemen: role lama dipertahankan, ditambah akses_penomoran.
 *
 * Hanya nama yang cocok persis (tanpa gelar) dan tunggal yang diproses. Sisanya dilaporkan dan
 * bisa ditentukan lewat --pilih="Nama di daftar=ID user".
 */
class BeriAksesPenomoranCommand extends Command
{
    protected $signature = 'surat:beri-akses
                            {--dry-run : Hanya tampilkan rencana, tanpa mengubah data}
                            {--pilih=* : Tentukan akun secara manual, format "Nama di daftar=ID user"}';

    protected $description = 'Beri akses penomoran & surat keluar ke komite, kepala unit/instalasi, dan manajemen RSU Banjarbaru.';

    private const COMPANY_CODE = 'RSUSMBJB';

    public const PEMBUAT_SURAT = [
        // Komite
        'Syarif Hidayat', 'Agung Nur Rahimi', 'Risdiati Fauziah',
        // Kepala unit & kepala instalasi
        'Saniah', 'Lita Iriyanti', 'Rizqa Hayati', 'Shofia Rahmah', 'Muhammad Humaidi',
        'Novie Karina', 'Fika Ayu Aristiani', 'Risma', 'Siti Rahmah', 'Abdurrahman Musyaffa',
        'Laili Agustina', 'Geby Pathia', 'Wahyu Romadoni', 'Muhammad Rivki Avrian', 'Haifi Ribani',
        'Indri Anjar Wicaksono', 'Ahmad Lutfi', 'M. Dimas Septian Anugerah S', 'Rudy Alpianoor',
        'Dara Faradilla Kholipah', 'Nurul Putri Hidayanti', 'Muhammad Rizki', 'Laila Rahmi Jamilah',
        'Erfani Amara Bittaqwa', 'Fahrizal Setiawan', 'Nur Indra', 'Nurul Alia', 'Mida Ridayanti',
        'Evi Febriana Pratiwi', 'Ritna Mahdiaty Ariestina', 'Nadya Yusniarti',
        'Raras Putri Hadistiani', 'Putri Astriana',
    ];

    public const MANAJEMEN = ['Puga Sharaz Wangi', 'Abdul Latif', 'Mirajjudin Alvianor'];

    public function handle(): int
    {
        $company = Company::query()->where('code', self::COMPANY_CODE)->first();

        if (! $company) {
            $this->error('Perusahaan dengan kode '.self::COMPANY_CODE.' tidak ditemukan.');

            return self::FAILURE;
        }

        $manual = $this->manualChoices();

        if ($manual === null) {
            return self::FAILURE;
        }

        $users = User::query()->with(['roles', 'permissions', 'company', 'unit.department'])->get();
        $rows = [];
        $ready = [];

        foreach ([[self::PEMBUAT_SURAT, false], [self::MANAJEMEN, true]] as [$names, $management]) {
            foreach ($names as $name) {
                [$user, $problem] = $this->match($name, $users, $company, $manual[$name] ?? null);
                $problem ??= $this->problem($user, $company, $management);

                $rows[] = [
                    $name,
                    $user ? "#{$user->id} {$user->name}" : '-',
                    $user?->unit ? "{$user->unit->name} (".($user->unit->prefix ?: 'tanpa kode').')' : '-',
                    $user?->roles->pluck('name')->implode(', ') ?: '-',
                    $problem ?? ('SIAP: '.($management ? '+ ' : 'ganti ke ').$this->targetRole($management)),
                ];

                if ($problem === null) {
                    $ready[] = [$user, $management];
                }
            }
        }

        $this->table(['Nama di daftar', 'Akun', 'Unit (kode)', 'Role sekarang', 'Hasil'], $rows);
        $this->line(count($ready).' siap, '.(count($rows) - count($ready)).' perlu dicek (dilewati).');

        if ($this->option('dry-run')) {
            $this->info('Dry run: tidak ada data yang diubah.');

            return self::SUCCESS;
        }

        if ($ready === [] || ! $this->confirm('Terapkan role ke '.count($ready).' akun di atas?')) {
            $this->warn('Dibatalkan, tidak ada data yang diubah.');

            return self::SUCCESS;
        }

        RoleAccess::ensureLetterRoles();

        DB::transaction(function () use ($ready): void {
            foreach ($ready as [$user, $management]) {
                $management
                    ? $user->assignRole($this->targetRole(true))
                    : $user->syncRoles([$this->targetRole(false)]);
            }
        });

        $this->info(count($ready).' akun diperbarui.');

        return self::SUCCESS;
    }

    private function targetRole(bool $management): string
    {
        return $management ? RoleAccess::AKSES_PENOMORAN_ROLE : RoleAccess::PEMBUAT_SURAT_ROLE;
    }

    /** @return array<string, int>|null null kalau ada opsi --pilih yang tidak valid */
    private function manualChoices(): ?array
    {
        $choices = [];

        foreach ($this->option('pilih') as $option) {
            [$name, $id] = array_pad(explode('=', $option, 2), 2, '');
            $name = trim($name);

            if (! in_array($name, [...self::PEMBUAT_SURAT, ...self::MANAJEMEN], true) || ! ctype_digit(trim($id))) {
                $this->error("Opsi --pilih tidak valid: \"{$option}\". Pakai nama persis seperti di daftar, mis. --pilih=\"Risma=123\".");

                return null;
            }

            $choices[$name] = (int) trim($id);
        }

        return $choices;
    }

    /**
     * @param  Collection<int, User>  $users
     * @return array{0: ?User, 1: ?string}
     */
    private function match(string $name, Collection $users, Company $company, ?int $manualId): array
    {
        if ($manualId !== null) {
            $user = $users->firstWhere('id', $manualId);

            return [$user, $user ? null : "ID {$manualId} tidak ditemukan"];
        }

        $target = self::normalize($name);
        $exact = $users->filter(fn (User $u) => self::normalize($u->name) === $target);
        $inCompany = $exact->where('company_id', $company->id);
        $found = $inCompany->isNotEmpty() ? $inCompany : $exact;

        if ($found->count() === 1) {
            return [$found->first(), null];
        }

        if ($found->isNotEmpty()) {
            return [null, 'GANDA: '.self::describe($found)];
        }

        $similar = $users->filter(fn (User $u) => str_contains(' '.self::normalize($u->name).' ', " {$target} "));

        return [null, $similar->isEmpty() ? 'TIDAK DITEMUKAN' : 'MIRIP: '.self::describe($similar)];
    }

    private function problem(User $user, Company $company, bool $management): ?string
    {
        $roles = $user->roles->pluck('name');

        if ($user->is_external || $user->is_active === false) {
            return 'Akun eksternal/nonaktif';
        }

        if ($user->company_id !== $company->id) {
            return 'Perusahaan akun: '.($user->company?->name ?? 'kosong');
        }

        // Direktur memilih unit sendiri di form; akun lain terkunci ke unitnya.
        if (! ($management && $roles->contains('direktur'))) {
            if (! $user->unit) {
                return 'Unit belum diisi';
            }

            if (($user->unit->company_id ?? $user->unit->department?->company_id) !== $company->id) {
                return 'Unit bukan milik '.$company->name;
            }
        }

        if ($management) {
            return $roles->contains(RoleAccess::PEMBUAT_SURAT_ROLE) ? 'Manajemen memegang role pembuat_surat' : null;
        }

        $replaceable = ['pegawai', 'user', 'kepala_unit', RoleAccess::PEMBUAT_SURAT_ROLE, config('keycloak-sso.dcms.default_role')];
        $other = $roles->diff($replaceable);

        if ($other->isNotEmpty()) {
            return 'Punya role lain: '.$other->implode(', ');
        }

        // Izin langsung di akun tidak ikut hilang saat role diganti.
        $direct = $user->permissions->pluck('name')
            ->filter(fn (string $p) => str_ends_with($p, ':IncomingLetter') || $p === 'view_all_companies_data');

        return $direct->isNotEmpty() ? 'Punya izin langsung: '.$direct->implode(', ') : null;
    }

    /** Nama tanpa gelar & tanda baca; M./Muh./Mohammad disamakan menjadi muhammad. */
    private static function normalize(string $name): string
    {
        $name = trim((string) preg_replace('/[^\pL]+/u', ' ', mb_strtolower(explode(',', $name)[0])));
        $name = (string) preg_replace('/^(?:(?:dr|drg|apt|prof|ns|hj|h) )+/', '', $name);

        return (string) preg_replace('/^(?:m|muh|moh|muhamad|mohamad|mohammad|muhammad) /', 'muhammad ', $name);
    }

    /** @param  Collection<int, User>  $users */
    private static function describe(Collection $users): string
    {
        return $users->take(5)->map(fn (User $u) => "#{$u->id} {$u->name} [".($u->unit?->name ?? $u->company?->name ?? '-').']')->implode('; ');
    }
}
