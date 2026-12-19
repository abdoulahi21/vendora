<?php

namespace App\Policies;

use App\Models\Store;
use App\Models\User;

class StorePolicy
{
    public function view(User $user, Store $store): bool
    {
        return $user->stores()->whereKey($store->getKey())->exists();
    }

    public function manage(User $user, Store $store): bool
    {
        return $user->stores()
            ->whereKey($store->getKey())
            ->wherePivotIn('role', [Store::ROLE_OWNER, Store::ROLE_MANAGER])
            ->exists();
    }
}
