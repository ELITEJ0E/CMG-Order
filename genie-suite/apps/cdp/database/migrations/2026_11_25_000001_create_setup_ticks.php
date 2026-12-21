<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Setup Guide's steps a Tenant's staff marked done by hand or skipped (HITL 3 group A, A5). A step the records
     * show done needs no row; one row a step a Tenant, removed when it is unmarked.
     */
    public function up(): void
    {
        Schema::create('setup_ticks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->string('step', 20);
            $table->foreignId('ticked_by')->constrained('users');
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_ticks');
    }
};
