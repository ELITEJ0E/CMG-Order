<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Syncs are runs in the data pipeline's database now (PipelineRun), queued for its runner: the Dashboard's own Sync
 * records and its data-sync queue's jobs go. Each Tenant's last refresh time is carried over to the pipeline's
 * database by hand, once (infra/staging/README.md, "Once: the deploy that adds the pipeline's runner").
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jobs')) {
            DB::table('jobs')->where('queue', 'data-sync')->delete();
        }

        Schema::dropIfExists('sync_runs');
    }

    public function down(): void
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

        DB::statement(
            "create unique index sync_runs_one_active_per_tenant on sync_runs (tenant_id) where status in ('queued', 'ingesting', 'transforming')"
        );
    }
};
