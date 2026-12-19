<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlatformSubscriptionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/Subscriptions', [
            'plans' => SubscriptionPlan::query()->orderBy('name')->get(),
            'stores' => Store::query()
                ->with('subscription.plan')
                ->withCount(['products', 'users'])
                ->orderBy('name')
                ->get(),
            'statuses' => [
                ['value' => 'trial', 'label' => 'Essai'],
                ['value' => 'active', 'label' => 'Actif'],
                ['value' => 'past_due', 'label' => 'Paiement en retard'],
                ['value' => 'paused', 'label' => 'Suspendu'],
                ['value' => 'cancelled', 'label' => 'Résilié'],
            ],
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:subscription_plans,name'],
            'description' => ['nullable', 'string', 'max:2000'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'period_unit' => ['required', Rule::in(['day', 'month'])],
            'period_count' => ['required', 'integer', 'between:1,120'],
            'product_limit' => ['nullable', 'integer', 'min:1'],
            'member_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['required', 'boolean'],
        ]);

        SubscriptionPlan::create($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Forfait créé.']);

        return back();
    }

    public function updatePlan(Request $request, int $plan): RedirectResponse
    {
        $subscriptionPlan = SubscriptionPlan::query()->findOrFail($plan);
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('subscription_plans', 'name')->ignore($subscriptionPlan->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'period_unit' => ['required', Rule::in(['day', 'month'])],
            'period_count' => ['required', 'integer', 'between:1,120'],
            'product_limit' => ['nullable', 'integer', 'min:1'],
            'member_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['required', 'boolean'],
        ]);

        $subscriptionPlan->update($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Forfait mis à jour.']);

        return back();
    }

    public function assignStoreSubscription(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'subscription_plan_id' => [
                'required',
                'integer',
                'exists:subscription_plans,id',
            ],
            'status' => ['required', Rule::in(['trial', 'active', 'past_due', 'paused', 'cancelled'])],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'manual_payment_reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $plan = SubscriptionPlan::query()->findOrFail((int) $validated['subscription_plan_id']);
        $existingPlanId = $store->subscription()->value('subscription_plan_id');

        if (! $plan->is_active && (int) $existingPlanId !== $plan->id) {
            throw ValidationException::withMessages([
                'subscription_plan_id' => 'Ce forfait est archivé et ne peut pas être attribué à une nouvelle boutique.',
            ]);
        }

        StoreSubscription::updateOrCreate(
            ['store_id' => $store->id],
            [
                ...$validated,
                'updated_by' => $request->user()?->id,
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Abonnement enregistré manuellement.']);

        return back();
    }
}
