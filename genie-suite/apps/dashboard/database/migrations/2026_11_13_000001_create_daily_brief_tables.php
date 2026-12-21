<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Daily Business Brief from the AI Engine (/business-brief/generate):
 * every call, then each successful brief and its items. The Dashboard shows
 * only a Tenant's latest brief; older ones stay for the record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_brief_api_calls', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->string('trigger_type', 16)->default('manual');
            $table->date('closing_date');
            $table->json('request_payload');
            $table->integer('status_code')->nullable();
            $table->boolean('success')->default(false);
            $table->string('error_message', 1024)->nullable();
            $table->json('response_payload')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'started_at']);
        });

        Schema::create('daily_briefs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('daily_brief_api_call_id')->unique();
            $table->foreign('daily_brief_api_call_id')->references('id')->on('daily_brief_api_calls')->cascadeOnDelete();
            $table->bigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->date('closing_date');
            $table->text('headline');
            $table->timestampsTz();

            // The latest brief: a Tenant's newest closing date, then its newest generation.
            $table->index(['tenant_id', 'closing_date', 'id']);
        });

        Schema::create('daily_brief_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('daily_brief_id');
            $table->foreign('daily_brief_id')->references('id')->on('daily_briefs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('text', 255);
            $table->string('status', 16);
            $table->text('context');
            $table->timestampsTz();

            $table->unique(['daily_brief_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_brief_items');
        Schema::dropIfExists('daily_briefs');
        Schema::dropIfExists('daily_brief_api_calls');
    }
};
