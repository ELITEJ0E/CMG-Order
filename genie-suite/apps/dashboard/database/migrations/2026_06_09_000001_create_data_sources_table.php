<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('data_sources', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->string('source_system', 255)->nullable();
            $table->string('source_type', 255)->nullable();
            $table->string('connector_version', 255)->nullable();
            $table->string('connection_name', 255)->nullable();
            $table->string('status', 255)->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();

        });
    }

    public function down()
    {
        Schema::dropIfExists('data_sources');
    }
};
