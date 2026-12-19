<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Services\StoreEntitlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class StoreProductController extends Controller
{
    public function index(Store $store): Response
    {
        $user = request()->user();

        return Inertia::render('stores/Products', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'currency' => $store->currency,
                'logo_url' => $store->logo_url,
                'can_manage' => $user instanceof User && $user->can('manage', $store),
            ],
            'products' => $store->products()
                ->with('variants')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'unit' => ['required', 'string', 'max:24'],
            'tax_rate' => ['nullable', 'numeric', 'between:0,100'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'variants' => ['required', 'array', 'min:1', 'max:100'],
            'variants.*.name' => ['required', 'string', 'max:255'],
            'variants.*.sku' => [
                'nullable',
                'string',
                'max:255',
                'distinct',
                Rule::unique('product_variants', 'sku')->where('store_id', $store->id),
            ],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'variants.*.stock_quantity' => ['required', 'numeric', 'min:0', 'max:999999999.999'],
            'variants.*.reorder_level' => ['required', 'numeric', 'min:0', 'max:999999999.999'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $image = $request->file('image');

        DB::transaction(function () use ($validated, $store, $user, $image): void {
            $store->newQuery()
                ->whereKey($store->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            app(StoreEntitlements::class)->assertCanAddProduct($store);

            $product = $store->products()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'unit' => $validated['unit'],
                'tax_rate' => $validated['tax_rate'] ?? null,
            ]);

            if ($image instanceof UploadedFile) {
                $path = $image->store("stores/{$store->id}/products/{$product->id}", 'public');

                if (! is_string($path)) {
                    throw new RuntimeException('L’image du produit n’a pas pu être enregistrée.');
                }

                $product->update(['image_path' => $path]);
            }

            foreach ($validated['variants'] as $index => $variantData) {
                $variant = $product->variants()->create([
                    'store_id' => $store->id,
                    'name' => $variantData['name'],
                    'sku' => $variantData['sku'] ?? null,
                    'price' => $variantData['price'],
                    'stock_quantity' => $variantData['stock_quantity'],
                    'reorder_level' => $variantData['reorder_level'],
                    'is_default' => $index === 0,
                ]);

                if ((float) $variantData['stock_quantity'] > 0) {
                    $store->inventoryMovements()->create([
                        'product_variant_id' => $variant->id,
                        'created_by' => $user->id,
                        'type' => 'initial_stock',
                        'quantity_change' => $variantData['stock_quantity'],
                        'note' => 'Stock initial',
                    ]);
                }
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produit ajouté au catalogue.']);

        return to_route('stores.products.index', $store);
    }

    public function updateImage(Request $request, Store $store, int $product): RedirectResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $product = $store->products()->whereKey($product)->firstOrFail();
        $image = $request->file('image');
        $path = $image?->store("stores/{$store->id}/products/{$product->id}", 'public');

        if (! is_string($path)) {
            throw new RuntimeException('L’image du produit n’a pas pu être enregistrée.');
        }

        $oldPath = $product->image_path;
        $product->update(['image_path' => $path]);

        if ($oldPath && ! Storage::disk('public')->delete($oldPath)) {
            throw new RuntimeException('L’ancienne image du produit n’a pas pu être supprimée.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Image du produit mise à jour.']);

        return back();
    }

    public function destroyImage(Store $store, int $product): RedirectResponse
    {
        $product = $store->products()->whereKey($product)->firstOrFail();
        $oldPath = $product->image_path;
        $product->update(['image_path' => null]);

        if ($oldPath && ! Storage::disk('public')->delete($oldPath)) {
            throw new RuntimeException('L’image du produit n’a pas pu être supprimée.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Image du produit supprimée.']);

        return back();
    }

    public function adjustStock(Request $request, Store $store, int $variant): RedirectResponse
    {
        $validated = $request->validate([
            'direction' => ['required', Rule::in(['increase', 'decrease'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999.999'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        DB::transaction(function () use ($validated, $store, $variant, $user): void {
            $productVariant = $store->productVariants()
                ->whereKey($variant)
                ->lockForUpdate()
                ->firstOrFail();

            $quantityChange = (float) $validated['quantity']
                * ($validated['direction'] === 'increase' ? 1 : -1);
            $newStock = round((float) $productVariant->stock_quantity + $quantityChange, 3);

            if ($newStock < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Le stock ne peut pas devenir négatif.',
                ]);
            }

            $productVariant->update(['stock_quantity' => $newStock]);

            $store->inventoryMovements()->create([
                'product_variant_id' => $productVariant->id,
                'created_by' => $user->id,
                'type' => 'adjustment',
                'quantity_change' => $quantityChange,
                'note' => $validated['note'] ?? null,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stock mis à jour.']);

        return to_route('stores.products.index', $store);
    }
}
