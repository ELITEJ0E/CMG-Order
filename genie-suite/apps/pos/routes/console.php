<?php

use App\Console\ConsolidateEinvoices;
use App\Console\SweepCdpOutbox;
use App\Console\SweepEinvoiceOutbox;
use App\Models\CdpOutboxRow;
use App\Models\Change;
use App\Models\DevicePairing;
use App\Models\EinvoiceOutboxRow;
use App\Models\IdempotencyKey;
use App\Models\TaxInvoice;
use Illuminate\Database\Console\PruneCommand;
use Illuminate\Support\Facades\Schedule;

/*
 * The schedule. The app's commands are classes, listed in bootstrap/app.php.
 */

// Answers kept for retries (72 hours, plan C7), pairing codes a week past their expiry, change feed entries after
// 14 days (a device away longer starts again from a snapshot, ADR-050), events the CDP has after 30 days (B11), tax
// invoices 7 years after the end of the year they were issued in, withdrawn and declined requests after 30 days, and
// the e-invoice outbox's done rows after 30 days (B14a, B14c).
Schedule::command(PruneCommand::class, ['--model' => [IdempotencyKey::class, DevicePairing::class, Change::class, CdpOutboxRow::class, TaxInvoice::class, EinvoiceOutboxRow::class]])->daily();

// Events due to the CDP that no command sent since, and parked ones tried again hourly (B11).
Schedule::command(SweepCdpOutbox::class)->everyMinute()->withoutOverlapping();

// Tax invoices due to LHDN that no command sent since, polls due, and parked ones tried again hourly (B14a).
Schedule::command(SweepEinvoiceOutbox::class)->everyMinute()->withoutOverlapping();

// The general-public e-invoices due, and in the first seven days of a month last month's consolidated e-invoices, per
// supplier (B14c): hourly at :20, Malaysian time, so an outlet whose last day closes late waits an hour, not a day.
Schedule::command(ConsolidateEinvoices::class)->hourlyAt(20)->timezone('Asia/Kuala_Lumpur')->withoutOverlapping();
