<?php

use App\Http\Receipts\ShowReceipt;
use App\Http\Receipts\ShowTaxInvoice;
use Illuminate\Support\Facades\Route;

// The e-receipt page the receipt's QR opens (B6): no sign-in, the token is the key. Throttled per address.
Route::get('r/{token}', ShowReceipt::class)->where('token', '[0-9a-f]{32}')->name('receipts.show');

// The buyer's copy of a tax invoice or refund note (B14a): no sign-in, the token is the key.
Route::get('i/{token}', ShowTaxInvoice::class)->where('token', '[0-9a-f]{32}')->name('tax-invoices.show');
