<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Home's Jump Back In (HITL 3 group A, A5): the Campaigns, Vouchers and Segments each person opened last, per
     * Tenant, so it follows them from browser to browser. One row a record, its time moved on at each opening; the
     * newest 20 a person are kept. Only the record's ID: its name is read when Home shows it.
     */
    public function up(): void
    {
        Schema::create('recent_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->unsignedBigInteger('record_id');
            $table->timestampTz('opened_at');

            $table->unique(['tenant_id', 'user_id', 'type', 'record_id']);
            $table->index(['tenant_id', 'user_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recent_records');
    }
};
