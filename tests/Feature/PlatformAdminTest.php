<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_platform_admins_can_open_platform_dashboard_and_user_directory(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('platform.dashboard'))
            ->assertForbidden();

        $this->get(route('platform.users.index'))
            ->assertForbidden();
    }

    public function test_database_seeder_creates_the_configured_platform_admin_idempotently(): void
    {
        config()->set('platform.admin_emails', ['admin@example.test']);
        config()->set('platform.admin_seed_name', 'Admin plateforme');
        config()->set('platform.admin_seed_password', 'test-admin-password');

        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $passwordHash = $admin->password;

        $this->assertSame('Admin plateforme', $admin->name);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('test-admin-password', $admin->password));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-platform'));

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::query()->where('email', 'admin@example.test')->count());
        $this->assertSame($passwordHash, $admin->fresh()->password);
    }

    public function test_platform_dashboard_shows_store_user_and_subscription_indicators(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.test']);
        config()->set('platform.admin_emails', ['admin@example.test']);

        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $store = Store::create(['name' => 'Boutique Dakar', 'slug' => 'boutique-dakar']);
        $store->users()->attach($owner, ['role' => Store::ROLE_OWNER]);

        $plan = SubscriptionPlan::create([
            'name' => 'Essentiel admin',
            'monthly_price' => 5000,
            'currency' => 'XOF',
            'period_unit' => 'month',
            'period_count' => 1,
            'product_limit' => 20,
            'member_limit' => 5,
            'is_active' => true,
        ]);
        $store->subscription()->create([
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => today()->subDay()->toDateString(),
            'ends_at' => today()->addDays(30)->toDateString(),
        ]);
        $store->sales()->create([
            'order_number' => 'SALE-PLATFORM-001',
            'type' => 'sale',
            'status' => 'completed',
            'currency' => 'XOF',
            'subtotal' => 1000,
            'tax_total' => 0,
            'total' => 1000,
            'sold_at' => now(),
        ]);
        $store->sales()->create([
            'order_number' => 'ORDER-PLATFORM-001',
            'type' => 'order',
            'status' => 'pending',
            'currency' => 'XOF',
            'subtotal' => 2000,
            'tax_total' => 0,
            'total' => 2000,
            'sold_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('platform.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('platform/Dashboard')
                ->where('stats.stores', 1)
                ->where('stats.users', 2)
                ->where('stats.active_subscriptions', 1)
                ->where('stats.unassigned_stores', 0)
                ->where('stats.completed_sales', 1)
                ->where('stats.pending_orders', 1)
                ->where('stores.0.name', 'Boutique Dakar')
                ->where('stores.0.plan_name', 'Essentiel admin')
                ->where('users.0.email', 'owner@example.test'),
            );
    }

    public function test_admin_can_search_users_and_see_their_store_memberships(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.test']);
        config()->set('platform.admin_emails', ['admin@example.test']);

        $user = User::factory()->create([
            'name' => 'Aminata Fall',
            'email' => 'aminata@example.test',
        ]);
        $store = Store::create(['name' => 'Atelier Soleil', 'slug' => 'atelier-soleil']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        User::factory()->create([
            'name' => 'Autre compte',
            'email' => 'autre@example.test',
        ]);

        $this->actingAs($admin)
            ->get(route('platform.users.index', ['search' => 'aminata@example.test']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('platform/Users')
                ->where('filters.search', 'aminata@example.test')
                ->where('users.total', 1)
                ->where('users.data.0.email', 'aminata@example.test')
                ->where('users.data.0.stores.0.name', 'Atelier Soleil'),
            );
    }
}
