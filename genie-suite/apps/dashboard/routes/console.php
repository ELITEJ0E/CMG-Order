<?php

use App\Models\AiDataGrant;
use App\Models\WorkbookExport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The nightly Syncs and batch build are the data pipeline's runner's own (data-pipeline/runner/nightly.py).

// Excel exports, with their files, once they have had their day (WorkbookExport), and data
// grants a day after they expired (AiDataGrant): one is left by every Question and Daily Brief.
Schedule::command('model:prune', ['--model' => [WorkbookExport::class, AiDataGrant::class]])->hourly()->onOneServer();
