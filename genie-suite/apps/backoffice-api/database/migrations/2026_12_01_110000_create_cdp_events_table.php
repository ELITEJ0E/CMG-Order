<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The events the API owes Genie's CDP (POST /events), written in the same
 * transaction as what they report, then delivered until the CDP answers for them
 * (App\Cdp\EventDelivery, `php artisan cdp:deliver`).
 *
 *   event_id         the event's own ID, the CDP's idempotency key: once per event
 *   tenant_id        the CDP Tenant it is sent to (the order's business's, when recorded)
 *   payload          the event exactly as sent, every time
 *   status           Genie\Shared\Enums\CdpEventStatus: pending, sent (accepted or duplicate), rejected
 *   attempts         tries so far
 *   last_error       why the last try did not send it: the CDP's code and errors, or its HTTP status
 *   next_attempt_at  when a pending event is due again
 *
 * An outbox, like `jobs`: no soft deletes. It keeps its order (no cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cdp_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('order_id')->constrained('orders');
            $table->string('tenant_id', 32);
            $table->string('event_type', 64);
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->json('last_error')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cdp_events');
    }
};
