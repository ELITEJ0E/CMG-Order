<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insight_api_calls', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->nullable();
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->string('trigger_type', 32)->default('manual');
            $table->json('filters')->nullable();
            $table->integer('status_code')->nullable();
            $table->boolean('success')->default(false);
            $table->string('error_message', 1024)->nullable();
            $table->json('response_payload')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });

        Schema::create('insights', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('insight_api_call_id');
            $table->foreign('insight_api_call_id')->references('id')->on('insight_api_calls');
            $table->bigInteger('tenant_id')->nullable();
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->string('external_id', 255);
            $table->string('severity', 32);
            $table->text('headline');
            $table->text('subtext')->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });

        Schema::create('insight_details', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('insight_id');
            $table->foreign('insight_id')->references('id')->on('insights');
            $table->json('detail_payload');
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insight_details');
        Schema::dropIfExists('insights');
        Schema::dropIfExists('insight_api_calls');
    }
};
