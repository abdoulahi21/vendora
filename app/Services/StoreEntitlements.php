<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreSubscription;
use Illuminate\Validation\ValidationException;

class StoreEntitlements
{
    public function assertCanOperate(Store $store): void
    {
        $subscription = $this->subscription($store);

        if ($subscription && ! $subscription->isUsableFor($store)) {
            throw ValidationException::withMessages([
                'subscription' => 'L’abonnement de cette boutique n’est pas actif. Contactez Vendora pour le renouveler.',
            ]);
        }
    }

    public function assertCanAddProduct(Store $store): void
    {
        $this->assertCanOperate($store);
        $limit = $this->subscription($store)?->plan->product_limit;

        if ($limit !== null && $store->products()->count() >= $limit) {
            throw ValidationException::withMessages([
                'name' => "La limite de {$limit} produits du forfait est atteinte.",
            ]);
        }
    }

    public function assertCanAddMember(Store $store): void
    {
        $this->assertCanOperate($store);
        $limit = $this->subscription($store)?->plan->member_limit;

        if ($limit !== null && $store->users()->count() >= $limit) {
            throw ValidationException::withMessages([
                'email' => "La limite de {$limit} membres du forfait est atteinte.",
            ]);
        }
    }

    public function assertCanInviteMember(Store $store, string $email): void
    {
        $this->assertCanOperate($store);
        $limit = $this->subscription($store)?->plan->member_limit;

        if ($limit === null) {
            return;
        }

        $memberCount = $store->users()->count();
        $pendingInvitationCount = $store->invitations()
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->where('email', '!=', $email)
            ->count();

        if ($memberCount + $pendingInvitationCount >= $limit) {
            throw ValidationException::withMessages([
                'email' => "La limite de {$limit} membres et invitations du forfait est atteinte.",
            ]);
        }
    }

    private function subscription(Store $store): ?StoreSubscription
    {
        return $store->subscription()->with('plan')->first();
    }
}
