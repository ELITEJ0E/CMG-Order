<?php

use App\Http\Api\RequireIdempotencyKey;
use App\Http\Reports\BusinessDate;
use App\Http\Terminal\AvailabilityController;
use App\Http\Terminal\BroadcastAuthController;
use App\Http\Terminal\BusinessDayController;
use App\Http\Terminal\CatalogController;
use App\Http\Terminal\DeviceController;
use App\Http\Terminal\FloorController;
use App\Http\Terminal\MembersController;
use App\Http\Terminal\OrderController;
use App\Http\Terminal\PairDeviceController;
use App\Http\Terminal\RefuseInTraining;
use App\Http\Terminal\ReportController;
use App\Http\Terminal\RequireCdp;
use App\Http\Terminal\RequireMinimumVersion;
use App\Http\Terminal\StaffController;
use App\Http\Terminal\SyncController;
use App\Http\Terminal\TableLeaseController;
use App\Http\Terminal\TimeController;
use Illuminate\Support\Facades\Route;

/*
 * The terminal API, under /api/terminal/v1 (middleware group `terminal`): what a POS device calls. Two routes need no
 * device token: the time, and pairing (tightly limited). Every other one goes through AuthenticateDevice (the group
 * `device`), and every POST there takes an `Idempotency-Key`, but sending commands (each command's `command_id` is its
 * own key, ADR-050), signing a Reverb subscription (which writes nothing) and signing a member up (the CDP keeps the
 * answer, under a key made from the device's). The member routes are for a Tenant with the CDP only (B11). A device in
 * training mode is refused every call with a real effect (RefuseInTraining, B15).
 */

Route::get('time', TimeController::class)->name('terminal.time');
Route::post('devices/pair', PairDeviceController::class)->middleware('throttle:pairing')->name('terminal.devices.pair');

Route::middleware('device')->group(function (): void {
    Route::get('device', DeviceController::class)->name('terminal.device');
    Route::get('catalog', CatalogController::class)->name('terminal.catalog');
    Route::get('staff', [StaffController::class, 'index'])->name('terminal.staff.index');
    Route::put('staff/{staff}/pin', [StaffController::class, 'updatePin'])->name('terminal.staff.pin');
    Route::post('sync/commands', [SyncController::class, 'commands'])
        ->withoutMiddleware([RequireIdempotencyKey::class, RequireMinimumVersion::class])
        ->name('terminal.sync.commands');
    Route::get('sync/changes', [SyncController::class, 'changes'])->name('terminal.sync.changes');

    Route::get('business-days/{date}/end-of-day', [BusinessDayController::class, 'endOfDay'])
        ->where('date', BusinessDate::PATTERN)
        ->name('terminal.business-days.end-of-day');
    Route::post('business-days/{date}/close', [BusinessDayController::class, 'close'])
        ->middleware(RefuseInTraining::class)
        ->where('date', BusinessDate::PATTERN)
        ->name('terminal.business-days.close');
    Route::get('business-days/{date}/z-reports', [BusinessDayController::class, 'zReports'])
        ->where('date', BusinessDate::PATTERN)
        ->name('terminal.business-days.z-reports');
    Route::get('reports/summary', [ReportController::class, 'summary'])->name('terminal.reports.summary');

    Route::get('tables/leases', [TableLeaseController::class, 'index'])->name('terminal.tables.leases');
    Route::put('tables/{table}/lease', [TableLeaseController::class, 'update'])->middleware(RefuseInTraining::class)->name('terminal.tables.lease.update');
    Route::delete('tables/{table}/lease', [TableLeaseController::class, 'destroy'])->name('terminal.tables.lease.destroy');
    Route::put('floor', [FloorController::class, 'update'])->middleware(RefuseInTraining::class)->name('terminal.floor.update');
    Route::put('availability/{item}', [AvailabilityController::class, 'update'])->middleware(RefuseInTraining::class)->whereUuid('item')->name('terminal.availability.update');
    Route::post('broadcasting/auth', BroadcastAuthController::class)
        ->withoutMiddleware(RequireIdempotencyKey::class)
        ->name('terminal.broadcasting.auth');

    Route::get('orders', [OrderController::class, 'index'])->name('terminal.orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereUuid('order')->name('terminal.orders.show');

    Route::middleware(RequireCdp::class)->group(function (): void {
        Route::get('members/lookup', [MembersController::class, 'lookup'])->middleware(RefuseInTraining::class)->name('terminal.members.lookup');
        Route::post('members', [MembersController::class, 'store'])
            ->middleware(RefuseInTraining::class)
            ->withoutMiddleware(RequireIdempotencyKey::class)
            ->name('terminal.members.store');
        Route::get('loyalty/programme', [MembersController::class, 'programme'])->name('terminal.loyalty.programme');
    });
});
