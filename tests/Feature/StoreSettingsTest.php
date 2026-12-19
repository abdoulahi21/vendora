<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_store_manager_can_update_the_fiscal_profile_used_on_invoices(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);

        $this->actingAs($user)
            ->patch(route('stores.settings.update', $store), [
                'business_name' => 'Maison Vendora SARL',
                'country_code' => 'SN',
                'ninea' => '123456789',
                'rccm' => 'SN-DKR-2026-B-123',
                'address' => 'Dakar, Sénégal',
                'phone' => '+221 77 000 00 00',
                'email' => 'contact@example.test',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'business_name' => 'Maison Vendora SARL',
            'country_code' => 'SN',
            'ninea' => '123456789',
            'rccm' => 'SN-DKR-2026-B-123',
        ]);

        $sale = $store->sales()->create([
            'order_number' => 'SALE-SETTING-001',
            'type' => 'sale',
            'status' => 'completed',
            'currency' => 'EUR',
            'subtotal' => 0,
            'total' => 0,
            'sold_at' => now(),
        ]);

        $this->get(route('stores.sales.show', [$store, $sale->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/SaleDetails')
                ->where('store.ninea', '123456789')
                ->where('store.country_code', 'SN'),
            );
    }

    public function test_fiscal_profile_fields_are_validated(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);

        $this->actingAs($user)
            ->from(route('stores.settings.edit', $store))
            ->patch(route('stores.settings.update', $store), [
                'country_code' => 'SEN',
                'email' => 'not-an-email',
            ])
            ->assertSessionHasErrors(['country_code', 'email']);
    }
}
