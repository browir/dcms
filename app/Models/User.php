<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use NotificationChannels\WebPush\HasPushSubscriptions;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements Auditable, FilamentUser, HasAvatar
{
    use HasFactory, HasPushSubscriptions, HasRoles, Notifiable, \OwenIt\Auditing\Auditable;

    // ── 2FA traits & helpers ─────────────────────────────────────────────────
    use \App\Concerns\HasTwoFactor;

    protected $fillable = [
        'name',
        'email',
        'avatar_url',
        'signature_path',
        'phone',
        'username',
        'nip',
        'password',
        'password_changed_at',
        'company_id',
        'department_id',
        'unit_id',
        'email_verified_at',
        'is_active',
        'is_external',
        'instansi',
        'allowed_company_ids',
        'two_factor_enabled',
        'two_factor_enabled_at',
        'two_factor_type',
        'two_factor_secret',
        'default_trust_days',
    ];

    /**
     * URL Avatar untuk Filament Navbar & Profile.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        $path = $this->avatar_url;

        if (blank($path)) {
            return null;
        }

        // Sudah berupa URL penuh (mis. dari SSO) — pakai apa adanya
        if (preg_match('#^(https?:)?//|^data:#i', $path)) {
            return $path;
        }

        // File hilang → null, Filament menampilkan inisial (bukan ikon gambar rusak)
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $version = $disk->lastModified($path);

        // public/storage sudah ter-symlink: sajikan statis lewat web server
        if (is_file(public_path('storage/'.ltrim($path, '/')))) {
            return asset('storage/'.ltrim($path, '/')).'?v='.$version;
        }

        // Belum ter-symlink: sajikan lewat route aplikasi
        return route('user.avatar', ['user' => $this->getKey(), 'v' => $version]);
    }

    /**
     * Data file foto profil untuk komponen FileUpload (FilePond) di form Profil & User.
     * Bawaan Filament memakai Storage::url() → /storage/avatars/... yang 404 bila
     * public/storage belum di-symlink; FilePond lalu gagal memuat dan foto tak bisa diganti.
     * URL-nya diganti dengan URL yang sama seperti avatar di topbar.
     */
    public static function avatarUploadedFile(\Filament\Forms\Components\BaseFileUpload $component, string $file, string|array|null $storedFileNames, mixed $record = null): ?array
    {
        $data = $component->getUploadedFile($file, $storedFileNames);

        if ($data === null || is_file(public_path('storage/'.ltrim($file, '/')))) {
            return $data;
        }

        $owner = $record instanceof self ? $record : auth()->user();
        if ($owner instanceof self && $owner->avatar_url === $file && ($url = $owner->getFilamentAvatarUrl())) {
            $data['url'] = $url;
        }

        return $data;
    }

    /**
     * Nomor tujuan untuk channel notifikasi WhatsApp via n8n.
     * Laravel memanggil routeNotificationFor{Channel}() secara otomatis.
     */
    public function routeNotificationForN8n(): ?string
    {
        return $this->phone;
    }

    public function routeNotificationForWhatsapp(): ?string
    {
        return $this->phone;
    }

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    protected $casts = [
        'email_verified_at'      => 'datetime',
        'password'               => 'hashed',
        'is_active'              => 'boolean',
        'is_external'            => 'boolean',
        'allowed_company_ids'    => 'array',
        'company_id'             => 'integer',
        'department_id'          => 'integer',
        'unit_id'                => 'integer',
        'two_factor_enabled'     => 'boolean',
        'two_factor_enabled_at'  => 'datetime',
        'two_factor_secret'      => 'encrypted',
        'default_trust_days'     => 'integer',
        'password_changed_at'    => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_changed_at = now();

                // Arsipkan kata sandi lama ke riwayat jika ada
                if ($user->getOriginal('password')) {
                    \App\Models\PasswordHistory::create([
                        'user_id'    => $user->id,
                        'password'   => $user->getOriginal('password'),
                        'created_at' => now(),
                    ]);
                }
            }
        });

        static::created(function (User $user) {
            if ($user->password && ! $user->password_changed_at) {
                $user->password_changed_at = now();
            }
        });
    }

    public function passwordHistories(): HasMany
    {
        return $this->hasMany(\App\Models\PasswordHistory::class);
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(\App\Models\UserLoginHistory::class);
    }

    /**
     * Berapa hari sejak kata sandi terakhir diubah.
     */
    public function passwordAgeDays(): ?int
    {
        if (! $this->password_changed_at) {
            return null;
        }

        return (int) $this->password_changed_at->diffInDays(now());
    }

    /**
     * Apakah disarankan untuk rotasi kata sandi (> 90 hari).
     */
    public function isPasswordRotationRecommended(): bool
    {
        $age = $this->passwordAgeDays();

        return $age !== null && $age >= 90;
    }

    /**
     * Filament Panel Access
     */
    /**
     * Perusahaan tujuan surat yang boleh dipilih pengirim eksternal (id => nama).
     * allowed_company_ids kosong/NULL = semua perusahaan.
     */
    public function sendableCompanyOptions(): array
    {
        $allowed = array_filter(array_map('intval', $this->allowed_company_ids ?? []));

        return Company::query()
            ->when($allowed, fn ($q) => $q->whereIn('id', $allowed))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public function canSendLetterTo(?int $companyId): bool
    {
        return $companyId !== null && array_key_exists($companyId, $this->sendableCompanyOptions());
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Pengirim surat eksternal hanya boleh ke portal; user internal tidak ke portal.
        if ($panel->getId() === 'portal') {
            return (bool) $this->is_external && $this->is_active !== false;
        }

        return ! $this->is_external;
    }

    /**
     * Query Scopes
     * Menangani error: Call to undefined method User::active()
     */
    public function scopeActive(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Penerima notifikasi dokumen suatu perusahaan: kabid perusahaan itu + semua super_admin.
     * Kabid perusahaan lain tidak disertakan (judul dokumen tidak boleh bocor antar perusahaan).
     */
    public function scopeKabidOrAdminFor(\Illuminate\Database\Eloquent\Builder $query, ?int $companyId): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(fn ($q) => $q
            ->whereHas('roles', fn ($r) => $r->where('name', 'super_admin'))
            ->orWhere(fn ($k) => $k
                ->where('company_id', $companyId)
                ->whereHas('roles', fn ($r) => $r->where('name', 'kabid'))));
    }

    /**
     * Relations
     */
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

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function approvedDocuments(): HasMany
    {
        return $this->hasMany(Document::class, 'approver_id');
    }

    public function documentBookmarks(): HasMany
    {
        return $this->hasMany(DocumentBookmark::class);
    }

    public function readAcknowledgments(): HasMany
    {
        return $this->hasMany(DocumentReadAcknowledgment::class);
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(DocumentChangeRequest::class);
    }

    public function discussions(): HasMany
    {
        return $this->hasMany(DocumentDiscussion::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class);
    }

    /**
     * Helpers
     */
    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function isEmailVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /**
     * User biasa (pegawai/user) tanpa peran manajemen atau persetujuan surat.
     */
    public function isRegularUser(): bool
    {
        return ! $this->hasRole(['super_admin', 'direktur', 'kabid', 'Sekretaris', 'manager']);
    }

    /**
     * Role pembuat_surat: hanya boleh melihat nomor/judul/perihal surat yang ia buat sendiri.
     * Tetap berlaku walau user punya role lain, kecuali super_admin.
     */
    public function seesOnlyOwnLetterNumbers(): bool
    {
        return $this->hasRole(\App\Support\RoleAccess::PEMBUAT_SURAT_ROLE) && ! $this->hasRole('super_admin');
    }

    /** Sekretaris perusahaan tersebut: boleh memperbaiki & menghapus dokumen buatan user lain di sana. */
    public function isSecretaryOf(?int $companyId): bool
    {
        return $companyId !== null && (int) $this->company_id === $companyId && $this->hasRole('Sekretaris');
    }

    /** Judul, tujuan & deskripsi semua nomor dokumen hanya dibaca Sekretaris & super_admin. */
    public function readsAllLetterNumbers(): bool
    {
        return $this->hasRole(['super_admin', 'Sekretaris']);
    }

    /** Role yang mewakili jabatan: role jabatan didahulukan dari role dasar/tambahan. */
    public function mainRoleName(): ?string
    {
        $roles = $this->roles->pluck('name');

        return collect(['super_admin', 'direktur', 'kabid', 'Sekretaris', 'manager'])->first(fn (string $r) => $roles->contains($r))
            ?? $roles->first();
    }

    /** Nama role yang jelas jabatan & perusahaannya, mis. "Direktur RSUSM Banjarbaru". */
    public function roleLabel(string $role): string
    {
        $company = str_replace('RSU Syifa Medika', 'RSUSM', (string) $this->company?->name);
        // Nama departemen sudah berakhiran kota perusahaan; jangan ditulis dua kali.
        $department = preg_replace('/\s+(Banjarbaru|Barabai)$/', '', (string) $this->department?->name);

        $label = match ($role) {
            'super_admin' => 'Super Admin',
            'direktur' => "Direktur {$company}",
            'kabid' => "Kabid {$department} {$company}",
            'kepala_unit' => 'Kepala Unit/Ruangan',
            'pembuat_surat' => 'Pembuat Surat '.$this->unit?->name,
            default => ucwords(str_replace('_', ' ', $role)),
        };

        return trim((string) preg_replace('/\s+/', ' ', $label));
    }

    /**
     * Accessors
     */
    public function getOrganizationPathAttribute(): string
    {
        $path = [];
        if ($this->company) {
            $path[] = $this->company->name;
        }
        if ($this->department) {
            $path[] = $this->department->name;
        }
        if ($this->unit) {
            $path[] = $this->unit->name;
        }

        return implode(' → ', $path);
    }
}
