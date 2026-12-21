<?php

use App\Customer\Messaging\Http\IsmsDeliveryReportController;
use Illuminate\Support\Facades\Route;

// Gateways calling the Customer API (slice 9): no session and no service token; each checks its own secret.
Route::get('/sms/isms/status', IsmsDeliveryReportController::class)->name('webhooks.sms.isms.status');
