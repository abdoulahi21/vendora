<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\StripeSubscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class StoreController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('Dashboard', [
            'can_manage_platform' => $user->can('manage-platform'),
            'stores' => $user->stores()
                ->select('stores.id', 'stores.name', 'stores.currency', 'stores.logo_path', 'stores.created_at')
                ->orderBy('stores.name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $selectedPlan = $user->selectedSubscriptionPlan;

        if ($selectedPlan
            && ! $user->stores()->exists()
            && ! $selectedPlan->isFree()
            && ! $user->hasPaidPlanAccess($selectedPlan)) {
            return to_route('subscription.checkout.show')
                ->withErrors(['stripe' => 'Confirmez le paiement du forfait avant de créer votre boutique.']);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['required', 'timezone'],
            'default_tax_rate' => ['required', 'numeric', 'between:0,100'],
            'prices_include_tax' => ['required', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $logo = $request->file('logo');

        $store = DB::transaction(function () use ($validated, $user, $logo): Store {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $isFirstStore = ! $lockedUser->stores()->exists();
            $plan = $isFirstStore ? $lockedUser->selectedSubscriptionPlan()->first() : null;

            if ($plan && ! $plan->isFree() && ! $lockedUser->hasPaidPlanAccess($plan)) {
                throw ValidationException::withMessages([
                    'subscription' => 'Le paiement du forfait doit être confirmé avant la création de la boutique.',
                ]);
            }

            $billing = $plan && ! $plan->isFree()
                ? $lockedUser->stripeSubscriptions()
                    ->where('subscription_plan_id', $plan->id)
                    ->whereHas('payment', fn ($query) => $query->where('status', 'paid'))
                    ->latest()
                    ->first()
                : null;

            $store = Store::create([
                ...array_diff_key($validated, ['logo' => true]),
                'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(8)),
            ]);

            $store->users()->attach($lockedUser, ['role' => Store::ROLE_OWNER]);

            if ($logo instanceof UploadedFile) {
                $path = $logo->store("stores/{$store->id}/logo", 'public');

                if (! is_string($path)) {
                    throw new RuntimeException('Le logo de la boutique n’a pas pu être enregistré.');
                }

                $store->update(['logo_path' => $path]);
            }

            if ($plan) {
                if ($billing) {
                    $startsAt = $billing->startsAtForTimezone($store->timezone);
                    $endsAt = $billing->endsAtForTimezone($store->timezone);
                    $status = $billing->storeStatus();
                } else {
                    $periodStart = CarbonImmutable::now($store->timezone)->startOfDay();
                    $periodEnd = match ($plan->period_unit) {
                        'day' => $periodStart->addDays($plan->period_count)->subDay(),
                        'month' => $periodStart->addMonthsNoOverflow($plan->period_count)->subDay(),
                        default => throw ValidationException::withMessages([
                            'subscription' => 'La durée du forfait sélectionné est invalide.',
                        ]),
                    };
                    $startsAt = $periodStart->toDateString();
                    $endsAt = $periodEnd->toDateString();
                    $status = $plan->isFree() ? 'trial' : 'active';
                }

                $store->subscription()->create([
                    'subscription_plan_id' => $plan->id,
                    'status' => $status,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'updated_by' => $lockedUser->id,
                    'stripe_subscription_id' => $billing?->stripe_subscription_id,
                    'grace_period_ends_at' => $billing?->grace_period_ends_at,
                ]);
            }

            return $store;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Boutique créée avec succès.']);

        return to_route('stores.show', $store);
    }

    public function show(Request $request, Store $store): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $today = now($store->timezone);

        return Inertia::render('Dashboard', [
            'stores' => [],
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'currency' => $store->currency,
                'prices_include_tax' => $store->prices_include_tax,
                'logo_url' => $store->logo_url,
                'can_manage' => $user->can('manage', $store),
            ],
            'can_manage_platform' => $user->can('manage-platform'),
            'stats' => [
                'products' => $store->products()->count(),
                'customers' => $store->customers()->count(),
                'sales' => $store->sales()->where('type', 'sale')->where('status', 'completed')->count(),
                'pendingOrders' => $store->sales()
                    ->where('type', 'order')
                    ->where('status', 'pending')
                    ->count(),
                'todayRevenue' => Payment::query()
                    ->where('store_id', $store->id)
                    ->whereBetween('paid_at', [
                        $today->copy()->startOfDay()->utc(),
                        $today->copy()->endOfDay()->utc(),
                    ])
                    ->sum('amount'),
            ],
        ]);
    }

    public function subscription(Request $request, Store $store): Response
    {
        /** @var StoreSubscription|null $subscription */
        $subscription = $store->subscription()->with('plan')->first();
        $billing = $subscription?->stripe_subscription_id
            ? StripeSubscription::query()
                ->where('stripe_subscription_id', $subscription->stripe_subscription_id)
                ->first()
            : null;

        return Inertia::render('stores/Subscription', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'subscription' => $subscription ? [
                'status' => $subscription->status,
                'starts_at' => $subscription->starts_at?->toDateString(),
                'ends_at' => $subscription->ends_at?->toDateString(),
                'manual_payment_reference' => $subscription->manual_payment_reference,
                'is_usable' => $subscription->isUsableFor($store),
                'cancel_at_period_end' => $billing !== null && $billing->cancel_at_period_end,
                'plan' => [
                    'name' => $subscription->plan->name,
                    'description' => $subscription->plan->description,
                    'monthly_price' => $subscription->plan->monthly_price,
                    'currency' => $subscription->plan->currency,
                    'product_limit' => $subscription->plan->product_limit,
                    'member_limit' => $subscription->plan->member_limit,
                ],
            ] : null,
            'can_manage_billing' => $billing
                && $billing->user_id === $request->user()?->id,
            'usage' => [
                'products' => $store->products()->count(),
                'members' => $store->users()->count(),
            ],
        ]);
    }

    public function settings(Store $store): Response
    {
        return Inertia::render('stores/Settings', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'business_name' => $store->business_name,
                'country_code' => $store->country_code,
                'ninea' => $store->ninea,
                'rccm' => $store->rccm,
                'address' => $store->address,
                'phone' => $store->phone,
                'email' => $store->email,
            ],
        ]);
    }

    public function updateFiscalProfile(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'business_name' => ['nullable', 'string', 'max:255'],
            'country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'ninea' => ['nullable', 'string', 'max:50'],
            'rccm' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $store->update($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profil de facturation mis à jour.']);

        return back();
    }

    public function updateLogo(Request $request, Store $store): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $logo = $request->file('logo');
        $path = $logo?->store("stores/{$store->id}/logo", 'public');

        if (! is_string($path)) {
            throw new RuntimeException('Le logo de la boutique n’a pas pu être enregistré.');
        }

        $oldPath = $store->logo_path;
        $store->update(['logo_path' => $path]);

        if ($oldPath && ! Storage::disk('public')->delete($oldPath)) {
            throw new RuntimeException('L’ancien logo de la boutique n’a pas pu être supprimé.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logo de la boutique mis à jour.']);

        return back();
    }

    public function destroyLogo(Store $store): RedirectResponse
    {
        $oldPath = $store->logo_path;
        $store->update(['logo_path' => null]);

        if ($oldPath && ! Storage::disk('public')->delete($oldPath)) {
            throw new RuntimeException('Le logo de la boutique n’a pas pu être supprimé.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logo de la boutique supprimé.']);

        return back();
    }
}
