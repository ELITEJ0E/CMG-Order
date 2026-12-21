<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Practice orders stay on the tablet (B15r; the user, 2026-12-14: "practice orders should live in POS app only, and
     * is able to be cleared").
     *
     * The server keeps training sessions (who trained, at which counter, when, on whose approval) and the device's mode
     * on its row, and refuses any order that names a session. B15's ledger of practice orders goes, with their commands
     * and their changes on the feed, and so does the per-device feed (`changes.visible_to_device_id`): a training
     * session's change is read by every device of the outlet from now on, as is every other.
     *
     * Deleting the practice orders' changes leaves gaps in an outlet's change numbers, so a device whose cursor is
     * behind one is answered `cursor_expired` and takes a snapshot. That is acceptable: no device in the field has rung
     * practice, and on the dev stack only if 000015 ran there and an order was rung. `orders.document` and
     * `changes.document` keep `training_session_id` (000015's backfill stands): the shared order document still has it,
     * null on the server.
     */
    public function up(): void
    {
        // The practice orders' commands: the ones that name one, as the order or as a merge's source.
        DB::statement(<<<'SQL'
            DELETE FROM commands
            WHERE order_id IN (SELECT id FROM training_orders) OR source_order_id IN (SELECT id FROM training_orders)
            SQL);
        // The practice orders' changes; the training sessions' stay.
        DB::table('changes')->where('record_type', 'order')->whereNotNull('visible_to_device_id')->delete();

        Schema::table('changes', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'visible_to_device_id']);
            $table->dropColumn('visible_to_device_id');
        });
        Schema::dropIfExists('training_orders');
    }

    /** The table and the column as 000015 made them, empty: nothing is restored. */
    public function down(): void
    {
        Schema::create('training_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->uuid('device_id');
            $table->uuid('training_session_id');
            $table->string('type', 20);
            $table->integer('number');
            $table->string('display_number', 30);
            $table->date('business_date');
            $table->string('status', 30);
            $table->boolean('in_kitchen')->default(false);
            $table->bigInteger('total');
            $table->timestampTz('opened_at', 3);
            $table->timestampTz('closed_at', 3)->nullable();
            $table->timestampTz('changed_at', 3);
            $table->integer('revision');
            $table->bigInteger('last_change');
            $table->jsonb('document');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->index(['device_id', 'status']);
            $table->index('training_session_id');
            $table->index(['counter_id', 'business_date', 'number']);
            $table->index('opened_at');
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign(['tenant_id', 'device_id'])->references(['tenant_id', 'id'])->on('devices');
            $table->foreign(['tenant_id', 'training_session_id'])->references(['tenant_id', 'id'])->on('training_sessions');
        });

        Schema::table('changes', function (Blueprint $table) {
            $table->uuid('visible_to_device_id')->nullable();

            $table->foreign(['tenant_id', 'visible_to_device_id'])->references(['tenant_id', 'id'])->on('devices');
        });
    }
};
