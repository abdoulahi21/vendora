<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_use_store_scoped_net_values_after_returns_and_refunds(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $otherStore = Store::create(['name' => 'Autre boutique', 'slug' => 'autre-boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);

        $sale = $store->sales()->create([
            'created_by' => $user->id,
            'order_number' => '=2+2',
            'type' => 'sale',
            'status' => 'completed',
            'currency' => 'EUR',
            'subtotal' => 100,
            'total' => 100,
            'sold_at' => now(),
        ]);
        $sale->payments()->create([
            'store_id' => $store->id,
            'method' => 'cash',
            'amount' => 100,
        ]);
        $saleReturn = $sale->returns()->create([
            'store_id' => $store->id,
            'created_by' => $user->id,
            'return_number' => 'RET-REPORT-001',
            'restocked' => true,
            'total' => 25,
        ]);
        $sale->refunds()->create([
            'store_id' => $store->id,
            'sale_return_id' => $saleReturn->id,
            'created_by' => $user->id,
            'method' => 'cash',
            'amount' => 10,
        ]);
        $product = $store->products()->create(['name' => '=HYPERLINK("https://example.test")']);
        $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 10,
            'stock_quantity' => 2,
            'reorder_level' => 3,
            'is_default' => true,
        ]);
        $otherStore->sales()->create([
            'order_number' => 'PRIVATE-SALE',
            'type' => 'sale',
            'status' => 'completed',
            'currency' => 'EUR',
            'subtotal' => 999,
            'total' => 999,
            'sold_at' => now(),
        ]);
        $date = now()->toDateString();

        $reportResponse = $this->actingAs($user)
            ->get(route('stores.reports.index', [
                'store' => $store,
                'from' => $date,
                'to' => $date,
            ]));

        $reportResponse->assertOk();
        $reportResponse->assertInertia(fn (Assert $page) => $page
            ->component('stores/Reports')
            ->where('summary.transactions', 1)
            ->where('summary.net_sales', 75)
            ->where('summary.net_collected', 90)
            ->where('summary.outstanding', 0)
            ->where('summary.refund_due', 15)
            ->where('summary.inventory_value', 20)
            ->where('summary.low_stock', 1),
        );

        $csvResponse = $this->get(route('stores.reports.transactions.export', [
            'store' => $store,
            'from' => $date,
            'to' => $date,
        ]));

        $csvResponse->assertOk();
        $this->assertStringContainsString("'=2+2", $csvResponse->streamedContent());

        $inventoryResponse = $this->get(route('stores.reports.inventory.export', $store));
        $inventoryResponse->assertOk();
        $this->assertStringContainsString(
            "'=HYPERLINK",
            $inventoryResponse->streamedContent(),
        );
    }
}
