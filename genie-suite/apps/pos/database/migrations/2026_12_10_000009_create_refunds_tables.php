<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Voids, refunds and the order history (B8).
     *
     * A refund is final once made, like a payment: projected from the order's document (its `refunds`) for the drawer
     * and reports, filed under the business day it was made on, at the counter that made it, and placed in a Z-report
     * by the number of the change that made it. An order's commands keep the revision each made, so its ledger lists
     * them in the order they were applied.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('void_reason', 200)->nullable();
            // Σ what the refunds paid back (their amounts and cash rounding).
            $table->integer('refunded')->default(0);

            // The history: an outlet's orders, newest first.
            $table->index(['outlet_id', 'opened_at']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->uuid('order_id');
            // Made by the device (UUIDv7), unique within its order.
            $table->uuid('id');
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            // App\Domain\Refund\RefundKind: units of the order's lines (sale), or one payment (payment).
            $table->string('kind', 20);
            // [{line_id, quantity}]: empty for a payment refund.
            $table->jsonb('lines');
            // The refund's figures as the device showed them: null for a payment refund.
            $table->integer('gross')->nullable();
            $table->integer('discount')->nullable();
            $table->integer('net')->nullable();
            $table->integer('service_charge')->nullable();
            $table->integer('tax')->nullable();
            $table->integer('total')->nullable();
            // The sen of the order's money it settles, its cash parts' 5-sen rounding, and what was paid back.
            $table->integer('amount');
            $table->smallInteger('rounding');
            $table->integer('refunded');
            // Its parts: [{payment_id, tender, amount, rounding}].
            $table->jsonb('payments');
            $table->string('reason', 200);
            $table->uuid('staff_id');
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('refunded_at', 3);
            $table->date('business_date');
            $table->uuid('counter_id');
            $table->uuid('drawer_session_id')->nullable();
            $table->uuid('command_id');
            // The number of the outlet's change that made it: which Z-report counts it.
            $table->bigInteger('change_number');

            $table->primary(['order_id', 'id']);
            $table->index(['outlet_id', 'business_date']);
            $table->index('drawer_session_id');
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign(['tenant_id', 'drawer_session_id'])->references(['tenant_id', 'id'])->on('drawer_sessions');
        });

        Schema::table('commands', function (Blueprint $table) {
            // The order's revision an accepted order command made: its place in the order's ledger.
            $table->integer('order_revision')->nullable();
        });

        // Commands from before B8 take their place in the order they were received.
        DB::statement(<<<'SQL'
            UPDATE commands SET order_revision = ranked.revision
            FROM (
                SELECT id, row_number() OVER (PARTITION BY order_id ORDER BY received_at, sequence) AS revision
                FROM commands WHERE order_id IS NOT NULL AND status = 'accepted'
            ) AS ranked
            WHERE commands.id = ranked.id
            SQL);

        // Orders from before B8 have no void reason and no refunds.
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document || jsonb_build_object('void_reason', null, 'refunds', '[]'::jsonb)
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document - 'void_reason' - 'refunds'
            SQL);
        Schema::table('commands', function (Blueprint $table) {
            $table->dropColumn('order_revision');
        });
        Schema::dropIfExists('refunds');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['outlet_id', 'opened_at']);
            $table->dropColumn(['void_reason', 'refunded']);
        });
    }
};
