<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.manage');
    }

    public function view(User $user, User $model): bool
    {
        return $user->id === $model->id || $user->can('users.manage');
    }

    public function update(User $user, User $model): bool
    {
        return $user->id === $model->id || $user->can('users.manage');
    }

    public function deactivate(User $user, User $model): bool
    {
        return $user->id !== $model->id && $user->can('users.manage');
    }
}
