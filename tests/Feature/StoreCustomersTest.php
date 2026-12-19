<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreCustomersTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_store_member_can_create_and_update_customer_details(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);

        $this->actingAs($user)->post(route('stores.customers.store', $store), [
            'name' => 'Camille Martin',
            'email' => 'camille@example.com',
            'phone' => '+33123456789',
            'notes' => 'Préfère être contactée par courriel.',
        ])->assertRedirect(route('stores.customers.index', $store));

        $customer = $store->customers()->firstOrFail();

        $this->actingAs($user)->patch(route('stores.customers.update', [$store, $customer]), [
            'name' => 'Camille M.',
            'email' => 'camille.m@example.com',
            'phone' => '+33123456789',
            'notes' => null,
        ])->assertRedirect(route('stores.customers.index', $store));

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'store_id' => $store->id,
            'name' => 'Camille M.',
            'email' => 'camille.m@example.com',
            'notes' => null,
        ]);
    }

    public function test_a_store_member_cannot_update_another_stores_customer(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique A', 'slug' => 'boutique-a']);
        $otherStore = Store::create(['name' => 'Boutique B', 'slug' => 'boutique-b']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $otherStore->customers()->create(['name' => 'Client privé']);

        $this->actingAs($user)
            ->patch(route('stores.customers.update', [$store, $customer]), [
                'name' => 'Modification interdite',
            ])
            ->assertNotFound();

        $this->assertSame('Client privé', $customer->fresh()->name);
    }
}
