<?php

namespace App\Http\Controllers;

use App\Mail\StoreInvitationMail;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\User;
use App\Services\StoreEntitlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class StoreInvitationController extends Controller
{
    public function index(Store $store): Response
    {
        return Inertia::render('stores/Team', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'members' => DB::table('store_user')
                ->join('users', 'users.id', '=', 'store_user.user_id')
                ->where('store_user.store_id', $store->id)
                ->orderBy('users.name')
                ->get(['users.id', 'users.name', 'users.email', 'store_user.role'])
                ->map(fn (stdClass $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'role' => $member->role,
                ]),
            'invitations' => $store->invitations()
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->orderByDesc('created_at')
                ->get(['id', 'email', 'role', 'expires_at']),
        ]);
    }

    public function store(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in([Store::ROLE_MANAGER, Store::ROLE_STAFF])],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $email = Str::lower($validated['email']);

        if ($store->users()->whereRaw('LOWER(users.email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Cette personne est déjà membre de la boutique.',
            ]);
        }

        $token = Str::random(64);
        DB::transaction(function () use ($store, $email, $user, $validated, $token): void {
            $store->newQuery()
                ->whereKey($store->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            app(StoreEntitlements::class)->assertCanInviteMember($store, $email);

            $store->invitations()->updateOrCreate(
                ['email' => $email],
                [
                    'invited_by' => $user->id,
                    'role' => $validated['role'],
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => now()->addDays(7),
                    'accepted_at' => null,
                ],
            );
        });

        Mail::to($email)->send(new StoreInvitationMail(
            storeName: $store->name,
            roleLabel: $validated['role'] === Store::ROLE_MANAGER ? 'gestionnaire' : 'membre de l’équipe',
            acceptUrl: route('store-invitations.show', $token),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invitation envoyée.']);

        return to_route('stores.team.index', $store);
    }

    public function show(Request $request, string $token): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $invitation = $this->findPendingInvitation($token);
        $this->ensureRecipient($invitation, $user);

        return Inertia::render('stores/AcceptInvitation', [
            'invitation' => [
                'token' => $token,
                'storeName' => $invitation->store->name,
                'role' => $invitation->role,
                'email' => $invitation->email,
            ],
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $store = DB::transaction(function () use ($token, $user): Store {
            $pendingInvitation = $this->findPendingInvitation($token);
            $pendingInvitation->store->newQuery()
                ->whereKey($pendingInvitation->store_id)
                ->lockForUpdate()
                ->firstOrFail();

            $invitation = $this->findPendingInvitation($token, lock: true);
            $this->ensureRecipient($invitation, $user);
            app(StoreEntitlements::class)->assertCanAddMember($invitation->store);

            $invitation->store->users()->syncWithoutDetaching([
                $user->id => ['role' => $invitation->role],
            ]);
            $invitation->update(['accepted_at' => now()]);

            return $invitation->store;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vous avez rejoint la boutique.']);

        return to_route('stores.show', $store);
    }

    public function destroy(Store $store, int $invitation): RedirectResponse
    {
        $store->invitations()->whereKey($invitation)->firstOrFail()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invitation annulée.']);

        return to_route('stores.team.index', $store);
    }

    private function findPendingInvitation(string $token, bool $lock = false): StoreInvitation
    {
        $query = StoreInvitation::query()
            ->with('store')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now());

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function ensureRecipient(StoreInvitation $invitation, User $user): void
    {
        if (Str::lower($invitation->email) !== Str::lower($user->email)) {
            abort(403);
        }
    }
}
