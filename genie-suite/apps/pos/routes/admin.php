<?php

use App\Http\Admin\AreaController;
use App\Http\Admin\BusinessDayController;
use App\Http\Admin\CatalogImportController;
use App\Http\Admin\CategoryController;
use App\Http\Admin\CounterController;
use App\Http\Admin\DeviceController;
use App\Http\Admin\DevicePairingController;
use App\Http\Admin\DiscountController;
use App\Http\Admin\ItemAvailabilityController;
use App\Http\Admin\ItemController;
use App\Http\Admin\ModifierGroupController;
use App\Http\Admin\ModifierOptionController;
use App\Http\Admin\OrderController;
use App\Http\Admin\OutletController;
use App\Http\Admin\OutletSettingsController;
use App\Http\Admin\OutletTenderOptionController;
use App\Http\Admin\ReasonController;
use App\Http\Admin\StaffController;
use App\Http\Admin\StaffPinController;
use App\Http\Admin\SupplierController;
use App\Http\Admin\TableController;
use App\Http\Admin\TaxInvoiceController;
use App\Http\Admin\TenantController;
use App\Http\Admin\TenderOptionController;
use App\Http\Admin\TrainingSessionController;
use App\Http\Reports\BusinessDate;
use Illuminate\Support\Facades\Route;

/*
 * The admin API, under /api/admin/v1 (middleware group `admin`): what the Back Office calls, with its service token and
 * the Tenant in `Genie-Tenant-Id`. Every POST takes an `Idempotency-Key`. Records are deactivated, never deleted: a
 * DELETE deactivates. Each write reaches the devices at their next catalogue sync (GET /api/terminal/v1/catalog).
 */
Route::get('tenant', TenantController::class)->name('admin.tenant');

Route::get('outlets', [OutletController::class, 'index'])->name('admin.outlets.index');
Route::post('outlets', [OutletController::class, 'store'])->name('admin.outlets.store');
Route::get('outlets/{outlet}', [OutletController::class, 'show'])->name('admin.outlets.show');
Route::patch('outlets/{outlet}', [OutletController::class, 'update'])->name('admin.outlets.update');
Route::delete('outlets/{outlet}', [OutletController::class, 'destroy'])->name('admin.outlets.destroy');

Route::scopeBindings()->group(function (): void {
    Route::get('outlets/{outlet}/counters', [CounterController::class, 'index'])->name('admin.counters.index');
    Route::post('outlets/{outlet}/counters', [CounterController::class, 'store'])->name('admin.counters.store');
    Route::patch('outlets/{outlet}/counters/{counter}', [CounterController::class, 'update'])->name('admin.counters.update');
    Route::delete('outlets/{outlet}/counters/{counter}', [CounterController::class, 'destroy'])->name('admin.counters.destroy');

    Route::get('outlets/{outlet}/areas', [AreaController::class, 'index'])->name('admin.areas.index');
    Route::post('outlets/{outlet}/areas', [AreaController::class, 'store'])->name('admin.areas.store');
    Route::patch('outlets/{outlet}/areas/{area}', [AreaController::class, 'update'])->name('admin.areas.update');
    Route::delete('outlets/{outlet}/areas/{area}', [AreaController::class, 'destroy'])->name('admin.areas.destroy');

    Route::get('outlets/{outlet}/tables', [TableController::class, 'index'])->name('admin.tables.index');
    Route::post('outlets/{outlet}/tables', [TableController::class, 'store'])->name('admin.tables.store');
    Route::patch('outlets/{outlet}/tables/{table}', [TableController::class, 'update'])->name('admin.tables.update');
    Route::delete('outlets/{outlet}/tables/{table}', [TableController::class, 'destroy'])->name('admin.tables.destroy');

    Route::get('modifier-groups/{modifierGroup}/options', [ModifierOptionController::class, 'index'])->name('admin.modifier-options.index');
    Route::post('modifier-groups/{modifierGroup}/options', [ModifierOptionController::class, 'store'])->name('admin.modifier-options.store');
    Route::patch('modifier-groups/{modifierGroup}/options/{option}', [ModifierOptionController::class, 'update'])->name('admin.modifier-options.update');
    Route::delete('modifier-groups/{modifierGroup}/options/{option}', [ModifierOptionController::class, 'destroy'])->name('admin.modifier-options.destroy');
});

