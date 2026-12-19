<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_create_a_store_and_become_its_owner(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('stores.store'), [
            'name' => 'Ma boutique',
            'currency' => 'EUR',
            'timezone' => 'Europe/Paris',
            'default_tax_rate' => 20,
            'prices_include_tax' => true,
            'logo' => UploadedFile::fake()->image('boutique.png'),
        ]);

        $store = Store::query()->where('name', 'Ma boutique')->firstOrFail();

        $response->assertRedirect(route('stores.show', $store));
        $this->assertDatabaseHas('store_user', [
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => Store::ROLE_OWNER,
        ]);
        $this->assertSame('EUR', $store->currency);
        $this->assertSame('20.00', $store->default_tax_rate);
        $this->assertTrue($store->prices_include_tax);
        $this->assertNotNull($store->logo_path);
        Storage::disk('public')->assertExists($store->logo_path);
        $this->assertSame(
            Storage::disk('public')->url($store->logo_path),
            $store->logo_url,
        );
    }

    public function test_a_store_manager_can_replace_and_remove_the_store_logo(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $oldPath = UploadedFile::fake()->image('old.png')->store("stores/{$store->id}/logo", 'public');
        $store->update(['logo_path' => $oldPath]);

        $this->actingAs($user)
            ->post(route('stores.logo.update', $store), [
                'logo' => UploadedFile::fake()->image('new.png'),
            ])
            ->assertRedirect();

        $newPath = $store->fresh()->logo_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $this->actingAs($user)
            ->delete(route('stores.logo.destroy', $store))
            ->assertRedirect();

        $this->assertNull($store->fresh()->logo_path);
        Storage::disk('public')->assertMissing($newPath);
    }

    public function test_a_staff_member_cannot_change_a_store_logo(): void
    {
        $staff = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($staff, ['role' => Store::ROLE_STAFF]);

        $this->actingAs($staff)
            ->post(route('stores.logo.update', $store), [
                'logo' => UploadedFile::fake()->image('logo.png'),
            ])
            ->assertForbidden();

        $this->assertNull($store->fresh()->logo_path);
    }

    public function test_a_user_cannot_open_another_users_store(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $store = Store::create(['name' => 'Privée', 'slug' => 'privee']);
        $store->users()->attach($owner, ['role' => Store::ROLE_OWNER]);

        $this->actingAs($otherUser)
            ->get(route('stores.show', $store))
            ->assertForbidden();
    }

    public function test_a_staff_member_cannot_change_the_product_catalogue(): void
    {
        $staff = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($staff, ['role' => Store::ROLE_STAFF]);

        $this->actingAs($staff)
            ->post(route('stores.products.store', $store), [
                'name' => 'Produit',
                'unit' => 'unit',
                'price' => 10,
                'stock_quantity' => 2,
                'reorder_level' => 1,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('products', 0);
    }

    public function test_a_store_member_can_add_a_product_and_its_initial_stock_is_recorded(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);

        $this->actingAs($user)->post(route('stores.products.store', $store), [
            'name' => 'Chemise',
            'description' => 'Coton',
            'unit' => 'pièce',
            'tax_rate' => null,
            'image' => UploadedFile::fake()->image('chemise.png'),
            'variants' => [
                [
                    'name' => 'Taille S',
                    'sku' => 'SHIRT-S',
                    'price' => 25.5,
                    'stock_quantity' => 8,
                    'reorder_level' => 2,
                ],
                [
                    'name' => 'Taille M',
                    'sku' => 'SHIRT-M',
                    'price' => 25.5,
                    'stock_quantity' => 4,
                    'reorder_level' => 1,
                ],
            ],
        ])->assertRedirect(route('stores.products.index', $store));

        $product = Product::query()->where('store_id', $store->id)->firstOrFail();
        $variant = $product->variants()->where('name', 'Taille S')->firstOrFail();

        $this->assertSame('25.50', $variant->price);
        $this->assertSame('8.000', $variant->stock_quantity);
        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        $this->assertSame(
            Storage::disk('public')->url($product->image_path),
            $product->image_url,
        );
        $this->assertCount(2, $product->variants);
        $this->assertTrue($variant->is_default);
        $this->assertDatabaseHas('inventory_movements', [
            'store_id' => $store->id,
            'product_variant_id' => $variant->id,
            'type' => 'initial_stock',
            'quantity_change' => '8.000',
        ]);
    }

    public function test_a_store_manager_can_replace_and_remove_a_product_image(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $store->products()->create(['name' => 'Chemise']);
        $oldPath = UploadedFile::fake()->image('old.png')
            ->store("stores/{$store->id}/products/{$product->id}", 'public');
        $product->update(['image_path' => $oldPath]);

        $this->actingAs($user)
            ->post(route('stores.products.image.update', [$store, $product->id]), [
                'image' => UploadedFile::fake()->image('new.png'),
            ])
            ->assertRedirect();

        $newPath = $product->fresh()->image_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $this->actingAs($user)
            ->delete(route('stores.products.image.destroy', [$store, $product->id]))
            ->assertRedirect();

        $this->assertNull($product->fresh()->image_path);
        Storage::disk('public')->assertMissing($newPath);
    }

    public function test_a_store_manager_cannot_change_another_stores_product_image(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique A', 'slug' => 'boutique-a']);
        $otherStore = Store::create(['name' => 'Boutique B', 'slug' => 'boutique-b']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $otherStore->products()->create(['name' => 'Secret']);

        $this->actingAs($user)
            ->post(route('stores.products.image.update', [$store, $product->id]), [
                'image' => UploadedFile::fake()->image('secret.png'),
            ])
            ->assertNotFound();

        $this->assertNull($product->fresh()->image_path);
        Storage::disk('public')->assertDirectoryEmpty("stores/{$store->id}/products");
    }

    public function test_product_images_must_be_supported_and_no_larger_than_five_megabytes(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);

        foreach ([
            UploadedFile::fake()->create('document.txt', 10, 'text/plain'),
            UploadedFile::fake()->image('too-large.png')->size(5121),
        ] as $image) {
            $this->actingAs($user)
                ->post(route('stores.products.store', $store), [
                    'name' => 'Produit',
                    'unit' => 'pièce',
                    'image' => $image,
                    'variants' => [
                        [
                            'name' => 'Standard',
                            'price' => 10,
                            'stock_quantity' => 0,
                            'reorder_level' => 0,
                        ],
                    ],
                ])
                ->assertSessionHasErrors('image');
        }

        $this->assertDatabaseCount('products', 0);
    }

    public function test_stock_adjustments_are_logged_and_cannot_make_stock_negative(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $store->products()->create([
            'name' => 'Carnet',
            'unit' => 'pièce',
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'stock_quantity' => 5,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->patch(route('stores.variants.stock', [$store, $variant->id]), [
                'direction' => 'decrease',
                'quantity' => 2,
                'note' => 'Comptage',
            ])
            ->assertRedirect(route('stores.products.index', $store));

        $this->assertSame('3.000', $variant->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'adjustment',
            'quantity_change' => '-2.000',
        ]);

        $this->actingAs($user)
            ->from(route('stores.products.index', $store))
            ->patch(route('stores.variants.stock', [$store, $variant->id]), [
                'direction' => 'decrease',
                'quantity' => 4,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertSame('3.000', $variant->fresh()->stock_quantity);
    }

    public function test_stock_route_does_not_expose_a_variant_from_another_store(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique A', 'slug' => 'boutique-a']);
        $otherStore = Store::create(['name' => 'Boutique B', 'slug' => 'boutique-b']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $otherStore->products()->create(['name' => 'Secret']);
        $variant = $product->variants()->create([
            'store_id' => $otherStore->id,
            'name' => 'Standard',
            'stock_quantity' => 5,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->patch(route('stores.variants.stock', [$store, $variant->id]), [
                'direction' => 'increase',
                'quantity' => 1,
            ])
            ->assertNotFound();

        $this->assertSame('5.000', $variant->fresh()->stock_quantity);
    }
}
