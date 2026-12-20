<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $subscription_plan_id
 * @property int $subscription_payment_id
 * @property string $stripe_customer_id
 * @property string $stripe_subscription_id
 * @property string $status
 * @property Carbon $current_period_start
 * @property Carbon $current_period_end
 * @property Carbon|null $grace_period_ends_at
 * @property bool $cancel_at_period_end
 * @property Carbon|null $cancelled_at
 */
#[Fillable([
    'user_id',
    'subscription_plan_id',
    'subscription_payment_id',
    'stripe_customer_id',
    'stripe_subscription_id',
    'status',
    'current_period_start',
    'current_period_end',
    'grace_period_ends_at',
    'cancel_at_period_end',
    'cancelled_at',
])]
class StripeSubscription extends Model
{
    protected function casts(): array
    {
        return [
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_period_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    /** @return BelongsTo<SubscriptionPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'subscription_payment_id');
    }

    public function isCurrent(): bool
    {
        if (in_array($this->status, ['active', 'trialing'], true)
            || ($this->status === 'canceled' && $this->current_period_end->isFuture())) {
            return $this->current_period_end->isFuture();
        }

        return in_array($this->status, ['past_due', 'unpaid', 'canceled'], true)
            && $this->grace_period_ends_at?->isFuture() === true;
    }

    public function blocksNewCheckout(): bool
    {
        return in_array($this->status, ['active', 'trialing', 'past_due', 'incomplete', 'unpaid', 'paused'], true)
            || $this->current_period_end->isFuture()
            || $this->grace_period_ends_at?->isFuture() === true;
    }

    public function storeStatus(): string
    {
        if (in_array($this->status, ['active', 'trialing'], true)
            || ($this->status === 'canceled' && $this->current_period_end->isFuture())) {
            return 'active';
        }

        if (in_array($this->status, ['past_due', 'unpaid'], true)
            || ($this->status === 'canceled' && $this->grace_period_ends_at?->isFuture() === true)) {
            return 'past_due';
        }

        return $this->status === 'canceled' ? 'cancelled' : 'paused';
    }

    public function startsAtForTimezone(string $timezone): string
    {
        return CarbonImmutable::instance($this->current_period_start)
            ->setTimezone($timezone)
            ->toDateString();
    }

    public function endsAtForTimezone(string $timezone): string
    {
        $periodEnd = $this->storeStatus() === 'past_due' && $this->grace_period_ends_at?->isFuture()
            ? $this->grace_period_ends_at
            : $this->current_period_end;

        return CarbonImmutable::instance($periodEnd)
            ->setTimezone($timezone)
            ->subSecond()
            ->toDateString();
    }
}
