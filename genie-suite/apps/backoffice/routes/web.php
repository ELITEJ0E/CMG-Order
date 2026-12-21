<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\HandoffController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessPolicyController;
use App\Http\Controllers\BusinessSettingsController;
use App\Http\Controllers\MenuCategoryController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\MiniConfigController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentChannelController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\QrGeneratorController;
use App\Http\Controllers\RewardsSettingsController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\StoreImportController;
use App\Http\Middleware\ShareCurrentBusiness;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Genie Portal routes (back office)
|--------------------------------------------------------------------------
| Host in production: portal.<domain>
|
| The portal is the trusted internal app. It uses SESSION auth (not API tokens)
| and reads/writes the shared `mini_app` database DIRECTLY via Eloquent. It does
| not call the API, so an API outage does not take the portal down.
*/

// The portal opens on the Businesses page (there is no dashboard).
Route::get('/', fn () => redirect()->route('portal.businesses.index'));

Route::get('/healthz', fn () => response('ok', 200))->name('portal.health');

// Guest (unauthenticated) routes.
Route::middleware('guest')->group(function (): void {
    Route::get('login', [LoginController::class, 'show'])->name('portal.login');
    Route::post('login', [LoginController::class, 'store'])->name('portal.login.store');

    // One-time auto-login handoff from landing onboarding.
    Route::get('auth/handoff', HandoffController::class)->name('portal.auth.handoff');
});

