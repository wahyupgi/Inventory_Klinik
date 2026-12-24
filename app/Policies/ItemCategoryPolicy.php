<?php

namespace App\Policies;

use App\Models\ItemCategory;
use App\Models\User;

class ItemCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('categories.view');
    }

    public function create(User $user): bool
    {
        return $user->can('categories.manage');
    }

    public function update(User $user, ItemCategory $category): bool
    {
        return $user->can('categories.manage');
    }

    public function delete(User $user, ItemCategory $category): bool
    {
        return $user->can('categories.manage');
    }
}
