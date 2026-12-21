<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A Tenant's outlets and the counters in each. A child row names its Tenant too, and its foreign keys include it,
     * so the database itself keeps every row with its own Tenant's parents.
     */
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            // The outlet_id the CDP and the data pipeline see.
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('timezone', 64)->default('Asia/Kuala_Lumpur');
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('counters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->string('name', 100);
            // Order numbers are made per counter from it (B5), so two counters never take the same one offline.
            $table->smallInteger('number');
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['outlet_id', 'number']);
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counters');
        Schema::dropIfExists('outlets');
    }
};
