<?php

namespace App\Http\Controllers;

use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StoreCustomerController extends Controller
{
    public function index(Store $store): Response
    {
        return Inertia::render('stores/Customers', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'customers' => $store->customers()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $store->customers()->create($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client ajouté.']);

        return to_route('stores.customers.index', $store);
    }

    public function update(Request $request, Store $store, int $customer): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $store->customers()->whereKey($customer)->firstOrFail()->update($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fiche client mise à jour.']);

        return to_route('stores.customers.index', $store);
    }
}
