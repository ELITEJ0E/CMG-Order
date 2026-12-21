<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The points Genie's CDP holds on mini program orders (POST /points/reservations),
 * one row per reservation: listed on the order's OrderCompleted once it is paid,
 * which spends them, or released (DELETE) until the CDP answers. Its own outbox
 * for the releases (App\Orders\OrderPoints).
 *
 *   order_id         the order; null when the order was never stored (refused or
 *                    failed after the hold), whose hold is only released
 *   order_uuid       the order's ID as held (lowercase)
 *   tenant_id        the CDP Tenant that holds them
 *   reservation_id   the CDP's ID for the hold
 *   points, discount, amount_due   as the CDP held them; money in sen
 *   held_until       when the CDP frees them by itself
 *   status           App\Cdp\PointsHoldStatus: held, spent, releasing, released, expired
 *   release_reason   why it was released: not_stored, refused, lost_race; later
 *                    payment_failed, cancelled
 *   attempts, last_error, next_attempt_at   the release's tries, as `cdp_events`
 *
 * An outbox, like `cdp_events`: no soft deletes. It keeps its order (no cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('points_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->foreignId('order_id')->nullable()->constrained('orders');
            $table->uuid('order_uuid');
            $table->string('tenant_id', 32);
            $table->string('member_id', 64);
            $table->uuid('reservation_id')->unique();
            $table->unsignedInteger('points');
            $table->unsignedBigInteger('discount');
            $table->unsignedBigInteger('amount_due');
            $table->timestamp('held_until');
            $table->string('status', 20);
            $table->string('release_reason', 30)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->json('last_error')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('points_holds');
    }
};
