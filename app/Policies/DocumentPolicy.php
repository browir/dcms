<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class DocumentPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Document');
    }

    public function view(AuthUser $authUser, Document $document): bool
    {
        if ($document->isMasked || ! $authUser->can('View:Document')) {
            return false;
        }

        /** @var User $authUser */
        if ($document->reviewer_id === $authUser->id) {
            return true;
        }

        if ($authUser->isRegularUser()) {
            return $document->user_id === $authUser->id;
        }

        return true;
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Document');
    }

    /**
     * Dokumen yang sudah tersimpan hanya boleh diedit Sekretaris (perusahaannya sendiri) dan
     * super_admin; pembuatnya sendiri pun tidak. ACC/Tolak tidak lewat sini, lihat review().
     */
    public function update(AuthUser $authUser, Document $document): bool
    {
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        /** @var User $authUser */
        return ! $document->isMasked
            && ($authUser->isSecretaryOf($document->company_id)
                || ($authUser->hasRole('Sekretaris')
                    && $authUser->can('Update:Document')
                    && $document->user_id === $authUser->id));
    }

    /**
     * Apakah user bisa mereview (approve/reject) dokumen.
     * Digunakan oleh Filament Action di Reviewer Panel.
     */
    public function review(AuthUser $authUser, Document $document): bool
    {
        /** @var User $authUser */

        // Peninjau manual yang ditunjuk bisa review dokumen yang sedang menunggu
        if ($document->reviewer_id === $authUser->id && in_array($document->status, [Document::STATUS_PENDING_KABID, Document::STATUS_PENDING_DIREKTUR])) {
            return true;
        }

        // Kabid: review dokumen di departemennya yang sedang menunggu ACC Kabid
        if ($authUser->hasRole('kabid') && $document->status === Document::STATUS_PENDING_KABID) {
            if ($authUser->department_id) {
                return $document->department_id === $authUser->department_id;
            }

            return $document->company_id === $authUser->company_id;
        }

        // Direktur: review dokumen yang di-ACC Kabid atau yang menunggu persetujuan Direktur
        if ($authUser->hasRole('direktur') && in_array($document->status, [Document::STATUS_PENDING_KABID, Document::STATUS_PENDING_DIREKTUR])) {
            return $document->company_id === $authUser->company_id;
        }

        // Super admin bisa review semua
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return false;
    }

    /** Sekretaris boleh menghapus (ke Recycle Bin) semua dokumen perusahaannya, termasuk buatan user lain. */
    public function delete(AuthUser $authUser, Document $document): bool
    {
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        /** @var User $authUser */
        return ! $document->isMasked
            && ($authUser->isSecretaryOf($document->company_id) || $authUser->can('Delete:Document'));
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        // Tiap dokumen tetap dicek lewat delete() (authorizeIndividualRecords).
        if ($authUser->hasRole(['super_admin', 'Sekretaris'])) {
            return true;
        }

        return $authUser->can('Delete:Document') || $authUser->can('DeleteAny:Document');
    }

    public function restore(AuthUser $authUser, Document $document): bool
    {
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return ! $document->isMasked && $authUser->can('Restore:Document');
    }

    public function forceDelete(AuthUser $authUser, Document $document): bool
    {
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return ! $document->isMasked && $authUser->can('ForceDelete:Document');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $authUser->can('ForceDeleteAny:Document');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $authUser->can('RestoreAny:Document');
    }

    public function replicate(AuthUser $authUser, Document $document): bool
    {
        return $authUser->can('Replicate:Document');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Document');
    }

    public function viewOwnCompany(AuthUser $authUser): bool
    {
        return $authUser->can('view_own_company_data');
    }

    public function viewAllCompanies(AuthUser $authUser): bool
    {
        return $authUser->can('view_all_companies_data');
    }
}
