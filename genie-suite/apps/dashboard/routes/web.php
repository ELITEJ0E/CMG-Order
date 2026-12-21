<?php

use App\Http\Controllers\AiData\DocsGrantController;
use App\Http\Controllers\AskBeelyController;
use App\Http\Controllers\CustomersController;
use App\Http\Controllers\DailyBriefController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardLayoutController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LoyaltyController;
use App\Http\Controllers\MemberMeasureController;
use App\Http\Controllers\MenuCatalogueController;
use App\Http\Controllers\MenuMeasureController;
use App\Http\Controllers\MenuPagesController;
use App\Http\Controllers\MenuPerformanceController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\OperationsMeasureController;
use App\Http\Controllers\OutletDetailController;
use App\Http\Controllers\OutletGrowthController;
use App\Http\Controllers\OutletsController;
use App\Http\Controllers\ProductDetailController;
use App\Http\Controllers\RewardMeasureController;
use App\Http\Controllers\RewardsController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SalesMeasureController;
use App\Http\Controllers\SalesMixController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\WorkbookExportController;
use App\Http\Middleware\LocaleCookie;
use App\Http\Middleware\RequireCdp;
use App\Http\Middleware\ServesPreviewVisits;
use App\Services\Sales\SalesMixLens;
use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/locale', [LocaleCookie::class, 'update'])->name('locale.update');

