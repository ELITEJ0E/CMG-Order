<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusinessController;
use App\Http\Controllers\Api\V1\BusinessOnboardingController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PolicyController;
use App\Http\Controllers\Api\V1\PopupController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\RegistrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Genie API routes
|--------------------------------------------------------------------------
| This is the single security boundary for public (mini program) traffic.
| Everything here is JSON, versioned under /v1, rate limited, and tenant
| scoped by {business}. The portal does NOT call these routes — it reads the
| database directly. The mini program ONLY talks to these routes.
|
| Base URL in production: https://api.<domain>
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {

    // ---- Public (no token) but rate limited ----
    Route::middleware('throttle:public')->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');

        // Self-service owner onboarding (from the landing site).
        Route::post('register', [RegistrationController::class, 'store'])->name('register');
        Route::post('businesses/check-slug', [BusinessOnboardingController::class, 'checkSlug'])
            ->name('businesses.check-slug');

        // Business bootstrap + public catalog browsing for the mini program.
        Route::prefix('businesses/{business}')->group(function (): void {
            Route::get('/', [BusinessController::class, 'show'])->name('businesses.show');
            Route::get('menu', [MenuController::class, 'show'])->name('menu.show');
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
            Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
            Route::get('policies/{policy}', [PolicyController::class, 'show'])
                ->where('policy', '[a-z\-]+')
                ->name('policies.show');
            // The pop-up the mini program shows when it opens, from the Tenant on Genie's CDP (or none).
            Route::get('popup', [PopupController::class, 'show'])->name('popup.show');

            // Customer sign-in: phone + code, as a Member of the business's Tenant in Genie's CDP.
            Route::post('customer/code', [CustomerController::class, 'code'])->name('customer.code');
            Route::post('customer/verify', [CustomerController::class, 'verify'])->name('customer.verify');
            // The signed-in customer's points and tier now (their Member Token as the Bearer).
            Route::get('customer/standing', [CustomerController::class, 'standing'])->name('customer.standing');
            // Where the CDP's opt-out page is, for the signed-in customer (their Member Token as the Bearer).
            Route::get('customer/opt-out', [CustomerController::class, 'optOut'])->name('customer.opt-out');

            // A cart's bill, and for a signed-in customer the most points it takes (nothing held).
            Route::post('orders/quote', [OrderController::class, 'quote'])->name('orders.quote');
            // An order, from a guest or a signed-in customer (their Member Token as the Bearer).
            Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
        });
    });

    // ---- Authenticated (Sanctum token) ----
    Route::middleware(['auth:sanctum', 'throttle:authenticated'])->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        // Create a business for the authenticated owner (step 2 of onboarding).
        Route::post('businesses', [BusinessOnboardingController::class, 'store'])->name('businesses.store');
    });
})
    // business_id is a public identifier (slug/uuid), never a raw DB id.
    ->where(['business' => '[A-Za-z0-9\-]+']);
