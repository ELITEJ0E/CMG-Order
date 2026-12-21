<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The top bar's Export as Excel (CDP prototype v1.1 `wireExport`; the Dashboard's `workbook_exports`): written on the
     * `exports` queue, then downloaded by the person who asked for it. Keyed by a uuid, so an export's address can't be
     * guessed from another's. Pruned with its file after config('cdp.export.keep_hours').
     */
    public function up(): void
    {
        Schema::create('workbook_exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The Tenant whose figures it holds.
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16);
            $table->string('filename');
            $table->string('path')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workbook_exports');
    }
};
