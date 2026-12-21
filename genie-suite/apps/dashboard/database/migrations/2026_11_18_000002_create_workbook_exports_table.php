<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One Export as Excel (step 13): built on the `exports` queue, then
 * downloaded by the user who asked for it. Keyed by a uuid, so an export's
 * address can't be guessed from another's. Pruned with its file after
 * config('dashboard.export.keep_hours').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workbook_exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The Tenant whose figures it holds.
            $table->bigInteger('tenant_id')->nullable();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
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
