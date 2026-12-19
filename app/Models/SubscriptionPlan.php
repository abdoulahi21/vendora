<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'monthly_price', 'currency', 'period_unit', 'period_count', 'product_limit', 'member_limit', 'is_active'])]
class SubscriptionPlan extends Model
{
    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'period_count' => 'integer',
            'product_limit' => 'integer',
            'member_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function isFree(): bool
    {
        return (float) $this->monthly_price === 0.0;
    }

    /** @return HasMany<StoreSubscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(StoreSubscription::class);
    }
}
