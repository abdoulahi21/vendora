<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $google_id
 * @property string|null $apple_id
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'selected_subscription_plan_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Store, $this> */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function selectedSubscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'selected_subscription_plan_id');
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /** @return HasMany<StripeSubscription, $this> */
    public function stripeSubscriptions(): HasMany
    {
        return $this->hasMany(StripeSubscription::class);
    }

    /** @return HasOne<StripeSubscription, $this> */
    public function latestStripeSubscription(): HasOne
    {
        return $this->hasOne(StripeSubscription::class)->latestOfMany();
    }

    public function hasPaidPlanAccess(SubscriptionPlan $plan): bool
    {
        if ($this->subscriptionPayments()
            ->where('subscription_plan_id', $plan->id)
            ->where('status', 'paid')
            ->where('checkout_mode', 'payment')
            ->exists()) {
            return true;
        }

        $billing = $this->stripeSubscriptions()
            ->where('subscription_plan_id', $plan->id)
            ->whereHas('payment', fn ($query) => $query->where('status', 'paid'))
            ->latest()
            ->first();

        return $billing?->isCurrent() ?? false;
    }

    public function hasBlockingStripeSubscription(): bool
    {
        $billing = $this->latestStripeSubscription()->first();

        return $billing?->blocksNewCheckout() ?? false;
    }
}
