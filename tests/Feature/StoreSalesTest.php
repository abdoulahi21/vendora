<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreSalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_partial_sale_return_restocks_items_and_records_a_manual_refund(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $store->products()->create(['name' => 'Lampe']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 10,
            'stock_quantity' => 3,
            'is_default' => true,
        ]);
        $sale = $store->sales()->create([
            'created_by' => $user->id,
            'order_number' => 'SALE-RETURN-001',
            'type' => 'sale',
            'status' => 'completed',
            'currency' => 'EUR',
            'subtotal' => 20,
            'tax_total' => 4,
            'total' => 24,
            'sold_at' => now(),
        ]);
        $saleItem = $sale->items()->create([
            'store_id' => $store->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Lampe',
            'variant_name' => 'Standard',
            'quantity' => 2,
            'unit_price' => 10,
            'tax_rate' => 20,
            'line_total' => 24,
        ]);
        $sale->payments()->create([
            'store_id' => $store->id,
            'method' => 'card',
            'amount' => 24,
        ]);

        $this->actingAs($user)
            ->post(route('stores.sales.returns.store', [$store, $sale->id]), [
                'items' => [
                    ['sale_item_id' => $saleItem->id, 'quantity' => 1],
                ],
                'reason' => 'Article défectueux',
                'restocked' => true,
                'refund_amount' => 5,
                'refund_method' => 'cash',
            ])
            ->assertRedirect();

        $this->assertSame('4.000', $variant->fresh()->stock_quantity);
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertDatabaseHas('sale_returns', [
            'sale_id' => $sale->id,
            'total' => '12.00',
            'restocked' => true,
        ]);
        $this->assertDatabaseHas('refunds', [
            'sale_id' => $sale->id,
            'method' => 'cash',
            'amount' => '5.00',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'return',
            'quantity_change' => '1.000',
        ]);

        $saleReturn = $sale->returns()->firstOrFail();
        $this->post(route('stores.returns.refunds.store', [
            $store,
            'sales',
            $sale->id,
            $saleReturn->id,
        ]), [
            'amount' => 7,
            'method' => 'cash',
        ])->assertRedirect();

        $this->assertSame(12.0, (float) $sale->refunds()->sum('amount'));
        $this->get(route('stores.sales.show', [$store, $sale->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('transaction.returned_amount', static fn (mixed $amount): bool => is_numeric($amount) && (float) $amount === 12.0)
                ->where('transaction.refunded_amount', static fn (mixed $amount): bool => is_numeric($amount) && (float) $amount === 12.0)
                ->where('transaction.items.0.returned_quantity', static fn (mixed $quantity): bool => is_numeric($quantity) && (float) $quantity === 1.0)
                ->has('transaction.returns.0.refunds', 2),
            );

        $this->from(route('stores.sales.show', [$store, $sale->id]))
            ->post(route('stores.returns.refunds.store', [
                $store,
                'sales',
                $sale->id,
                $saleReturn->id,
            ]), [
                'amount' => 0.01,
                'method' => 'cash',
            ])
            ->assertSessionHasErrors('amount');

        $this->from(route('stores.sales.show', [$store, $sale->id]))
            ->post(route('stores.sales.returns.store', [$store, $sale->id]), [
                'items' => [
                    ['sale_item_id' => $saleItem->id, 'quantity' => 2],
                ],
                'restocked' => true,
                'refund_amount' => 0,
            ])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertSame('4.000', $variant->fresh()->stock_quantity);
    }

    public function test_fully_returning_a_pending_order_cancels_it_and_restores_reserved_stock(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $store->customers()->create(['name' => 'Amira']);
        $product = $store->products()->create(['name' => 'Vase']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 10,
            'stock_quantity' => 3,
            'is_default' => true,
        ]);
        $order = $store->sales()->create([
            'customer_id' => $customer->id,
            'created_by' => $user->id,
            'order_number' => 'ORDER-RETURN-001',
            'type' => 'order',
            'status' => 'pending',
            'currency' => 'EUR',
            'subtotal' => 20,
            'tax_total' => 4,
            'total' => 24,
            'sold_at' => now(),
        ]);
        $orderItem = $order->items()->create([
            'store_id' => $store->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Vase',
            'variant_name' => 'Standard',
            'quantity' => 2,
            'unit_price' => 10,
            'tax_rate' => 20,
            'line_total' => 24,
        ]);
        $order->payments()->create([
            'store_id' => $store->id,
            'method' => 'cash',
            'amount' => 10,
        ]);

        $this->actingAs($user)
            ->post(route('stores.orders.returns.store', [$store, $order->id]), [
                'items' => [
                    ['sale_item_id' => $orderItem->id, 'quantity' => 2],
                ],
                'restocked' => true,
                'refund_amount' => 10,
                'refund_method' => 'cash',
            ])
            ->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('5.000', $variant->fresh()->stock_quantity);
        $this->assertDatabaseHas('refunds', [
            'sale_id' => $order->id,
            'amount' => '10.00',
        ]);
    }

    public function test_a_transaction_detail_shows_items_customer_and_payment_history(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $store->customers()->create([
            'name' => 'Amira',
            'email' => 'amira@example.com',
            'phone' => '0600000000',
        ]);
        $product = $store->products()->create(['name' => 'Lampe']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 10,
            'stock_quantity' => 0,
            'is_default' => true,
        ]);
        $sale = $store->sales()->create([
            'customer_id' => $customer->id,
            'created_by' => $user->id,
            'order_number' => 'ORDER-DETAIL-001',
            'type' => 'order',
            'status' => 'pending',
            'currency' => 'EUR',
            'subtotal' => 20,
            'tax_total' => 4,
            'discount_total' => 0,
            'total' => 24,
            'sold_at' => now(),
            'notes' => 'À retirer en boutique',
        ]);
        $sale->items()->create([
            'store_id' => $store->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Lampe',
            'variant_name' => 'Standard',
            'sku' => 'LAMP-01',
            'quantity' => 2,
            'unit_price' => 10,
            'tax_rate' => 20,
            'discount' => 0,
            'line_total' => 24,
        ]);
        $sale->payments()->create([
            'store_id' => $store->id,
            'method' => 'cash',
            'amount' => 5,
            'reference' => 'ACOMPTE-01',
        ]);

        $this->actingAs($user)
            ->get(route('stores.orders.show', [$store, $sale->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/SaleDetails')
                ->where('section', 'orders')
                ->where('transaction.order_number', 'ORDER-DETAIL-001')
                ->where('transaction.customer.email', 'amira@example.com')
                ->where('transaction.items.0.product_name', 'Lampe')
                ->where('transaction.payments.0.reference', 'ACOMPTE-01')
                ->where('transaction.paid_amount', 5)
                ->where('transaction.notes', 'À retirer en boutique'),
            );

        $this->get(route('stores.sales.show', [$store, $sale->id]))
            ->assertNotFound();
    }

    public function test_orders_keep_their_own_dashboard_count_and_record_payments_on_their_payment_date(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $store->customers()->create(['name' => 'Amira']);
        $order = $store->sales()->create([
            'customer_id' => $customer->id,
            'order_number' => 'ORDER-001',
            'type' => 'order',
            'status' => 'pending',
            'currency' => 'EUR',
            'subtotal' => 10,
            'total' => 10,
            'sold_at' => now()->subDay(),
        ]);
        $order->payments()->create([
            'store_id' => $store->id,
            'method' => 'cash',
            'amount' => 4,
            'paid_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('stores.show', $store))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('store.prices_include_tax', false)
                ->where('stats.sales', 0)
                ->where('stats.pendingOrders', 1)
                ->where('stats.todayRevenue', 4),
            );
    }

    public function test_a_customer_order_accepts_an_advance_and_later_payments_up_to_the_balance(): void
    {
        $user = User::factory()->create();
        $store = Store::create([
            'name' => 'Boutique',
            'slug' => 'boutique',
            'default_tax_rate' => 20,
            'currency' => 'EUR',
        ]);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $store->customers()->create(['name' => 'Amira']);
        $product = $store->products()->create([
            'name' => 'Lampe',
            'unit' => 'pièce',
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 10,
            'stock_quantity' => 5,
            'is_default' => true,
        ]);

        $this->actingAs($user)->post(route('stores.sales.store', $store), [
            'type' => 'order',
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'initial_payment_amount' => 10,
            'fulfillment_method' => 'pickup',
            'items' => [
                ['product_variant_id' => $variant->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('stores.orders.index', $store));

        $order = $store->sales()->firstOrFail();

        $this->assertSame('order', $order->type);
        $this->assertSame('pending', $order->status);
        $this->assertSame('24.00', $order->total);
        $this->assertSame('3.000', $variant->fresh()->stock_quantity);
        $this->assertDatabaseHas('payments', [
            'sale_id' => $order->id,
            'method' => 'cash',
            'amount' => '10.00',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'order',
            'quantity_change' => '-2.000',
        ]);
        $this->actingAs($user)
            ->get(route('stores.orders.index', $store))
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/Sales')
                ->where('section', 'orders')
                ->where('openOrders.0.paid_amount', 10),
            );

        $this->post(route('stores.orders.payments.store', [$store, $order->id]), [
            'method' => 'card',
            'amount' => 5,
        ])->assertRedirect();
        $this->assertSame('pending', $order->fresh()->status);

        $this->from(route('stores.orders.index', $store))
            ->post(route('stores.orders.payments.store', [$store, $order->id]), [
                'method' => 'card',
                'amount' => 10,
            ])
            ->assertSessionHasErrors('amount');

        $this->post(route('stores.orders.payments.store', [$store, $order->id]), [
            'method' => 'bank_transfer',
            'amount' => 9,
        ])->assertRedirect();

        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(24.0, (float) $order->payments()->sum('amount'));
    }

    public function test_order_fulfillment_transitions_follow_the_delivery_workflow(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $store->customers()->create(['name' => 'Amira']);
        $product = $store->products()->create(['name' => 'Vase']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 5,
            'stock_quantity' => 3,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->post(route('stores.sales.store', $store), [
                'type' => 'order',
                'customer_id' => $customer->id,
                'payment_method' => 'cash',
                'initial_payment_amount' => 0,
                'fulfillment_method' => 'delivery',
                'fulfillment_details' => 'Adresse communiquée par le client',
                'items' => [
                    ['product_variant_id' => $variant->id, 'quantity' => 1],
                ],
            ])
            ->assertRedirect(route('stores.orders.index', $store));

        $order = $store->sales()->firstOrFail();
        $this->assertSame('pending', $order->fulfillment_status);
        $this->assertSame('delivery', $order->fulfillment_method);

        $this->from(route('stores.orders.show', [$store, $order->id]))
            ->patch(route('stores.orders.fulfillment.update', [$store, $order->id]), [
                'fulfillment_status' => 'shipped',
                'fulfillment_method' => 'delivery',
            ])
            ->assertSessionHasErrors('fulfillment_status');
        $this->assertSame('pending', $order->fresh()->fulfillment_status);

        $this->patch(route('stores.orders.fulfillment.update', [$store, $order->id]), [
            'fulfillment_status' => 'processing',
            'fulfillment_method' => 'delivery',
        ])->assertRedirect();
        $this->patch(route('stores.orders.fulfillment.update', [$store, $order->id]), [
            'fulfillment_status' => 'shipped',
            'fulfillment_method' => 'delivery',
            'fulfillment_reference' => 'TRK-001',
        ])->assertRedirect();
        $this->patch(route('stores.orders.fulfillment.update', [$store, $order->id]), [
            'fulfillment_status' => 'delivered',
            'fulfillment_method' => 'delivery',
            'fulfillment_reference' => 'TRK-001',
        ])->assertRedirect();

        $this->assertSame('delivered', $order->fresh()->fulfillment_status);
        $this->assertSame('TRK-001', $order->fresh()->fulfillment_reference);
        $this->assertNotNull($order->fresh()->fulfilled_at);
    }

    public function test_a_partially_returned_order_can_be_settled_against_its_net_balance(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $store->customers()->create(['name' => 'Amira']);
        $product = $store->products()->create(['name' => 'Lampe']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 10,
            'stock_quantity' => 3,
            'is_default' => true,
        ]);
        $order = $store->sales()->create([
            'customer_id' => $customer->id,
            'created_by' => $user->id,
            'order_number' => 'ORDER-PARTIAL-RETURN-001',
            'type' => 'order',
            'status' => 'pending',
            'currency' => 'EUR',
            'subtotal' => 20,
            'tax_total' => 4,
            'total' => 24,
            'sold_at' => now(),
        ]);
        $orderItem = $order->items()->create([
            'store_id' => $store->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Lampe',
            'variant_name' => 'Standard',
            'quantity' => 2,
            'unit_price' => 10,
            'tax_rate' => 20,
            'line_total' => 24,
        ]);

        $this->actingAs($user)
            ->post(route('stores.orders.returns.store', [$store, $order->id]), [
                'items' => [
                    ['sale_item_id' => $orderItem->id, 'quantity' => 1],
                ],
                'restocked' => true,
                'refund_amount' => 0,
            ])
            ->assertRedirect();

        $this->post(route('stores.orders.payments.store', [$store, $order->id]), [
            'method' => 'cash',
            'amount' => 12,
        ])->assertRedirect();

        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame('12.00', number_format((float) $order->returns()->sum('total'), 2));
    }

    public function test_a_customer_is_required_for_an_order_and_its_advance_cannot_exceed_the_total(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $store->customers()->create(['name' => 'Amira']);
        $product = $store->products()->create(['name' => 'Vase']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 5,
            'stock_quantity' => 3,
            'is_default' => true,
        ]);
        $items = [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ];

        $this->actingAs($user)
            ->from(route('stores.orders.index', $store))
            ->post(route('stores.sales.store', $store), [
                'type' => 'order',
                'payment_method' => 'cash',
                'initial_payment_amount' => 0,
                'items' => $items,
            ])
            ->assertSessionHasErrors('customer_id');

        $this->from(route('stores.orders.index', $store))
            ->post(route('stores.sales.store', $store), [
                'type' => 'order',
                'customer_mode' => 'walk_in',
                'customer_id' => null,
                'payment_method' => 'cash',
                'initial_payment_amount' => 0,
                'items' => $items,
            ])
            ->assertSessionHasErrors('customer_mode');

        $this->from(route('stores.orders.index', $store))
            ->post(route('stores.sales.store', $store), [
                'type' => 'order',
                'customer_id' => $customer->id,
                'payment_method' => 'cash',
                'initial_payment_amount' => 5.01,
                'fulfillment_method' => 'pickup',
                'items' => $items,
            ])
            ->assertSessionHasErrors('initial_payment_amount');

        $this->assertDatabaseCount('sales', 0);

        $this->post(route('stores.sales.store', $store), [
            'type' => 'order',
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'initial_payment_amount' => 0,
            'fulfillment_method' => 'pickup',
            'items' => $items,
        ])->assertRedirect(route('stores.orders.index', $store));

        $order = $store->sales()->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertSame(0.0, (float) $order->payments()->sum('amount'));

        $this->post(route('stores.orders.payments.store', [$store, $order->id]), [
            'method' => 'cash',
            'amount' => 5,
        ])->assertRedirect();
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_order_payments_cannot_access_orders_from_another_store(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique A', 'slug' => 'boutique-a']);
        $otherStore = Store::create(['name' => 'Boutique B', 'slug' => 'boutique-b']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $customer = $otherStore->customers()->create(['name' => 'Client privé']);
        $order = $otherStore->sales()->create([
            'customer_id' => $customer->id,
            'order_number' => 'ORDER-PRIVATE',
            'type' => 'order',
            'status' => 'pending',
            'currency' => 'EUR',
            'subtotal' => 10,
            'total' => 10,
            'sold_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('stores.orders.payments.store', [$store, $order->id]), [
                'method' => 'cash',
                'amount' => 5,
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_recording_a_sale_calculates_tax_and_decrements_stock(): void
    {
        $user = User::factory()->create();
        $store = Store::create([
            'name' => 'Boutique',
            'slug' => 'boutique',
            'default_tax_rate' => 20,
            'currency' => 'EUR',
        ]);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $store->products()->create([
            'name' => 'Lampe',
            'unit' => 'pièce',
        ]);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'sku' => 'LAMP-01',
            'price' => 10,
            'stock_quantity' => 5,
            'is_default' => true,
        ]);

        $this->actingAs($user)->post(route('stores.sales.store', $store), [
            'customer_id' => null,
            'payment_method' => 'card',
            'items' => [
                ['product_variant_id' => $variant->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('stores.sales.index', $store));

        $sale = $store->sales()->firstOrFail();

        $this->assertSame('20.00', $sale->subtotal);
        $this->assertSame('4.00', $sale->tax_total);
        $this->assertSame('24.00', $sale->total);
        $this->assertSame('3.000', $variant->fresh()->stock_quantity);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Lampe',
            'sku' => 'LAMP-01',
            'quantity' => '2.000',
            'line_total' => '24.00',
        ]);
        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'method' => 'card',
            'amount' => '24.00',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'sale',
            'quantity_change' => '-2.000',
        ]);
    }

    public function test_a_new_customer_can_be_registered_in_the_sale_form(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $store->products()->create(['name' => 'Carnet']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 8,
            'stock_quantity' => 3,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->post(route('stores.sales.store', $store), [
                'type' => 'sale',
                'customer_mode' => 'new',
                'new_customer' => [
                    'name' => 'Nadia Martin',
                    'email' => 'nadia@example.test',
                    'phone' => '+33123456789',
                ],
                'payment_method' => 'card',
                'items' => [
                    ['product_variant_id' => $variant->id, 'quantity' => 1],
                ],
            ])
            ->assertRedirect(route('stores.sales.index', $store));

        $customer = $store->customers()->firstOrFail();
        $sale = $store->sales()->firstOrFail();

        $this->assertSame('Nadia Martin', $customer->name);
        $this->assertSame('nadia@example.test', $customer->email);
        $this->assertSame($customer->id, $sale->customer_id);
    }

    public function test_tax_is_extracted_from_prices_when_the_store_prices_include_tax(): void
    {
        $user = User::factory()->create();
        $store = Store::create([
            'name' => 'Boutique',
            'slug' => 'boutique',
            'default_tax_rate' => 20,
            'prices_include_tax' => true,
        ]);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $store->products()->create(['name' => 'Livre']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 12,
            'stock_quantity' => 3,
            'is_default' => true,
        ]);

        $this->actingAs($user)->post(route('stores.sales.store', $store), [
            'payment_method' => 'cash',
            'items' => [
                ['product_variant_id' => $variant->id, 'quantity' => 1],
            ],
        ])->assertRedirect(route('stores.sales.index', $store));

        $sale = $store->sales()->firstOrFail();

        $this->assertSame('10.00', $sale->subtotal);
        $this->assertSame('2.00', $sale->tax_total);
        $this->assertSame('12.00', $sale->total);
    }

    public function test_a_sale_is_rejected_if_stock_is_insufficient(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $store->products()->create(['name' => 'Vase']);
        $variant = $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Standard',
            'price' => 5,
            'stock_quantity' => 1,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->from(route('stores.sales.index', $store))
            ->post(route('stores.sales.store', $store), [
                'customer_mode' => 'new',
                'new_customer' => ['name' => 'Client provisoire'],
                'payment_method' => 'cash',
                'items' => [
                    ['product_variant_id' => $variant->id, 'quantity' => 2],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame('1.000', $variant->fresh()->stock_quantity);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_a_sale_cannot_use_another_stores_variant(): void
    {
        $user = User::factory()->create();
        $store = Store::create(['name' => 'Boutique A', 'slug' => 'boutique-a']);
        $otherStore = Store::create(['name' => 'Boutique B', 'slug' => 'boutique-b']);
        $store->users()->attach($user, ['role' => Store::ROLE_OWNER]);
        $product = $otherStore->products()->create(['name' => 'Produit privé']);
        $variant = $product->variants()->create([
            'store_id' => $otherStore->id,
            'name' => 'Standard',
            'price' => 5,
            'stock_quantity' => 5,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->from(route('stores.sales.index', $store))
            ->post(route('stores.sales.store', $store), [
                'payment_method' => 'cash',
                'items' => [
                    ['product_variant_id' => $variant->id, 'quantity' => 1],
                ],
            ])
            ->assertSessionHasErrors('items.0.product_variant_id');

        $this->assertDatabaseCount('sales', 0);
    }
}
