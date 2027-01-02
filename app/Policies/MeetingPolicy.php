<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class MeetingPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Meeting');
    }

    public function view(AuthUser $authUser, Meeting $meeting): bool
    {
        return $authUser->can('View:Meeting');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Meeting');
    }

    /**
     * Hanya pembuat dan notulis rapat yang boleh mengedit, kecuali super_admin dan Sekretaris.
     * Kabid, direktur, peserta, dan rekan satu unit cukup melihat.
     */
    public function update(AuthUser $authUser, Meeting $meeting): bool
    {
        if (! $authUser->can('Update:Meeting')) {
            return false;
        }

        /** @var User $authUser */
        return $authUser->hasRole(['super_admin', 'Sekretaris'])
            || (int) $meeting->created_by === $authUser->id
            || (int) $meeting->notulis_id === $authUser->id;
    }

    public function delete(AuthUser $authUser, Meeting $meeting): bool
    {
        return $authUser->can('Delete:Meeting');
    }

    public function restore(AuthUser $authUser, Meeting $meeting): bool
    {
        return $authUser->can('Restore:Meeting');
    }

    public function forceDelete(AuthUser $authUser, Meeting $meeting): bool
    {
        return $authUser->can('ForceDelete:Meeting');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Meeting');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Meeting');
    }

    public function replicate(AuthUser $authUser, Meeting $meeting): bool
    {
        return $authUser->can('Replicate:Meeting');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Meeting');
    }
}
