<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

        $this->delete(route('platform.users.destroy', $user))
            ->assertForbidden();
    }

    public function test_admin_deletion_removes_owned_stores_files_and_credentials_but_keeps_other_stores(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['email' => 'admin@example.test']);
        config()->set('platform.admin_emails', ['admin@example.test']);

        $user = User::factory()->create(['email' => 'removed@example.test']);
        $remainingMember = User::factory()->create();
        $otherOwner = User::factory()->create();

        $ownedStore = Store::create([
            'name' => 'Boutique à supprimer',
            'slug' => 'boutique-a-supprimer',
            'logo_path' => 'stores/1/logo/logo.png',
        ]);
        $ownedStore->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $ownedStore->users()->attach($remainingMember, ['role' => Store::ROLE_STAFF]);
        $product = $ownedStore->products()->create([
            'name' => 'Produit à supprimer',
            'image_path' => "stores/{$ownedStore->id}/products/image.png",
        ]);

        $logoPath = "stores/{$ownedStore->id}/logo/logo.png";
        $imagePath = "stores/{$ownedStore->id}/products/image.png";
        $ownedStore->update(['logo_path' => $logoPath]);
        Storage::disk('public')->put($logoPath, 'logo');
        Storage::disk('public')->put($imagePath, 'image');

        $sharedStore = Store::create([
            'name' => 'Boutique partagée',
            'slug' => 'boutique-partagee',
        ]);
        $sharedStore->users()->attach($otherOwner, ['role' => Store::ROLE_OWNER]);
        $sharedStore->users()->attach($user, ['role' => Store::ROLE_STAFF]);

        DB::table('sessions')->insert([
            'id' => 'session-for-deleted-user',
            'user_id' => $user->id,
            'payload' => '',
            'last_activity' => time(),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => 'reset-token',
        ]);

        $this->actingAs($admin)
            ->delete(route('platform.users.destroy', $user))
            ->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('stores', ['id' => $ownedStore->id]);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseHas('users', ['id' => $remainingMember->id]);
        $this->assertDatabaseHas('stores', ['id' => $sharedStore->id]);
        $this->assertDatabaseMissing('store_user', [
            'store_id' => $sharedStore->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-for-deleted-user']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        Storage::disk('public')->assertMissing($logoPath);
        Storage::disk('public')->assertMissing($imagePath);
    }

    public function test_platform_admin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.test']);
        config()->set('platform.admin_emails', ['admin@example.test']);

        $this->actingAs($admin)
            ->delete(route('platform.users.destroy', $admin))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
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
                ->where('users.data.0.can_delete', true)
                ->where('users.data.0.stores.0.name', 'Atelier Soleil'),
            );
    }
}
