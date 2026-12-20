<?php

use App\Http\Controllers\PlatformAdminController;
use App\Http\Controllers\PlatformSubscriptionController;
use App\Http\Controllers\SocialAuthenticationController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\StoreCustomerController;
use App\Http\Controllers\StoreInvitationController;
use App\Http\Controllers\StoreProductController;
use App\Http\Controllers\StoreReportController;
use App\Http\Controllers\StoreSaleController;
use App\Http\Controllers\StripeSubscriptionController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::post('stripe/webhook', [StripeSubscriptionController::class, 'webhook'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('stripe.webhook');

Route::middleware('guest')->group(function () {
    Route::get('auth/{provider}/redirect', [SocialAuthenticationController::class, 'redirect'])
        ->whereIn('provider', ['google', 'apple'])
        ->name('social.redirect');
    Route::get('auth/google/callback', [SocialAuthenticationController::class, 'callback'])
        ->defaults('provider', 'google')
        ->name('social.google.callback');
    Route::post('auth/apple/callback', [SocialAuthenticationController::class, 'callback'])
        ->defaults('provider', 'apple')
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->name('social.apple.callback');
    Route::post('register/social', [SocialAuthenticationController::class, 'store'])
        ->name('register.social.store');
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [StoreController::class, 'index'])->name('dashboard');
    Route::post('stores', [StoreController::class, 'store'])->name('stores.store');
    Route::get('store-invitations/{token}', [StoreInvitationController::class, 'show'])
        ->name('store-invitations.show');
    Route::post('store-invitations/{token}', [StoreInvitationController::class, 'accept'])
        ->name('store-invitations.accept');

    Route::middleware('can:view,store')->group(function () {
        Route::get('stores/{store}', [StoreController::class, 'show'])->name('stores.show');
        Route::get('stores/{store}/products', [StoreProductController::class, 'index'])
            ->name('stores.products.index');
        Route::post('stores/{store}/products', [StoreProductController::class, 'store'])
            ->middleware('can:manage,store')
            ->name('stores.products.store');
        Route::post('stores/{store}/logo', [StoreController::class, 'updateLogo'])
            ->middleware('can:manage,store')
            ->name('stores.logo.update');
        Route::delete('stores/{store}/logo', [StoreController::class, 'destroyLogo'])
            ->middleware('can:manage,store')
            ->name('stores.logo.destroy');
        Route::post('stores/{store}/products/{product}/image', [StoreProductController::class, 'updateImage'])
            ->middleware('can:manage,store')
            ->name('stores.products.image.update');
        Route::delete('stores/{store}/products/{product}/image', [StoreProductController::class, 'destroyImage'])
            ->middleware('can:manage,store')
            ->name('stores.products.image.destroy');
        Route::patch('stores/{store}/variants/{variant}/stock', [StoreProductController::class, 'adjustStock'])
            ->name('stores.variants.stock');
        Route::get('stores/{store}/customers', [StoreCustomerController::class, 'index'])
            ->name('stores.customers.index');
        Route::get('stores/{store}/reports', [StoreReportController::class, 'index'])
            ->name('stores.reports.index');
        Route::get('stores/{store}/subscription', [StoreController::class, 'subscription'])
            ->name('stores.subscription.show');
        Route::get('stores/{store}/reports/transactions.csv', [StoreReportController::class, 'exportTransactions'])
            ->name('stores.reports.transactions.export');
        Route::get('stores/{store}/reports/inventory.csv', [StoreReportController::class, 'exportInventory'])
            ->name('stores.reports.inventory.export');
        Route::post('stores/{store}/customers', [StoreCustomerController::class, 'store'])
            ->name('stores.customers.store');
        Route::patch('stores/{store}/customers/{customer}', [StoreCustomerController::class, 'update'])
            ->name('stores.customers.update');
        Route::get('stores/{store}/sales', [StoreSaleController::class, 'index'])
            ->name('stores.sales.index');
        Route::get('stores/{store}/orders', [StoreSaleController::class, 'orders'])
            ->name('stores.orders.index');
        Route::get('stores/{store}/sales/{sale}', [StoreSaleController::class, 'showSale'])
            ->name('stores.sales.show');
        Route::get('stores/{store}/orders/{sale}', [StoreSaleController::class, 'showOrder'])
            ->name('stores.orders.show');
        Route::post('stores/{store}/sales/{sale}/returns', [StoreSaleController::class, 'returnSale'])
            ->name('stores.sales.returns.store');
        Route::post('stores/{store}/orders/{sale}/returns', [StoreSaleController::class, 'returnOrder'])
            ->name('stores.orders.returns.store');
        Route::post('stores/{store}/{saleType}/{sale}/returns/{return}/refunds', [StoreSaleController::class, 'recordRefund'])
            ->whereIn('saleType', ['sales', 'orders'])
            ->name('stores.returns.refunds.store');
        Route::patch('stores/{store}/orders/{sale}/fulfillment', [StoreSaleController::class, 'updateOrderFulfillment'])
            ->name('stores.orders.fulfillment.update');
        Route::post('stores/{store}/sales', [StoreSaleController::class, 'store'])
            ->name('stores.sales.store');
        Route::post('stores/{store}/orders/{sale}/payments', [StoreSaleController::class, 'addPayment'])
            ->name('stores.orders.payments.store');
    });

    Route::middleware('can:manage-platform')->prefix('platform')->name('platform.')->group(function () {
        Route::get('/', [PlatformAdminController::class, 'index'])->name('dashboard');
        Route::get('users', [PlatformAdminController::class, 'users'])->name('users.index');
        Route::delete('users/{user}', [PlatformAdminController::class, 'destroyUser'])
            ->name('users.destroy');
        Route::get('subscriptions', [PlatformSubscriptionController::class, 'index'])
            ->name('subscriptions.index');
        Route::post('subscription-plans', [PlatformSubscriptionController::class, 'storePlan'])
            ->name('subscription-plans.store');
        Route::patch('subscription-plans/{plan}', [PlatformSubscriptionController::class, 'updatePlan'])
            ->name('subscription-plans.update');
        Route::patch('stores/{store}/subscription', [PlatformSubscriptionController::class, 'assignStoreSubscription'])
            ->name('stores.subscription.update');
    });

    Route::middleware('can:manage,store')->group(function () {
        Route::get('stores/{store}/settings', [StoreController::class, 'settings'])
            ->name('stores.settings.edit');
        Route::post('stores/{store}/subscription/portal', [StripeSubscriptionController::class, 'portal'])
            ->name('stores.subscription.portal');
        Route::patch('stores/{store}/settings', [StoreController::class, 'updateFiscalProfile'])
            ->name('stores.settings.update');
        Route::get('stores/{store}/team', [StoreInvitationController::class, 'index'])
            ->name('stores.team.index');
        Route::post('stores/{store}/invitations', [StoreInvitationController::class, 'store'])
            ->name('stores.invitations.store');
        Route::delete('stores/{store}/invitations/{invitation}', [StoreInvitationController::class, 'destroy'])
            ->name('stores.invitations.destroy');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('subscription/checkout', [StripeSubscriptionController::class, 'show'])
        ->name('subscription.checkout.show');
    Route::post('subscription/checkout/start', [StripeSubscriptionController::class, 'start'])
        ->name('subscription.checkout.start');
    Route::get('subscription/checkout/return/{payment}', [StripeSubscriptionController::class, 'complete'])
        ->name('subscription.checkout.return');
});

require __DIR__.'/settings.php';
