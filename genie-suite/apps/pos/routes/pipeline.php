<?php

use App\Http\Pipeline\CategoryController;
use App\Http\Pipeline\ItemController;
use App\Http\Pipeline\OrderController;
use App\Http\Pipeline\OutletController;
use App\Http\Pipeline\RefundController;
use Illuminate\Support\Facades\Route;

/*
 * The pipeline API, under /api/pipeline/v1 (middleware group `pipeline`, B13): what the data pipeline reads, with its
 * service token and the Tenant in `Genie-Tenant-Id`. Read only. Its contract, documents and example pages are in
 * resources/contracts/pipeline.
 */
Route::get('outlets', [OutletController::class, 'index'])->name('pipeline.outlets.index');
Route::get('categories', [CategoryController::class, 'index'])->name('pipeline.categories.index');
Route::get('items', [ItemController::class, 'index'])->name('pipeline.items.index');
Route::get('outlets/{outlet}/orders', [OrderController::class, 'index'])->name('pipeline.orders.index');
Route::get('outlets/{outlet}/refunds', [RefundController::class, 'index'])->name('pipeline.refunds.index');