// Authenticated routes. ShareCurrentBusiness resolves the selected tenant and
// shares it + the owner's business list with every view (header switcher).
Route::middleware(['auth', ShareCurrentBusiness::class])->group(function (): void {
    Route::post('logout', [LoginController::class, 'destroy'])->name('portal.logout');

    // Old /dashboard links (bookmarks) go to Businesses.
    Route::get('dashboard', fn () => redirect()->route('portal.businesses.index'))->name('portal.dashboard');

    // Switch the active business (header dropdown).
    Route::post('businesses/switch', [BusinessController::class, 'switch'])->name('portal.businesses.switch');

    Route::get('businesses', [BusinessController::class, 'index'])->name('portal.businesses.index');

    // Settings operate on the CURRENT business (from the switcher), no slug in URL.
    Route::get('settings', [BusinessSettingsController::class, 'edit'])->name('portal.settings');
    Route::put('settings', [BusinessSettingsController::class, 'update'])->name('portal.settings.update');

    // Settings → QR Generator (table / general QR codes that open the mini program).
    Route::get('settings/qr-generator', [QrGeneratorController::class, 'show'])->name('portal.settings.qr');

    // Settings → Payment Channels (which payment methods the mini checkout offers).
    Route::get('settings/payment-channels', [PaymentChannelController::class, 'edit'])->name('portal.settings.payments');
    Route::put('settings/payment-channels', [PaymentChannelController::class, 'update'])->name('portal.settings.payments.update');
    Route::get('settings/payment-channels/stores/{store}', [PaymentChannelController::class, 'editStore'])
        ->whereNumber('store')->name('portal.settings.payments.store');
    Route::put('settings/payment-channels/stores/{store}', [PaymentChannelController::class, 'updateStore'])
        ->whereNumber('store')->name('portal.settings.payments.store.update');

    // Settings → Payment Gateway (provider + credentials; business default, stores inherit or override).
    Route::get('settings/payment-gateway', [PaymentGatewayController::class, 'index'])->name('portal.settings.gateway');
    Route::put('settings/payment-gateway', [PaymentGatewayController::class, 'update'])->name('portal.settings.gateway.update');
    Route::get('settings/payment-gateway/stores/{store}', [PaymentGatewayController::class, 'editStore'])
        ->whereNumber('store')->name('portal.settings.gateway.store');
    Route::put('settings/payment-gateway/stores/{store}', [PaymentGatewayController::class, 'updateStore'])
        ->whereNumber('store')->name('portal.settings.gateway.store.update');

    // Settings → Rewards (points earn rate; earning when points are used).
    Route::get('settings/rewards', [RewardsSettingsController::class, 'edit'])->name('portal.settings.rewards');
    Route::put('settings/rewards', [RewardsSettingsController::class, 'update'])->name('portal.settings.rewards.update');

    // Settings → policy pages (Terms, Privacy, Refund, Shipping). {policy} = PolicyType slug.
    Route::get('settings/policies/{policy}', [BusinessPolicyController::class, 'edit'])
        ->where('policy', '[a-z\-]+')->name('portal.settings.policies.edit');
    Route::put('settings/policies/{policy}', [BusinessPolicyController::class, 'update'])
        ->where('policy', '[a-z\-]+')->name('portal.settings.policies.update');

    // Stores (scoped to the current business).
    Route::get('stores', [StoreController::class, 'index'])->name('portal.stores.index');
    Route::get('stores/create', [StoreController::class, 'create'])->name('portal.stores.create');
    // Bulk import (template download + CSV upload). Literal paths before {store}.
    Route::get('stores/template', [StoreImportController::class, 'template'])->name('portal.stores.template');
    Route::post('stores/import', [StoreImportController::class, 'import'])->name('portal.stores.import');
    Route::post('stores', [StoreController::class, 'store'])->name('portal.stores.store');
    Route::get('stores/{store}/edit', [StoreController::class, 'edit'])->name('portal.stores.edit');
    Route::put('stores/{store}', [StoreController::class, 'update'])->name('portal.stores.update');
    Route::delete('stores/{store}', [StoreController::class, 'destroy'])->name('portal.stores.destroy');
    // A stray GET to stores/{store} (e.g. browser refresh after an update POST)
    // redirects to the edit page instead of a 405.
    Route::get('stores/{store}', fn (int $store) => redirect()->route('portal.stores.edit', $store));

    // Orders (scoped to the current business): the list, an order by the business's own number, and staff's actions on it.
    Route::get('orders', [OrderController::class, 'index'])->name('portal.orders.index');
    Route::get('orders/{number}', [OrderController::class, 'show'])->whereNumber('number')->name('portal.orders.show');
    Route::post('orders/{number}/cancel', [OrderController::class, 'cancel'])->whereNumber('number')->name('portal.orders.cancel');
    Route::post('orders/{number}/void', [OrderController::class, 'void'])->whereNumber('number')->name('portal.orders.void');
    Route::post('orders/{number}/refunds', [OrderController::class, 'refund'])->whereNumber('number')->name('portal.orders.refunds.store');

    // Menu management (scoped to the current business).
    Route::get('menus', [MenuController::class, 'index'])->name('portal.menus.index');
    Route::get('menus/create', [MenuController::class, 'create'])->name('portal.menus.create');
    Route::post('menus', [MenuController::class, 'store'])->name('portal.menus.store');
    Route::get('menus/{menu}', [MenuController::class, 'show'])->name('portal.menus.show');
    Route::get('menus/{menu}/edit', [MenuController::class, 'edit'])->name('portal.menus.edit');
    Route::put('menus/{menu}', [MenuController::class, 'update'])->name('portal.menus.update');
    Route::delete('menus/{menu}', [MenuController::class, 'destroy'])->name('portal.menus.destroy');

    // Categories within a menu (drag-and-drop ordering).
    Route::post('menus/{menu}/categories/reorder', [MenuCategoryController::class, 'reorder'])->name('portal.menus.categories.reorder');
    Route::get('menus/{menu}/categories/create', [MenuCategoryController::class, 'create'])->name('portal.menus.categories.create');
    Route::post('menus/{menu}/categories', [MenuCategoryController::class, 'store'])->name('portal.menus.categories.store');
    Route::get('menus/{menu}/categories/{category}/edit', [MenuCategoryController::class, 'edit'])->name('portal.menus.categories.edit');
    Route::put('menus/{menu}/categories/{category}', [MenuCategoryController::class, 'update'])->name('portal.menus.categories.update');
    Route::delete('menus/{menu}/categories/{category}', [MenuCategoryController::class, 'destroy'])->name('portal.menus.categories.destroy');
    // Items within a category (base + modifiers + ordering).
    Route::get('menus/{menu}/categories/{category}/items', [MenuItemController::class, 'index'])->name('portal.menus.categories.items');
    Route::get('menus/{menu}/categories/{category}/items-list', [MenuItemController::class, 'listJson'])->name('portal.menus.categories.items.list');
    Route::post('menus/{menu}/categories/{category}/items/reorder', [MenuItemController::class, 'reorder'])->name('portal.menus.categories.items.reorder');
    Route::get('menus/{menu}/categories/{category}/items/create', [MenuItemController::class, 'create'])->name('portal.menus.categories.items.create');
    Route::post('menus/{menu}/categories/{category}/items', [MenuItemController::class, 'store'])->name('portal.menus.categories.items.store');
    Route::get('menus/{menu}/categories/{category}/items/{item}/edit', [MenuItemController::class, 'edit'])->name('portal.menus.categories.items.edit');
    Route::put('menus/{menu}/categories/{category}/items/{item}', [MenuItemController::class, 'update'])->name('portal.menus.categories.items.update');
    Route::delete('menus/{menu}/categories/{category}/items/{item}', [MenuItemController::class, 'destroy'])->name('portal.menus.categories.items.destroy');

    // Mini program customization (draft + publish).
    Route::get('mini', [MiniConfigController::class, 'edit'])->name('portal.mini.edit');
    Route::post('mini/draft', [MiniConfigController::class, 'saveDraft'])->name('portal.mini.draft');
    Route::post('mini/publish', [MiniConfigController::class, 'publish'])->name('portal.mini.publish');
});