Route::get('outlets/{outlet}/availability', [ItemAvailabilityController::class, 'index'])->name('admin.availability.index');
Route::patch('outlets/{outlet}/availability/{item}', [ItemAvailabilityController::class, 'update'])->name('admin.availability.update');

Route::get('outlets/{outlet}/tender-options', [OutletTenderOptionController::class, 'index'])->name('admin.outlet-tender-options.index');
Route::patch('outlets/{outlet}/tender-options/{option}', [OutletTenderOptionController::class, 'update'])->name('admin.outlet-tender-options.update');

Route::get('outlets/{outlet}/settings', [OutletSettingsController::class, 'show'])->name('admin.outlet-settings.show');
Route::patch('outlets/{outlet}/settings', [OutletSettingsController::class, 'update'])->name('admin.outlet-settings.update');

Route::get('outlets/{outlet}/business-days', [BusinessDayController::class, 'index'])->name('admin.business-days.index');
Route::get('outlets/{outlet}/business-days/{date}/z-reports', [BusinessDayController::class, 'zReports'])
    ->where('date', BusinessDate::PATTERN)
    ->name('admin.business-days.z-reports');
Route::get('outlets/{outlet}/business-days/{date}/drawer-sessions', [BusinessDayController::class, 'drawerSessions'])
    ->where('date', BusinessDate::PATTERN)
    ->name('admin.business-days.drawer-sessions');

Route::get('outlets/{outlet}/orders', [OrderController::class, 'index'])->name('admin.orders.index');
Route::get('outlets/{outlet}/orders/{order}', [OrderController::class, 'show'])->whereUuid('order')->name('admin.orders.show');
Route::post('outlets/{outlet}/orders/{order}/tax-invoices', [TaxInvoiceController::class, 'reissue'])->whereUuid('order')->name('admin.orders.tax-invoices.reissue');

Route::get('outlets/{outlet}/training-sessions', [TrainingSessionController::class, 'index'])->name('admin.training-sessions.index');

Route::post('outlets/{outlet}/device-pairings', [DevicePairingController::class, 'store'])->name('admin.device-pairings.store');
Route::get('outlets/{outlet}/devices', [DeviceController::class, 'index'])->name('admin.devices.index');
Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->name('admin.devices.destroy');

Route::get('staff', [StaffController::class, 'index'])->name('admin.staff.index');
Route::post('staff', [StaffController::class, 'store'])->name('admin.staff.store');
Route::get('staff/{staff}', [StaffController::class, 'show'])->name('admin.staff.show');
Route::patch('staff/{staff}', [StaffController::class, 'update'])->name('admin.staff.update');
Route::delete('staff/{staff}', [StaffController::class, 'destroy'])->name('admin.staff.destroy');
Route::put('staff/{staff}/pin', [StaffPinController::class, 'update'])->name('admin.staff.pin');

Route::get('categories', [CategoryController::class, 'index'])->name('admin.categories.index');
Route::post('categories', [CategoryController::class, 'store'])->name('admin.categories.store');
Route::get('categories/{category}', [CategoryController::class, 'show'])->name('admin.categories.show');
Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('admin.categories.update');
Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('admin.categories.destroy');

Route::get('items', [ItemController::class, 'index'])->name('admin.items.index');
Route::post('items', [ItemController::class, 'store'])->name('admin.items.store');
Route::get('items/{item}', [ItemController::class, 'show'])->name('admin.items.show');
Route::patch('items/{item}', [ItemController::class, 'update'])->name('admin.items.update');
Route::delete('items/{item}', [ItemController::class, 'destroy'])->name('admin.items.destroy');

