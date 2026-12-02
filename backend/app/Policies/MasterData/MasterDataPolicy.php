<?php

namespace App\Policies\MasterData;

use App\Models\User;

class MasterDataPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(?User $user): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_READ) ?? false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(?User $user, mixed $model = null): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_READ) ?? false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(?User $user): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(?User $user, mixed $model = null): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(?User $user, mixed $model = null): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(?User $user, mixed $model = null): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(?User $user, mixed $model = null): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    /**
     * Determine whether the user can access dropdown/options lookups.
     */
    public function viewOptions(?User $user): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_OPTIONS) ?? false;
    }

    /**
     * Determine whether the user can change active/visibility status.
     */
    public function updateStatus(?User $user, mixed $model = null): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_STATUS) ?? false;
    }

    /**
     * Determine whether the user can export Master Data.
     */
    public function export(?User $user): bool
    {
        return $user?->hasPermission(User::PERMISSION_MASTER_DATA_EXPORT) ?? false;
    }
}
