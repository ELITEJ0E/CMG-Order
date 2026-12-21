<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The CSV import flow was archived (git tag archive/csv-import); its tables and data sources go with it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('import_run_logs');
        Schema::dropIfExists('import_runs');

        DB::table('data_sources')->where('source_system', 'csv')->delete();
    }
};