Route::get('modifier-groups', [ModifierGroupController::class, 'index'])->name('admin.modifier-groups.index');
Route::post('modifier-groups', [ModifierGroupController::class, 'store'])->name('admin.modifier-groups.store');
Route::get('modifier-groups/{modifierGroup}', [ModifierGroupController::class, 'show'])->name('admin.modifier-groups.show');
Route::patch('modifier-groups/{modifierGroup}', [ModifierGroupController::class, 'update'])->name('admin.modifier-groups.update');
Route::delete('modifier-groups/{modifierGroup}', [ModifierGroupController::class, 'destroy'])->name('admin.modifier-groups.destroy');

Route::get('discounts', [DiscountController::class, 'index'])->name('admin.discounts.index');
Route::post('discounts', [DiscountController::class, 'store'])->name('admin.discounts.store');
Route::get('discounts/{discount}', [DiscountController::class, 'show'])->name('admin.discounts.show');
Route::patch('discounts/{discount}', [DiscountController::class, 'update'])->name('admin.discounts.update');
Route::delete('discounts/{discount}', [DiscountController::class, 'destroy'])->name('admin.discounts.destroy');

Route::get('reasons', [ReasonController::class, 'index'])->name('admin.reasons.index');
Route::post('reasons', [ReasonController::class, 'store'])->name('admin.reasons.store');
Route::patch('reasons/{reason}', [ReasonController::class, 'update'])->name('admin.reasons.update');
Route::delete('reasons/{reason}', [ReasonController::class, 'destroy'])->name('admin.reasons.destroy');

// Tender options (B4b): the card types and e-wallets the till offers when a card or e-wallet payment is recorded.
Route::get('tender-options', [TenderOptionController::class, 'index'])->name('admin.tender-options.index');
Route::post('tender-options', [TenderOptionController::class, 'store'])->name('admin.tender-options.store');
Route::patch('tender-options/{option}', [TenderOptionController::class, 'update'])->name('admin.tender-options.update');
Route::delete('tender-options/{option}', [TenderOptionController::class, 'destroy'])->name('admin.tender-options.destroy');

Route::post('catalog/import', CatalogImportController::class)->name('admin.catalog.import');

// Tax invoices (B14a): the suppliers outlets sell as, and the invoices the POS issued for the tills' requests.
Route::get('suppliers', [SupplierController::class, 'index'])->name('admin.suppliers.index');
Route::post('suppliers', [SupplierController::class, 'store'])->name('admin.suppliers.store');
Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('admin.suppliers.show');
Route::patch('suppliers/{supplier}', [SupplierController::class, 'update'])->name('admin.suppliers.update');
Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('admin.suppliers.destroy');

Route::get('tax-invoices', [TaxInvoiceController::class, 'index'])->name('admin.tax-invoices.index');
Route::get('tax-invoices/{invoice}', [TaxInvoiceController::class, 'show'])->name('admin.tax-invoices.show');
Route::post('tax-invoices/{invoice}/retry', [TaxInvoiceController::class, 'retry'])->name('admin.tax-invoices.retry');
Route::post('tax-invoices/{invoice}/cancel', [TaxInvoiceController::class, 'cancel'])->name('admin.tax-invoices.cancel');
Route::post('tax-invoices/{invoice}/credit-note', [TaxInvoiceController::class, 'creditNote'])->name('admin.tax-invoices.credit-note');
Route::get('tax-invoices/{invoice}/orders', [TaxInvoiceController::class, 'orders'])->name('admin.tax-invoices.orders');
Route::patch('tax-invoices/{invoice}/buyer', [TaxInvoiceController::class, 'updateBuyer'])->name('admin.tax-invoices.buyer');
