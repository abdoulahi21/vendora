<?php

namespace App\Http\Controllers;

use App\Models\ProductVariant;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\Store;
use App\Models\User;
use App\Services\StoreEntitlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StoreSaleController extends Controller
{
    public function index(Store $store): Response
    {
        return $this->renderIndex($store, 'sales');
    }

    public function orders(Store $store): Response
    {
        return $this->renderIndex($store, 'orders');
    }

    public function showSale(Store $store, int $sale): Response
    {
        return $this->renderDetail($store, $sale, 'sale');
    }

    public function showOrder(Store $store, int $sale): Response
    {
        return $this->renderDetail($store, $sale, 'order');
    }

    public function returnSale(Request $request, Store $store, int $sale): RedirectResponse
    {
        return $this->recordReturn($request, $store, $sale, 'sale');
    }

    public function returnOrder(Request $request, Store $store, int $sale): RedirectResponse
    {
        return $this->recordReturn($request, $store, $sale, 'order');
    }

    public function recordRefund(Request $request, Store $store, string $saleType, int $sale, int $return): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999.99'],
            'method' => ['required', Rule::in(['cash', 'card', 'bank_transfer', 'mobile_money', 'other'])],
            'reference' => ['nullable', 'string', 'max:255'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        DB::transaction(function () use ($validated, $store, $saleType, $sale, $return, $user): void {
            $transaction = $store->sales()
                ->whereKey($sale)
                ->where('type', $saleType === 'orders' ? 'order' : 'sale')
                ->lockForUpdate()
                ->firstOrFail();
            $saleReturn = $transaction->returns()->whereKey($return)->lockForUpdate()->firstOrFail();
            $alreadyRefundedForReturn = (float) $saleReturn->refunds()->sum('amount');
            $remainingReturnAmount = round((float) $saleReturn->total - $alreadyRefundedForReturn, 2);
            $remainingPaidAmount = round(
                (float) $transaction->payments()->sum('amount') - (float) $transaction->refunds()->sum('amount'),
                2,
            );
            $maximumRefund = min($remainingReturnAmount, $remainingPaidAmount);
            $amount = round((float) $validated['amount'], 2);

            if ($amount > $maximumRefund) {
                throw ValidationException::withMessages([
                    'amount' => 'Le remboursement dépasse le montant encore dû pour ce retour ou les encaissements nets.',
                ]);
            }

            $transaction->refunds()->create([
                'store_id' => $store->id,
                'sale_return_id' => $saleReturn->id,
                'created_by' => $user->id,
                'method' => $validated['method'],
                'amount' => $amount,
                'reference' => $validated['reference'] ?? null,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Remboursement enregistré.']);

        return back();
    }

    public function updateOrderFulfillment(Request $request, Store $store, int $sale): RedirectResponse
    {
        $validated = $request->validate([
            'fulfillment_status' => ['required', Rule::in([
                'processing',
                'ready_for_pickup',
                'shipped',
                'delivered',
                'picked_up',
            ])],
            'fulfillment_method' => ['nullable', Rule::in(['delivery', 'pickup'])],
            'fulfillment_reference' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($validated, $store, $sale): void {
            $order = $store->sales()
                ->whereKey($sale)
                ->where('type', 'order')
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'fulfillment_status' => 'Une commande annulée ne peut plus être préparée.',
                ]);
            }

            $method = $validated['fulfillment_method'] ?? $order->fulfillment_method;

            if (! in_array($method, ['delivery', 'pickup'], true)) {
                throw ValidationException::withMessages([
                    'fulfillment_method' => 'Choisissez un mode de retrait ou de livraison.',
                ]);
            }

            if ($order->fulfillment_status !== 'pending' && $method !== $order->fulfillment_method) {
                throw ValidationException::withMessages([
                    'fulfillment_method' => 'Le mode d’exécution ne peut plus être modifié après le début de la préparation.',
                ]);
            }

            $allowedStatuses = match ($order->fulfillment_status) {
                'pending' => ['processing'],
                'processing' => $method === 'delivery' ? ['shipped'] : ['ready_for_pickup'],
                'ready_for_pickup' => ['picked_up'],
                'shipped' => ['delivered'],
                default => [],
            };

            if (! in_array($validated['fulfillment_status'], $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => 'Cette transition de préparation ou de livraison n’est pas autorisée.',
                ]);
            }

            $order->update([
                'fulfillment_status' => $validated['fulfillment_status'],
                'fulfillment_method' => $method,
                'fulfillment_reference' => array_key_exists('fulfillment_reference', $validated)
                    ? $validated['fulfillment_reference']
                    : $order->fulfillment_reference,
                'fulfilled_at' => in_array($validated['fulfillment_status'], ['delivered', 'picked_up'], true)
                    ? now($store->timezone)
                    : null,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Avancement de la commande mis à jour.']);

        return back();
    }

    private function recordReturn(Request $request, Store $store, int $saleId, string $type): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.sale_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999.999'],
            'reason' => ['nullable', 'string', 'max:255'],
            'restocked' => ['required', 'boolean'],
            'refund_amount' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999.99'],
            'refund_method' => ['nullable', Rule::in(['cash', 'card', 'bank_transfer', 'mobile_money', 'other'])],
            'refund_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        DB::transaction(function () use ($validated, $store, $saleId, $type, $user): void {
            $sale = $store->sales()
                ->whereKey($saleId)
                ->where('type', $type)
                ->lockForUpdate()
                ->firstOrFail();

            if ($sale->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'items' => 'Cette vente ou commande est déjà annulée.',
                ]);
            }

            $requestedItems = [];
            foreach ($validated['items'] as $item) {
                $saleItemId = (int) $item['sale_item_id'];
                $requestedItems[$saleItemId] = [
                    'sale_item_id' => $saleItemId,
                    'quantity' => (float) $item['quantity'],
                ];
            }
            $requestedItemIds = array_keys($requestedItems);

            $saleItems = $sale->items()
                ->whereIn('id', $requestedItemIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($saleItems->count() !== count($requestedItems)) {
                throw ValidationException::withMessages([
                    'items' => 'Un ou plusieurs articles ne font pas partie de cette vente.',
                ]);
            }

            $previousReturns = SaleReturnItem::query()
                ->where('store_id', $store->id)
                ->whereIn('sale_item_id', $requestedItemIds)
                ->selectRaw('sale_item_id, SUM(quantity) as returned_quantity')
                ->groupBy('sale_item_id')
                ->pluck('returned_quantity', 'sale_item_id');

            $returnItems = [];
            $returnTotal = 0.0;

            foreach ($requestedItems as $saleItemId => $requestedItem) {
                /** @var SaleItem $saleItem */
                $saleItem = $saleItems->get((int) $saleItemId);
                $quantity = (float) $requestedItem['quantity'];
                $alreadyReturned = (float) ($previousReturns->get($saleItemId) ?? 0);
                $availableQuantity = round((float) $saleItem->quantity - $alreadyReturned, 3);

                if ($quantity > $availableQuantity) {
                    throw ValidationException::withMessages([
                        'items' => "La quantité retournée pour « {$saleItem->product_name} » dépasse la quantité disponible.",
                    ]);
                }

                $lineTotal = round((float) $saleItem->line_total * $quantity / (float) $saleItem->quantity, 2);
                $returnTotal += $lineTotal;
                $returnItems[] = [
                    'sale_item' => $saleItem,
                    'quantity' => $quantity,
                    'line_total' => $lineTotal,
                ];
            }

            $returnTotal = round($returnTotal, 2);
            $refundAmount = round((float) $validated['refund_amount'], 2);
            $paidAmount = round(
                (float) $sale->payments()->sum('amount') - (float) $sale->refunds()->sum('amount'),
                2,
            );
            $maximumRefund = min($returnTotal, $paidAmount);

            if ($refundAmount > $maximumRefund) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'Le remboursement dépasse le montant retourné ou le montant encaissé.',
                ]);
            }

            if ($refundAmount > 0 && empty($validated['refund_method'])) {
                throw ValidationException::withMessages([
                    'refund_method' => 'Choisissez le mode de remboursement.',
                ]);
            }

            $saleReturn = $sale->returns()->create([
                'store_id' => $store->id,
                'created_by' => $user->id,
                'return_number' => 'RET-'.Str::upper((string) Str::ulid()),
                'reason' => $validated['reason'] ?? null,
                'restocked' => $validated['restocked'],
                'total' => $returnTotal,
            ]);

            foreach ($returnItems as $returnItem) {
                /** @var SaleItem $saleItem */
                $saleItem = $returnItem['sale_item'];
                $quantity = $returnItem['quantity'];
                $saleReturn->items()->create([
                    'store_id' => $store->id,
                    'sale_item_id' => $saleItem->id,
                    'product_variant_id' => $saleItem->product_variant_id,
                    'product_name' => $saleItem->product_name,
                    'variant_name' => $saleItem->variant_name,
                    'quantity' => $quantity,
                    'unit_price' => $saleItem->unit_price,
                    'tax_rate' => $saleItem->tax_rate,
                    'line_total' => $returnItem['line_total'],
                ]);

                if ($validated['restocked']) {
                    $variant = $store->productVariants()
                        ->whereKey($saleItem->product_variant_id)
                        ->lockForUpdate()
                        ->firstOrFail();
                    $variant->increment('stock_quantity', $quantity);

                    $store->inventoryMovements()->create([
                        'product_variant_id' => $variant->id,
                        'created_by' => $user->id,
                        'type' => 'return',
                        'quantity_change' => $quantity,
                        'note' => "Retour {$saleReturn->return_number} — {$sale->order_number}",
                    ]);
                }
            }

            if ($refundAmount > 0) {
                $saleReturn->refunds()->create([
                    'store_id' => $store->id,
                    'sale_id' => $sale->id,
                    'created_by' => $user->id,
                    'method' => $validated['refund_method'],
                    'amount' => $refundAmount,
                    'reference' => $validated['refund_reference'] ?? null,
                ]);
            }

            $isFullyReturned = true;
            foreach ($sale->items()->withSum('returnItems', 'quantity')->get() as $item) {
                $returnedQuantity = (float) ($item->return_items_sum_quantity ?? 0);

                if ($returnedQuantity < (float) $item->quantity) {
                    $isFullyReturned = false;
                    break;
                }
            }

            if ($isFullyReturned) {
                $sale->update([
                    'status' => 'cancelled',
                    'fulfillment_status' => in_array($sale->fulfillment_status, ['shipped', 'delivered', 'picked_up'], true)
                        ? 'returned'
                        : 'cancelled',
                ]);
            } elseif ($sale->type === 'order' && $sale->status === 'pending') {
                $effectiveTotal = round((float) $sale->total - (float) $sale->returns()->sum('total'), 2);
                $netPaid = round(
                    (float) $sale->payments()->sum('amount') - (float) $sale->refunds()->sum('amount'),
                    2,
                );

                if ($netPaid >= $effectiveTotal) {
                    $sale->update(['status' => 'completed']);
                }
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Retour enregistré.',
        ]);

        return back();
    }

    private function renderDetail(Store $store, int $sale, string $type): Response
    {
        $transaction = $store->sales()
            ->where('type', $type)
            ->with([
                'customer:id,name,email,phone',
                'creator:id,name',
                'items' => fn ($query) => $query
                    ->select('id', 'sale_id', 'product_name', 'variant_name', 'sku', 'quantity', 'unit_price', 'tax_rate', 'discount', 'line_total')
                    ->withSum('returnItems as returned_quantity', 'quantity'),
                'payments:id,sale_id,method,amount,reference,paid_at',
                'returns.items',
                'returns.refunds',
                'refunds:id,sale_id,sale_return_id,method,amount,reference,refunded_at',
            ])
            ->withSum('payments as paid_amount', 'amount')
            ->withSum('refunds as refunded_amount', 'amount')
            ->withSum('returns as returned_amount', 'total')
            ->findOrFail($sale);

        return Inertia::render('stores/SaleDetails', [
            'section' => $type === 'order' ? 'orders' : 'sales',
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'currency' => $store->currency,
                'logo_url' => $store->logo_url,
                'country_code' => $store->country_code,
                'business_name' => $store->business_name,
                'ninea' => $store->ninea,
                'rccm' => $store->rccm,
                'address' => $store->address,
                'phone' => $store->phone,
                'email' => $store->email,
            ],
            'transaction' => $transaction,
        ]);
    }

    private function renderIndex(Store $store, string $section): Response
    {
        return Inertia::render('stores/Sales', [
            'section' => $section,
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'currency' => $store->currency,
                'prices_include_tax' => $store->prices_include_tax,
                'default_tax_rate' => $store->default_tax_rate,
            ],
            'customers' => $store->customers()->orderBy('name')->get(['id', 'name']),
            'variants' => $store->productVariants()
                ->with('product:id,name,unit,tax_rate,is_active')
                ->where('is_active', true)
                ->whereHas('product', fn ($query) => $query->where('is_active', true))
                ->orderBy('product_id')
                ->orderBy('name')
                ->get(),
            'openOrders' => $section === 'orders'
                ? $store->sales()
                    ->where('type', 'order')
                    ->where('status', 'pending')
                    ->with([
                        'customer:id,name',
                        'items:id,sale_id,product_name,variant_name,quantity',
                    ])
                    ->withSum('payments as paid_amount', 'amount')
                    ->withSum('refunds as refunded_amount', 'amount')
                    ->withSum('returns as returned_amount', 'total')
                    ->latest('sold_at')
                    ->get()
                : [],
            'sales' => $store->sales()
                ->where('type', $section === 'orders' ? 'order' : 'sale')
                ->when($section === 'orders', fn ($query) => $query->whereIn('status', ['completed', 'cancelled']))
                ->with('customer:id,name')
                ->withSum('payments as paid_amount', 'amount')
                ->withSum('refunds as refunded_amount', 'amount')
                ->withSum('returns as returned_amount', 'total')
                ->latest('sold_at')
                ->limit(50)
                ->get(),
        ]);
    }

    public function store(Request $request, Store $store): RedirectResponse
    {
        $customerMode = $request->input('customer_mode')
            ?? ($request->input('customer_id') !== null
                ? 'existing'
                : ($request->input('type') === 'order' ? 'existing' : 'walk_in'));

        $validated = $request->validate([
            'type' => ['sometimes', Rule::in(['sale', 'order'])],
            'customer_mode' => [
                'sometimes',
                Rule::in($request->input('type') === 'order'
                    ? ['existing', 'new']
                    : ['walk_in', 'existing', 'new']),
            ],
            'customer_id' => [
                Rule::requiredIf($customerMode === 'existing'),
                Rule::prohibitedIf($customerMode !== 'existing'),
                'nullable',
                Rule::exists('customers', 'id')->where('store_id', $store->id),
            ],
            'new_customer' => [
                Rule::requiredIf($customerMode === 'new'),
                Rule::prohibitedIf($customerMode !== 'new'),
                'array:name,email,phone',
            ],
            'new_customer.name' => [
                Rule::requiredIf($customerMode === 'new'),
                'nullable',
                'string',
                'max:255',
            ],
            'new_customer.email' => ['nullable', 'email', 'max:255'],
            'new_customer.phone' => ['nullable', 'string', 'max:40'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'bank_transfer', 'mobile_money', 'other'])],
            'initial_payment_amount' => [
                Rule::requiredIf($request->input('type') === 'order'),
                'nullable',
                'numeric',
                'min:0',
                'decimal:0,2',
                'max:9999999999.99',
            ],
            'fulfillment_method' => [
                Rule::requiredIf($request->input('type') === 'order'),
                'nullable',
                Rule::in(['delivery', 'pickup']),
            ],
            'fulfillment_details' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_variant_id' => [
                'required',
                'integer',
                Rule::exists('product_variants', 'id')->where('store_id', $store->id),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999.999'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        app(StoreEntitlements::class)->assertCanOperate($store);
        $type = $validated['type'] ?? 'sale';

        DB::transaction(function () use ($validated, $store, $user, $type): void {
            $customerId = $validated['customer_id'] ?? null;

            if (isset($validated['new_customer'])) {
                $customer = $store->customers()->create($validated['new_customer']);
                $customerId = $customer->id;
            }

            $variantIds = [];
            foreach ($validated['items'] as $item) {
                $variantIds[] = (int) $item['product_variant_id'];
            }
            $variantIds = array_values(array_unique($variantIds));
            sort($variantIds, SORT_NUMERIC);

            $variants = $store->productVariants()
                ->with('product')
                ->whereIn('id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $requestedQuantities = [];
            foreach ($validated['items'] as $item) {
                $variantId = (int) $item['product_variant_id'];
                $requestedQuantities[$variantId] = ($requestedQuantities[$variantId] ?? 0)
                    + (float) $item['quantity'];
            }

            foreach ($requestedQuantities as $variantId => $quantity) {
                /** @var ProductVariant|null $variant */
                $variant = $variants->get($variantId);

                if (! $variant || ! $variant->is_active || ! $variant->product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => 'Un produit de cette vente n’est plus disponible.',
                    ]);
                }

                if ($variant->price === null) {
                    throw ValidationException::withMessages([
                        'items' => "Le produit « {$variant->product->name} » n’a pas de prix défini.",
                    ]);
                }

                if ((float) $variant->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Le stock de « {$variant->product->name} » est insuffisant.",
                    ]);
                }
            }

            $calculatedItems = [];
            $subtotal = 0.0;
            $taxTotal = 0.0;
            $total = 0.0;

            foreach ($validated['items'] as $item) {
                /** @var ProductVariant $variant */
                $variant = $variants->get((int) $item['product_variant_id']);
                $quantity = (float) $item['quantity'];
                $grossAmount = round((float) $variant->price * $quantity, 2);
                $taxRate = (float) ($variant->product->tax_rate ?? $store->default_tax_rate);
                $taxAmount = $store->prices_include_tax
                    ? round($grossAmount * $taxRate / (100 + $taxRate), 2)
                    : round($grossAmount * $taxRate / 100, 2);
                $netAmount = $store->prices_include_tax
                    ? round($grossAmount - $taxAmount, 2)
                    : $grossAmount;
                $lineTotal = $store->prices_include_tax
                    ? $grossAmount
                    : round($grossAmount + $taxAmount, 2);

                $subtotal += $netAmount;
                $taxTotal += $taxAmount;
                $total += $lineTotal;
                $calculatedItems[] = [
                    'variant' => $variant,
                    'quantity' => $quantity,
                    'tax_rate' => $taxRate,
                    'net_amount' => $netAmount,
                    'line_total' => $lineTotal,
                ];
            }

            $subtotal = round($subtotal, 2);
            $taxTotal = round($taxTotal, 2);
            $total = round($total, 2);
            $initialPayment = $type === 'order'
                ? round((float) ($validated['initial_payment_amount'] ?? 0), 2)
                : $total;

            if ($initialPayment > $total) {
                throw ValidationException::withMessages([
                    'initial_payment_amount' => 'L’acompte ne peut pas dépasser le total de la commande.',
                ]);
            }

            $sale = $store->sales()->create([
                'customer_id' => $customerId,
                'created_by' => $user->id,
                'order_number' => 'VD-'.Str::upper((string) Str::ulid()),
                'type' => $type,
                'status' => $type === 'order' && $initialPayment < $total ? 'pending' : 'completed',
                'fulfillment_status' => $type === 'order' ? 'pending' : null,
                'fulfillment_method' => $type === 'order' ? $validated['fulfillment_method'] : null,
                'fulfillment_details' => $type === 'order' ? ($validated['fulfillment_details'] ?? null) : null,
                'currency' => $store->currency,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'discount_total' => 0,
                'total' => $total,
                'sold_at' => now($store->timezone),
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($calculatedItems as $calculatedItem) {
                /** @var ProductVariant $variant */
                $variant = $calculatedItem['variant'];
                $quantity = $calculatedItem['quantity'];

                $sale->items()->create([
                    'store_id' => $store->id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->name,
                    'sku' => $variant->sku,
                    'quantity' => $quantity,
                    'unit_price' => $variant->price,
                    'tax_rate' => $calculatedItem['tax_rate'],
                    'discount' => 0,
                    'line_total' => $calculatedItem['line_total'],
                ]);

                $variant->decrement('stock_quantity', $quantity);

                $store->inventoryMovements()->create([
                    'product_variant_id' => $variant->id,
                    'created_by' => $user->id,
                    'type' => $type === 'order' ? 'order' : 'sale',
                    'quantity_change' => -$quantity,
                    'note' => ($type === 'order' ? 'Commande ' : 'Vente ').$sale->order_number,
                ]);
            }

            if ($initialPayment > 0 || $type === 'sale') {
                $sale->payments()->create([
                    'store_id' => $store->id,
                    'method' => $validated['payment_method'],
                    'amount' => $initialPayment,
                ]);
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $type === 'order'
                ? 'Commande enregistrée et stock réservé.'
                : 'Vente enregistrée et stock mis à jour.',
        ]);

        return to_route($type === 'order' ? 'stores.orders.index' : 'stores.sales.index', $store);
    }

    public function addPayment(Request $request, Store $store, int $sale): RedirectResponse
    {
        $validated = $request->validate([
            'method' => ['required', Rule::in(['cash', 'card', 'bank_transfer', 'mobile_money', 'other'])],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999.99'],
        ]);

        DB::transaction(function () use ($validated, $store, $sale): void {
            $order = $store->sales()
                ->whereKey($sale)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->type !== 'order' || $order->status !== 'pending') {
                throw ValidationException::withMessages([
                    'amount' => 'Cette commande n’a plus de solde à régler.',
                ]);
            }

            $paidAmount = round(
                (float) $order->payments()->sum('amount') - (float) $order->refunds()->sum('amount'),
                2,
            );
            $returnedAmount = (float) $order->returns()->sum('total');
            $remainingAmount = round((float) $order->total - $returnedAmount - $paidAmount, 2);
            $amount = round((float) $validated['amount'], 2);

            if ($amount > $remainingAmount) {
                throw ValidationException::withMessages([
                    'amount' => 'Le paiement dépasse le solde restant.',
                ]);
            }

            $order->payments()->create([
                'store_id' => $store->id,
                'method' => $validated['method'],
                'amount' => $amount,
            ]);

            if (round($paidAmount + $amount, 2) >= round((float) $order->total - $returnedAmount, 2)) {
                $order->update(['status' => 'completed']);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paiement de la commande enregistré.']);

        return back();
    }
}
