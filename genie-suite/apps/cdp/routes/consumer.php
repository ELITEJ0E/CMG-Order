<?php

use App\Customer\Consumer\Http\AccountController;
use App\Customer\Consumer\Http\AddressesController;
use App\Customer\Consumer\Http\ContentController;
use App\Customer\Consumer\Http\DevicesController;
use App\Customer\Consumer\Http\EventsController;
use App\Customer\Consumer\Http\MembersController;
use App\Customer\Consumer\Http\OnlyForClient;
use App\Customer\Consumer\Http\PointsController;
use App\Customer\Consumer\Http\ProgrammeController;
use App\Customer\Consumer\Http\RecordAppDay;
use App\Customer\Consumer\Http\ReferralController;
use App\Customer\Consumer\Http\RewardsController;
use App\Customer\Consumer\Http\VouchersController;
use Illuminate\Support\Facades\Route;

/*
| The consumer API, /api/v1/consumer (contract: docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md),
| for the Mini Program Backend, which owns mini program orders (ADR-029), and the mobile app's backend: Sign-in (ADR-030),
| the Member's own account and delivery addresses for the app only (slice 13c, R1; HITL 11), points-to-cash (slice 13b, ADR-031), Vouchers and the reward shop for the app only (slices 7 and 13d), banners and pop-ups (D6), and the mini program's completed orders. The
| `consumer-api` group authenticates either backend, sets the Tenant it names, limits the rate per Tenant and makes POSTs
| idempotent (bootstrap/app.php). The keys that check Member Tokens are public, at /.well-known/jwks.json.
*/

Route::post('members/otp', [MembersController::class, 'requestCode'])->name('consumer.members.otp');
Route::post('members/verify', [MembersController::class, 'verify'])->name('consumer.members.verify');
Route::get('members/{member}/standing', [MembersController::class, 'standing'])->name('consumer.members.standing');

// A signed-in Member's own account (slice 13c), the app's only (R1). Each call counts the Member's day in the app (HITL 14).
Route::middleware([OnlyForClient::class.':genie-mobile-app,account_app_only', RecordAppDay::class])->group(function (): void {
    Route::get('members/{member}', [AccountController::class, 'show'])->name('consumer.account.show');
    Route::patch('members/{member}', [AccountController::class, 'update'])->name('consumer.account.update');
    Route::put('members/{member}/consent', [AccountController::class, 'consent'])->name('consumer.account.consent');
    Route::get('members/{member}/points', [AccountController::class, 'points'])->name('consumer.account.points');
    Route::get('members/{member}/offers', [AccountController::class, 'offers'])->name('consumer.account.offers');
    // Their delivery addresses (HITL 11), part of the account.
    Route::get('members/{member}/addresses', [AddressesController::class, 'index'])->name('consumer.addresses.index');
    Route::post('members/{member}/addresses', [AddressesController::class, 'store'])->name('consumer.addresses.store');
    Route::put('members/{member}/addresses/{address}', [AddressesController::class, 'update'])->name('consumer.addresses.update');
    Route::delete('members/{member}/addresses/{address}', [AddressesController::class, 'destroy'])->name('consumer.addresses.destroy');
});

// The phones a Member uses the app on, for push (slice 9c, D7).
Route::middleware([OnlyForClient::class.':genie-mobile-app,devices_app_only', RecordAppDay::class])->group(function (): void {
    Route::put('members/{member}/devices/{device}', [DevicesController::class, 'register'])->name('consumer.devices.register');
    Route::delete('members/{member}/devices/{device}', [DevicesController::class, 'signOut'])->name('consumer.devices.sign-out');
});

// Refer a Friend (D5), a Mobile App product. A friend joins with the code through members/verify.
Route::middleware([OnlyForClient::class.':genie-mobile-app,referrals_app_only', RecordAppDay::class])->group(function (): void {
    Route::get('members/{member}/referral', [ReferralController::class, 'show'])->name('consumer.referral.show');
    Route::post('members/{member}/referral-invites', [ReferralController::class, 'invite'])->name('consumer.referral.invite');
});

// Banners and Pop-ups (D6): each backend its own platform's, the same for every customer.
Route::get('content', [ContentController::class, 'index'])->name('consumer.content.index');

// The programme, with the points-to-cash terms on the caller's orders (v0.23), then the hold.
Route::get('loyalty/programme', ProgrammeController::class)->middleware('cache.headers:private;etag')->name('consumer.loyalty.programme');
Route::post('points/reservations', [PointsController::class, 'hold'])->name('consumer.points.hold');
Route::delete('points/reservations/{reservation}', [PointsController::class, 'release'])->name('consumer.points.release');

Route::middleware(OnlyForClient::class.':genie-mobile-app,vouchers_app_only')->group(function (): void {
    Route::get('members/{member}/vouchers', [VouchersController::class, 'wallet'])->middleware(RecordAppDay::class)->name('consumer.vouchers.wallet');
    Route::post('vouchers/reservations', [VouchersController::class, 'hold'])->name('consumer.vouchers.hold');
    Route::delete('vouchers/reservations/{reservation}', [VouchersController::class, 'release'])->name('consumer.vouchers.release');
    // A promo code the Member typed in the app collects a copy of its Voucher into their Wallet (ADR-050).
    Route::post('members/{member}/voucher-codes', [VouchersController::class, 'collect'])->middleware(RecordAppDay::class)->name('consumer.vouchers.collect');
});

// The reward shop (slice 13d), the app's only, as its Rewards are Vouchers (ADR-032).
Route::middleware(OnlyForClient::class.':genie-mobile-app,rewards_app_only')->group(function (): void {
    Route::get('rewards', [RewardsController::class, 'index'])->name('consumer.rewards.index');
    Route::post('rewards/{reward}/exchanges', [RewardsController::class, 'exchange'])->name('consumer.rewards.exchange');
});

// The app's orders reach the CDP through Genie POS, which reports them (slice 7, D10).
Route::post('events', EventsController::class)->middleware(OnlyForClient::class.':genie-mini-program,events_mini_program_only')->name('consumer.events');
