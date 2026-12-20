<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $grace_period_ends_at
 * @property string|null $stripe_subscription_id
 */
#[Fillable(['store_id', 'subscription_plan_id', 'status', 'starts_at', 'ends_at', 'manual_payment_reference', 'notes', 'updated_by', 'stripe_subscription_id', 'grace_period_ends_at'])]
class StoreSubscription extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'grace_period_ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isUsableFor(Store $store): bool
    {
        $today = now($store->timezone)->toDateString();

        $statusAllowsAccess = in_array($this->status, ['trial', 'active'], true)
            || ($this->status === 'past_due'
                && $this->grace_period_ends_at?->isFuture() === true);

        return $statusAllowsAccess
            && ($this->starts_at === null || $this->starts_at->toDateString() <= $today)
            && ($this->ends_at === null || $this->ends_at->toDateString() >= $today);
    }
}
