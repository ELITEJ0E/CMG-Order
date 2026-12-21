<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Genie POS integration (slice 5): the API's idempotency keys, the inbox of POS events, and the slim record of
     * every completed POS order (D7). POS IDs (orders, outlets, staff) are opaque strings.
     */
    public function up(): void
    {
        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('key');
            // sha256 of the method, path and body: the same key with another request is a conflict.
            $table->char('request_hash', 64);
            // Null while the first request is still running.
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('response_content_type')->nullable();
            $table->text('response_body')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('completed_at')->nullable();

            $table->unique(['tenant_id', 'key']);
            $table->index('created_at');
        });

        Schema::create('pos_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('event_id');
            $table->string('event_type', 50);
            $table->unsignedSmallInteger('event_version');
            $table->timestampTz('occurred_at');
            // The whole envelope, as delivered. Never deleted (2026-11-02): see PosEvent.
            $table->jsonb('payload');
            $table->string('status', 20);
            $table->string('failure', 50)->nullable();
            $table->text('failure_detail')->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();

            $table->unique(['tenant_id', 'event_id']);
            $table->index(['status', 'processed_at']);
        });

        Schema::create('pos_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('pos_order_id', 100);
            // Null for a Walk-in. An order with a Member is one of their Visits.
            $table->uuid('member_id')->nullable();
            $table->unsignedInteger('order_version');
            $table->string('outlet_id', 100);
            $table->date('business_date');
            $table->timestampTz('completed_at');
            $table->string('channel', 30);
            $table->string('order_type', 30);
            // totals.collected, in sen.
            $table->unsignedBigInteger('collected');
            $table->char('currency', 3);
            $table->boolean('captured_offline');
            $table->timestampTz('voided_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'pos_order_id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_orders');
        Schema::dropIfExists('pos_events');
        Schema::dropIfExists('api_idempotency_keys');
    }
};
