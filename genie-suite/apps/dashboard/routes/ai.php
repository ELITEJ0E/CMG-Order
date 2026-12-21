<?php

use App\Http\Controllers\AiData\CardsController;
use App\Http\Controllers\AiData\MaskingController;
use App\Http\Controllers\AiData\OpenApiController;
use App\Http\Middleware\AuthorizeAiDataGrant;
use App\Http\Middleware\ThrottleAiData;
use Illuminate\Support\Facades\Route;

/*
 * /api/ai/v1: what the AI Engine reads while it answers a Question or writes
 * a Daily Brief (ADR-042). No session and no CSRF: every request carries a
 * data grant as its bearer, and the grant names the Tenant.
 */
Route::middleware([AuthorizeAiDataGrant::class, ThrottleAiData::class])->group(function () {
    Route::post('masking/prepare', [MaskingController::class, 'prepare'])->name('ai.masking.prepare');
    Route::get('masking/map', [MaskingController::class, 'map'])->name('ai.masking.map');

    Route::get('openapi.json', OpenApiController::class)->name('ai.openapi');
    Route::post('cards/batch', [CardsController::class, 'batch'])->name('ai.cards.batch');
    Route::get('cards/{card}', [CardsController::class, 'show'])->name('ai.cards.show');
});
