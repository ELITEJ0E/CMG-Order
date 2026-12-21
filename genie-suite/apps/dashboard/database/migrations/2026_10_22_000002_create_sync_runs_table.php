<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_runs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->string('trigger', 16);
            $table->string('status', 16);
            $table->string('step', 64)->nullable();
            $table->text('error')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('loaded_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'status', 'finished_at']);
        });

        // A Tenant has at most one Sync queued or running; a second request gets the running one.
        DB::statement(
            "create unique index sync_runs_one_active_per_tenant on sync_runs (tenant_id) where status in ('queued', 'ingesting', 'transforming')"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_runs');
    }
};
