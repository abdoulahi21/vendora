<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_platform_admins_can_open_subscription_management(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('platform.subscriptions.index'))
            ->assertForbidden();

        config()->set('platform.admin_emails', [$user->email]);

        $this->get(route('platform.subscriptions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('platform/Subscriptions')
                ->has('plans')
                ->has('stores'),
            );

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_manage_platform', true),
            );

        $this->post(route('platform.subscription-plans.store'), [
            'name' => 'Découverte',
            'description' => 'Forfait de démarrage',
            'monthly_price' => 0,
            'currency' => 'XOF',
            'period_unit' => 'month',
            'period_count' => 1,
            'product_limit' => 5,
            'member_limit' => 2,
            'is_active' => true,
        ])->assertRedirect();

        $plan = SubscriptionPlan::query()->where('name', 'Découverte')->firstOrFail();
        $this->patch(route('platform.subscription-plans.update', $plan), [
            'name' => 'Essentiel',
            'description' => 'Forfait mis à jour',
            'monthly_price' => 5000,
            'currency' => 'XOF',
            'period_unit' => 'month',
            'period_count' => 1,
            'product_limit' => null,
            'member_limit' => 4,
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $plan->id,
            'name' => 'Essentiel',
            'monthly_price' => '5000.00',
            'member_limit' => 4,
        ]);
    }

    public function test_platform_admin_can_manually_assign_a_plan_and_dates_are_validated(): void
    {
        $admin = User::factory()->create();
        config()->set('platform.admin_emails', [$admin->email]);

        $owner = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($owner, ['role' => Store::ROLE_OWNER]);
        $plan = SubscriptionPlan::create([
            'name' => 'Essentiel',
            'monthly_price' => 5000,
            'currency' => 'XOF',
            'product_limit' => 10,
            'member_limit' => 3,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('platform.subscriptions.index'))
            ->patch(route('platform.stores.subscription.update', $store), [
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => today()->addDay()->toDateString(),
                'ends_at' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('ends_at');

        $this->patch(route('platform.stores.subscription.update', $store), [
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => today()->subDay()->toDateString(),
            'ends_at' => today()->addDays(30)->toDateString(),
            'manual_payment_reference' => 'RECU-001',
            'notes' => 'Paiement vérifié manuellement',
        ])->assertRedirect();

        $this->assertDatabaseHas('store_subscriptions', [
            'store_id' => $store->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'manual_payment_reference' => 'RECU-001',
            'updated_by' => $admin->id,
        ]);

        $this->actingAs($owner)
            ->get(route('stores.subscription.show', $store))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/Subscription')
                ->where('subscription.plan.name', 'Essentiel')
                ->where('subscription.manual_payment_reference', 'RECU-001')
                ->where('subscription.is_usable', true),
            );
    }

    public function test_product_creation_is_blocked_when_the_plan_limit_is_reached(): void
    {
        $owner = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($owner, ['role' => Store::ROLE_OWNER]);
        $plan = SubscriptionPlan::create([
            'name' => 'Découverte',
            'monthly_price' => 0,
            'currency' => 'XOF',
            'product_limit' => 1,
            'member_limit' => null,
            'is_active' => true,
        ]);
        $store->subscription()->create([
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
        ]);
        $store->products()->create(['name' => 'Produit existant']);

        $this->actingAs($owner)
            ->from(route('stores.products.index', $store))
            ->post(route('stores.products.store', $store), [
                'name' => 'Nouveau produit',
                'unit' => 'unité',
                'variants' => [
                    [
                        'name' => 'Standard',
                        'price' => 100,
                        'stock_quantity' => 5,
                        'reorder_level' => 0,
                    ],
                ],
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('products', 1);

        $store->subscription()->update(['status' => 'past_due']);

        $this->from(route('stores.products.index', $store))
            ->post(route('stores.products.store', $store), [
                'name' => 'Produit bloqué',
                'unit' => 'unité',
                'variants' => [
                    [
                        'name' => 'Standard',
                        'price' => 100,
                        'stock_quantity' => 5,
                        'reorder_level' => 0,
                    ],
                ],
            ])
            ->assertSessionHasErrors('subscription');

        $this->assertDatabaseCount('products', 1);
    }

    public function test_pending_invitations_reserve_member_quota_and_expired_subscriptions_block_acceptance(): void
    {
        Mail::fake();

        $owner = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($owner, ['role' => Store::ROLE_OWNER]);
        $plan = SubscriptionPlan::create([
            'name' => 'Équipe',
            'monthly_price' => 0,
            'currency' => 'XOF',
            'product_limit' => null,
            'member_limit' => 2,
            'is_active' => true,
        ]);
        $store->subscription()->create([
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $store->invitations()->create([
            'invited_by' => $owner->id,
            'email' => 'pending@example.test',
            'role' => Store::ROLE_STAFF,
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(3),
        ]);

        $this->actingAs($owner)
            ->from(route('stores.team.index', $store))
            ->post(route('stores.invitations.store', $store), [
                'email' => 'another@example.test',
                'role' => Store::ROLE_STAFF,
            ])
            ->assertSessionHasErrors('email');

        Mail::assertNothingSent();

        $invitee = User::factory()->create();
        $token = Str::random(64);
        $invitation = $store->invitations()->create([
            'invited_by' => $owner->id,
            'email' => $invitee->email,
            'role' => Store::ROLE_STAFF,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(3),
        ]);
        $store->subscription()->update([
            'ends_at' => today()->subDay()->toDateString(),
        ]);

        $this->actingAs($invitee)
            ->from(route('store-invitations.show', $token))
            ->post(route('store-invitations.accept', $token))
            ->assertSessionHasErrors('subscription');

        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseMissing('store_user', [
            'store_id' => $store->id,
            'user_id' => $invitee->id,
        ]);
    }
}
