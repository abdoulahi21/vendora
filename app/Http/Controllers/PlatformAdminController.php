<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlatformAdminController extends Controller
{
    public function index(): Response
    {
        $today = today()->toDateString();

        $activeSubscriptions = StoreSubscription::query()
            ->whereIn('status', ['trial', 'active'])
            ->where(fn (Builder $query) => $query
                ->whereNull('starts_at')
                ->orWhereDate('starts_at', '<=', $today))
            ->where(fn (Builder $query) => $query
                ->whereNull('ends_at')
                ->orWhereDate('ends_at', '>=', $today))
            ->count();

        $stores = Store::query()
            ->select(['id', 'name', 'currency', 'created_at'])
            ->withCount(['users', 'products'])
            ->with('subscription.plan:id,name')
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Store $store): array => [
                'id' => $store->id,
                'name' => $store->name,
                'currency' => $store->currency,
                'users_count' => $store->users_count,
                'products_count' => $store->products_count,
                'plan_name' => $store->subscription?->plan->name,
                'subscription_status' => $store->subscription?->status,
                'created_at' => $store->created_at?->toDateString(),
            ]);

        $users = User::query()
            ->select(['id', 'name', 'email', 'email_verified_at', 'created_at'])
            ->withCount('stores')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'stores_count' => $user->stores_count,
                'is_verified' => $user->email_verified_at !== null,
                'created_at' => $user->created_at?->toDateString(),
            ]);

        return Inertia::render('platform/Dashboard', [
            'stats' => [
                'stores' => Store::query()->count(),
                'users' => User::query()->count(),
                'active_subscriptions' => $activeSubscriptions,
                'unassigned_stores' => Store::query()->doesntHave('subscription')->count(),
                'completed_sales' => Sale::query()->where('type', 'sale')->where('status', 'completed')->count(),
                'pending_orders' => Sale::query()->where('type', 'order')->where('status', 'pending')->count(),
            ],
            'stores' => $stores,
            'users' => $users,
        ]);
    }

    public function users(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['search'] ?? '');

        $users = User::query()
            ->select(['id', 'name', 'email', 'email_verified_at', 'created_at'])
            ->withCount('stores')
            ->with('stores:id,name')
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"),
            ))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_verified' => $user->email_verified_at !== null,
                'created_at' => $user->created_at?->toDateString(),
                'stores' => $user->stores->map(fn (Store $store): array => [
                    'id' => $store->id,
                    'name' => $store->name,
                ]),
            ]);

        return Inertia::render('platform/Users', [
            'users' => $users,
            'filters' => ['search' => $search],
        ]);
    }
}
