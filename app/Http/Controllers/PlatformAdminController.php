<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['search'] ?? '');
        $adminEmails = $this->platformAdminEmails();
        $adminIds = $adminEmails === []
            ? []
            : User::query()
                ->whereIn(DB::raw('LOWER(email)'), $adminEmails)
                ->pluck('id')
                ->all();
        $adminCount = count($adminIds);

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
                'can_delete' => $user->id !== $actor->id
                    && (! in_array($user->id, $adminIds, true) || $adminCount > 1),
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

    public function destroyUser(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $adminEmails = $this->platformAdminEmails();

        $ownedStoreIds = DB::transaction(function () use ($actor, $user, $adminEmails): array {
            $adminIds = $adminEmails === []
                ? collect()
                : User::query()
                    ->whereIn(DB::raw('LOWER(email)'), $adminEmails)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id');

            $target = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($target->is($actor)) {
                throw ValidationException::withMessages([
                    'user' => 'Vous ne pouvez pas supprimer votre propre compte depuis cette page.',
                ]);
            }

            if (in_array($target->id, $adminIds->all(), true) && $adminIds->count() <= 1) {
                throw ValidationException::withMessages([
                    'user' => 'Impossible de supprimer le dernier administrateur de la plateforme.',
                ]);
            }

            $ownedStoreIds = $target->stores()
                ->wherePivot('role', Store::ROLE_OWNER)
                ->pluck('stores.id')
                ->all();

            if ($ownedStoreIds !== []) {
                Store::query()->whereKey($ownedStoreIds)->delete();
            }

            DB::table('sessions')->where('user_id', $target->id)->delete();
            DB::table('password_reset_tokens')->where('email', $target->email)->delete();
            $target->delete();

            return $ownedStoreIds;
        });

        $failedStoreIds = [];

        foreach ($ownedStoreIds as $storeId) {
            if (! Storage::disk('public')->deleteDirectory("stores/{$storeId}")) {
                $failedStoreIds[] = $storeId;
            }
        }

        if ($failedStoreIds !== []) {
            Log::warning('User was deleted but owned store files could not be removed.', [
                'user_id' => $user->id,
                'store_ids' => $failedStoreIds,
            ]);

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Le compte et ses boutiques ont été supprimés, mais certains fichiers n’ont pas pu être effacés.',
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => 'Le compte et ses boutiques ont été supprimés.',
            ]);
        }

        return back();
    }

    /**
     * @return list<string>
     */
    private function platformAdminEmails(): array
    {
        $emails = config('platform.admin_emails', []);

        if (! is_array($emails)) {
            return [];
        }

        return array_values(array_filter(
            array_map(
                static fn (mixed $email): string => is_string($email) ? Str::lower(trim($email)) : '',
                $emails,
            ),
            static fn (string $email): bool => $email !== '',
        ));
    }
}
