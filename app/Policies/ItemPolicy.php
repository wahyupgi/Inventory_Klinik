<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;

class ItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('items.view');
    }

    public function view(User $user, Item $item): bool
    {
        return $user->can('items.view');
    }

    public function create(User $user): bool
    {
        return $user->can('items.create');
    }

    public function update(User $user, Item $item): bool
    {
        return $user->can('items.update');
    }

    public function deactivate(User $user, Item $item): bool
    {
        return $user->can('items.deactivate');
    }

    public function delete(User $user, Item $item): bool
    {
        return $user->can('items.deactivate');
    }

    public function forceDelete(User $user, Item $item): bool
    {
        return $user->can('items.force_delete');
    }
}