Route::middleware(['auth'])->group(function () {
    Route::get('/ask', [AskBeelyController::class, 'show'])->name('ask.show');
    Route::get('/ask/chat', [AskBeelyController::class, 'chat'])->name('ask.chat');
    Route::post('/ask', [AskBeelyController::class, 'store'])->name('ask.store');
    Route::post('/ask/clear', [AskBeelyController::class, 'clear'])->name('ask.clear');
    Route::get('/ask/history', [AskBeelyController::class, 'history'])->name('ask.history');
    Route::post('/ask/chats/{chat}/reopen', [AskBeelyController::class, 'reopen'])->whereNumber('chat')->name('ask.reopen');
    Route::post('/ask/retry', [AskBeelyController::class, 'retry'])->name('ask.retry');
    // Ask Beely's demo switch between the starter questions' phases (ai_engine.starters.demo).
    Route::post('/ask/starters', [AskBeelyController::class, 'starters'])->name('ask.starters');
    Route::get('/ask/stream', [AskBeelyController::class, 'stream'])->name('ask.stream');
    // Customise's Done on My Dashboard: the user's board, or the standard board again.
    Route::put('/dashboard/layout', [DashboardLayoutController::class, 'update'])->name('dashboard.layout');
    // The AI data API docs page's "Get a grant" button (ADR-042): local and staging only.
    Route::get('/docs/api/ai/sign-in', [DocsGrantController::class, 'signIn'])->name('ai-docs.sign-in');
    Route::post('/docs/api/ai/grant', [DocsGrantController::class, 'store'])->middleware('throttle:10,1')->name('ai-docs.grant');
    // The top bar's Export as Excel: the cards as the page shows them, with the mart rows behind each
    // graph, written on the exports queue; the page polls the export, then downloads it. Only for a
    // user who may export (the catalogue's `dashboard.export`).
    Route::middleware('can:'.Permission::ExportDashboard->value)->group(function () {
        Route::post('/export/workbook', [WorkbookExportController::class, 'store'])->name('export.workbook');
        Route::get('/export/workbook/{export}', [WorkbookExportController::class, 'show'])->whereUuid('export')->name('export.workbook.show');
        Route::get('/export/workbook/{export}/file', [WorkbookExportController::class, 'download'])->whereUuid('export')->name('export.workbook.download');
    });
    // The Dashboard's pages, which open detail slide-ins: a visit for the
    // slide-in alone skips the page's controller (ServesPreviewVisits), after
    // the checks the page itself runs.
    Route::middleware(ServesPreviewVisits::class)->group(function () {
        Route::get('/', [DashboardController::class, 'dashboardView'])->name('home');
        Route::get('/sales', [SalesController::class, 'SalesView'])->name('sales');
        Route::get('/sales/{mix}', [SalesMixController::class, 'show'])
            ->whereIn('mix', array_map(fn (SalesMixLens $lens) => $lens->path(), SalesMixLens::cases()))
            ->name('sales.mix');
        Route::get('/sales/{measure}', [SalesMeasureController::class, 'show'])->name('sales.measure');
        Route::get('/operations', [OperationsController::class, 'operationsView'])->name('operations');
        Route::get('/operations/fulfillment', [OperationsController::class, 'fulfillmentView'])->name('operations.fulfillment');
        Route::get('/operations/{measure}', [OperationsMeasureController::class, 'show'])->name('operations.measure');
        Route::get('/outlets', [OutletsController::class, 'index'])->name('outlets.index');
        Route::get('/outlets/growth', [OutletGrowthController::class, 'growth'])->name('outlets.growth');
        Route::get('/outlets/same-store-growth', [OutletGrowthController::class, 'sameStoreGrowth'])->name('outlets.same-store-growth');
        Route::get('/outlets/sales-per-outlet', [OutletGrowthController::class, 'salesPerOutlet'])->name('outlets.sales-per-outlet');
        Route::get('/outlets/new-outlet-performance', [OutletGrowthController::class, 'newOutlets'])->name('outlets.new-outlet-performance');
        Route::get('/menu/items', [MenuCatalogueController::class, 'items'])->name('menu.items.index');
        // The retired catalogue pages open All Items on their category.
        Route::get('/menu/categories', [MenuCatalogueController::class, 'redirectRetired']);
        Route::get('/menu/categories/{category}/subcategories/{subcategory}', [MenuCatalogueController::class, 'redirectRetired']);
        Route::get('/menu/categories/{category}', [MenuCatalogueController::class, 'redirectRetired']);
        Route::get('/menu/item', [ProductDetailController::class, 'show'])->name('menu.item.show');
        Route::get('/menu/margin', [MenuPagesController::class, 'margin'])->name('menu.margin');
        Route::get('/menu/popularity', [MenuPagesController::class, 'popularity'])->name('menu.popularity');
        Route::get('/menu/top-10-items-share', [MenuPagesController::class, 'topItemsShare'])->name('menu.top-items-share');
        Route::get('/menu/{measure}', [MenuMeasureController::class, 'show'])->name('menu.measure');
        Route::get('/menu', [MenuPerformanceController::class, 'index'])->name('menu');
        Route::get('/outlet', [OutletDetailController::class, 'show'])->name('outlet.show');
        Route::get('/outlets/{outlet}', [OutletDetailController::class, 'redirectLegacy'])->name('outlets.show');
        Route::get('/products/{product}', [ProductDetailController::class, 'redirectLegacy'])->name('products.show');
        Route::get('/inventory', [InventoryController::class, 'inventoryView'])->name('inventory');
    });
    Route::middleware([RequireCdp::class, ServesPreviewVisits::class])->group(function () {
        Route::get('/members', [CustomersController::class, 'membersView'])->name('members');
        Route::get('/members/{measure}', [MemberMeasureController::class, 'show'])->name('members.measure');
        Route::get('/rewards', [RewardsController::class, 'rewardsView'])->name('rewards');
        Route::get('/rewards/{measure}', [RewardMeasureController::class, 'show'])->name('rewards.measure');
    });

    // IA v0.2 pages, now part of the IA v0.3 pages that replaced them.
    Route::get('/performance', fn (Request $request) => redirect()->route('outlets.index', $request->query()))->name('performance');
    Route::get('/customers', fn (Request $request) => redirect()->route('members', $request->query()))->name('customers');
    // Loyalty ▸ Rewards with the CDP (hi-fi v0.1); without it, Loyalty's unlock page (HITL 36).
    Route::get('/loyalty', [LoyaltyController::class, 'show'])->name('loyalty');

    // Today's Brief's demo Generate button (ai_engine.daily_brief.demo).
    Route::post('/daily-brief', [DailyBriefController::class, 'store'])->name('daily-brief.store');
    Route::post('/sync', [SyncController::class, 'store'])->name('sync.store');
    Route::get('/sync/runs/{run}', [SyncController::class, 'show'])->whereNumber('run')->name('sync.runs.show');
});
