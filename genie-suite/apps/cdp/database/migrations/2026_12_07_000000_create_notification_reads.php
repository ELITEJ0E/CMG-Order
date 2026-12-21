<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The top bar's notifications (CDP prototype v1.1 `wireBell`): the alerts each person had in front of them when they
     * last opened the panel, per Tenant, so the bell's dot follows them from browser to browser. The alerts themselves
     * are worked out from the records each time, never stored: only their IDs are kept here.
     */
    public function up(): void
    {
        Schema::create('notification_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->jsonb('seen');
            $table->timestampTz('read_at');

            $table->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_reads');
    }
};
