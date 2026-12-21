<?php

use App\Customer\Pos\Http\LoyaltyProgrammeController;
use App\Customer\Pos\Http\PosEventsController;
use App\Customer\Pos\Http\PosMembersController;
use Illuminate\Support\Facades\Route;

/*
| The Genie POS API, /api/v1 (contract: docs/plans/customer-data-platform/contracts/genie-pos-cdp.md). The `api`
| group authenticates the POS backend, sets the Tenant it names, limits the rate per Tenant and makes POSTs
| idempotent (bootstrap/app.php).
*/

Route::get('members/lookup', [PosMembersController::class, 'lookup'])->name('api.members.lookup');
Route::post('members', [PosMembersController::class, 'store'])->name('api.members.store');
Route::get('loyalty/programme', LoyaltyProgrammeController::class)->middleware('cache.headers:private;etag')->name('api.loyalty.programme');
Route::post('events', PosEventsController::class)->name('api.events');
