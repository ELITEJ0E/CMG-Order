<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The pipeline's reads (B13): each outlet's orders and refunds after a cursor, in the order of the outlet's change
     * numbers.
     *
     * `orders.last_change` is the number of the outlet's change that last wrote the order (App\Sync\OrderStore). The
     * numbers commit in order (ADR-050, ChangeFeed::append), and every write of an order is one change, so it is an
     * exact cursor per outlet: a reader past n never later finds an order written at or below n it has not seen.
     * Refunds are only inserted, each with its change's number already (`change_number`).
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->bigInteger('last_change')->nullable();
        });

        // The last change of each order still in the feed; one whose changes were pruned has its closing change, and
        // one with neither 0. Any number at or below the outlet's head is right: a loader starts from 0.
        DB::statement(<<<'SQL'
            UPDATE orders SET last_change = COALESCE(
                (
                    SELECT max(changes.number) FROM changes
                    WHERE changes.outlet_id = orders.outlet_id AND changes.record_type = 'order' AND changes.record_id = orders.id
                ),
                orders.closed_change,
                0
            )
            SQL);

        Schema::table('orders', function (Blueprint $table) {
            $table->bigInteger('last_change')->nullable(false)->change();
            $table->index(['outlet_id', 'last_change']);
        });
        Schema::table('refunds', function (Blueprint $table) {
            $table->index(['outlet_id', 'change_number']);
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropIndex(['outlet_id', 'change_number']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['outlet_id', 'last_change']);
            $table->dropColumn('last_change');
        });
    }
};
