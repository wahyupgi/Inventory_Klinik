<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warehouse;

class WarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('warehouses.view');
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $user->can('warehouses.manage');
    }

    public function manageLocations(User $user): bool
    {
        return $user->can('warehouses.manage');
    }
}
