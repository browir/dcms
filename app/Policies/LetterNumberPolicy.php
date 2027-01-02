<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LetterNumber;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

/**
 * Hak akses penomoran dokumen:
 * - Hanya user/role dengan permission ViewAny:LetterNumber yang dapat melihat menu dan daftar nomor.
 * - Hanya user/role dengan permission Create:LetterNumber yang dapat menerbitkan nomor dokumen baru.
 * - Pengaturan hak akses dikelola oleh Super Admin di menu Peran & Hak Akses (Shield).
 * - Nomor yang sudah terbit tidak bisa diubah atau dihapus.
 */
class LetterNumberPolicy
{
    use HandlesAuthorization;

    public function before(AuthUser $authUser, string $ability): ?bool
    {
        if (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin')) {
            // Evaluasi khusus delete agar nomor yang sudah dipakai dokumen tidak terhapus
            if ($ability === 'delete') {
                return null;
            }

            return true;
        }

        return null;
    }

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:LetterNumber');
    }

    public function view(AuthUser $authUser, LetterNumber $letterNumber): bool
    {
        /** @var \App\Models\User $authUser */
        if ($letterNumber->isMasked) {
            return false;
        }

        if ($authUser->seesOnlyOwnLetterNumbers() && $letterNumber->created_by !== $authUser->id) {
            return false;
        }

        return $authUser->can('View:LetterNumber') || $authUser->can('ViewAny:LetterNumber');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:LetterNumber')
            || $authUser->can('CreateManual:LetterNumber')
            || (method_exists($authUser, 'hasRole') && $authUser->hasRole('Sekretaris'));
    }

    public function update(AuthUser $authUser, LetterNumber $letterNumber): bool
    {
        return $this->updatePerihal($authUser, $letterNumber);
    }

    /** Tujuan surat (dulu Perihal, nama izinnya tetap supaya pengaturan role tidak hilang). */
    public function updatePerihal(AuthUser $authUser, LetterNumber $letterNumber): bool
    {
        if (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin')) {
            return true;
        }

        if ($letterNumber->isMasked) {
            return false;
        }

        return $authUser->can('edit_letter_perihal') || $this->updateJudul($authUser, $letterNumber);
    }

    /** Judul surat terbit: hanya super_admin dan Sekretaris perusahaan penerbitnya. */
    public function updateJudul(AuthUser $authUser, LetterNumber $letterNumber): bool
    {
        /** @var \App\Models\User $authUser */
        return $authUser->hasRole('super_admin') || $authUser->isSecretaryOf($letterNumber->company_id);
    }

    public function delete(AuthUser $authUser, LetterNumber $letterNumber): bool
    {
        if ($letterNumber->isMasked) {
            return false;
        }

        // Nomor yang sudah diisi ke dokumen atau kegiatan rapat tidak boleh dihapus
        if ($letterNumber->document !== null || $letterNumber->agenda !== null) {
            return false;
        }

        return $authUser->can('Delete:LetterNumber')
            || (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin'));
    }
}
