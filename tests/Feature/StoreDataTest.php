<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_belong_to_multiple_stores_with_different_roles(): void
    {
        $user = User::factory()->create();
        $firstStore = Store::create(['name' => 'Boutique A', 'slug' => 'boutique-a']);
        $secondStore = Store::create(['name' => 'Boutique B', 'slug' => 'boutique-b']);

        $user->stores()->attach($firstStore, ['role' => Store::ROLE_OWNER]);
        $user->stores()->attach($secondStore, ['role' => Store::ROLE_STAFF]);

        $this->assertCount(2, $user->fresh()->stores);
        $this->assertSame(
            Store::ROLE_OWNER,
            $user->fresh()->stores->firstWhere('id', $firstStore->id)?->pivot->role,
        );
        $this->assertSame(
            Store::ROLE_STAFF,
            $user->fresh()->stores->firstWhere('id', $secondStore->id)?->pivot->role,
        );
    }

    public function test_products_cannot_use_categories_from_another_store(): void
    {
        $firstStore = Store::create(['name' => 'Boutique A', 'slug' => 'boutique-a']);
        $secondStore = Store::create(['name' => 'Boutique B', 'slug' => 'boutique-b']);
        $category = Category::create([
            'store_id' => $secondStore->id,
            'name' => 'Accessoires',
        ]);

        $this->expectException(QueryException::class);

        Product::create([
            'store_id' => $firstStore->id,
            'category_id' => $category->id,
            'name' => 'Produit hors boutique',
        ]);
    }
}
