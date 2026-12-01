<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isManagement();
    }

    public function create(User $actor): bool
    {
        return $actor->isManagement();
    }

    public function assignRole(User $actor, UserRole $targetRole): bool
    {
        if ($targetRole === UserRole::Admin) {
            return $actor->isAdmin();
        }

        return $actor->isManagement();
    }

    public function update(User $actor, User $target): bool
    {
        if ($target->isAdmin() && ! $actor->isAdmin()) {
            return false;
        }

        return $actor->isManagement();
    }

    public function delete(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }

        if ($target->isAdmin() && ! $actor->isAdmin()) {
            return false;
        }

        return $actor->isManagement();
    }
}
