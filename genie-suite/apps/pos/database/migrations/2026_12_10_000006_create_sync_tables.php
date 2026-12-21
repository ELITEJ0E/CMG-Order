<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sync (ADR-050): the commands devices send, the orders they make, and each outlet's change feed.
     *
     * An order's `document` is its state as the reducer answers it (resources/contracts/sync/order.schema.json); its
     * other columns and its lines are a projection of it for queries and reports. Amounts are sen. Orders, lines and
     * commands are named by the UUIDv7 the device made.
     */
    public function up(): void
    {
        // A counter has one active device at most: two tills numbering the same counter's orders would collide.
        // Older duplicates are revoked first, keeping the latest paired.
        DB::statement(<<<'SQL'
            UPDATE devices SET revoked_at = now()
            WHERE revoked_at IS NULL AND id NOT IN (
                SELECT DISTINCT ON (counter_id) id FROM devices WHERE revoked_at IS NULL ORDER BY counter_id, paired_at DESC, id DESC
            )
            SQL);

        Schema::table('devices', function (Blueprint $table) {
            // The sequence of the last command the server took from the device (accepted or rejected).
            $table->bigInteger('last_sequence')->default(0);
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX devices_one_active_per_counter ON devices (counter_id) WHERE revoked_at IS NULL');

        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->uuid('device_id');
            $table->string('type', 20);
            $table->integer('number');
            $table->string('display_number', 20);
            $table->string('status', 20);
            $table->string('note', 500)->default('');
            $table->string('cancel_reason', 200)->nullable();
            // The device's figures, as the till showed them.
            $table->integer('gross');
            $table->integer('discount');
            $table->integer('net');
            $table->integer('service_charge');
            $table->integer('tax');
            $table->integer('total');
            $table->boolean('flagged')->default(false);
            $table->uuid('opened_by');
            $table->timestampTz('opened_at', 3);
            $table->timestampTz('held_at', 3)->nullable();
            $table->timestampTz('closed_at', 3)->nullable();
            $table->timestampTz('changed_at', 3);
            $table->integer('revision');
            $table->jsonb('document');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->index(['outlet_id', 'status']);
            $table->index(['counter_id', 'number']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign(['tenant_id', 'device_id'])->references(['tenant_id', 'id'])->on('devices');
            $table->foreign(['tenant_id', 'opened_by'])->references(['tenant_id', 'id'])->on('staff');
        });

        // Lines are named within their order: a device makes the ID, and a wrong one must not clash with another order's.
        Schema::create('order_lines', function (Blueprint $table) {
            $table->uuid('order_id');
            $table->uuid('id');
            $table->bigInteger('tenant_id');
            $table->integer('position');
            $table->uuid('item_id');
            $table->string('item_code', 20);
            $table->uuid('category_id');
            $table->string('name', 100);
            $table->integer('item_price');
            $table->integer('unit_price');
            $table->integer('quantity');
            $table->jsonb('options');
            $table->string('note', 200)->default('');
            $table->boolean('takeaway')->default(false);
            $table->string('status', 20);

            $table->primary(['order_id', 'id']);
            $table->index('item_id');
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'item_id'])->references(['tenant_id', 'id'])->on('items');
        });

        Schema::create('order_flags', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('tenant_id');
            $table->uuid('order_id');
            $table->uuid('command_id');
            $table->string('code', 50);
            $table->jsonb('detail');
            $table->timestampTz('created_at');

            $table->index('order_id');
            $table->index(['tenant_id', 'code']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        // Every command a device sent that took its sequence, accepted or rejected, as it was sent: the audit log.
        Schema::create('commands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('device_id');
            $table->uuid('outlet_id');
            $table->bigInteger('sequence');
            $table->string('type', 50)->nullable();
            $table->uuid('staff_id')->nullable();
            $table->timestampTz('occurred_at', 3)->nullable();
            $table->jsonb('envelope');
            $table->string('status', 20);
            $table->string('code', 50)->nullable();
            $table->string('message', 500)->nullable();
            $table->jsonb('problems')->nullable();
            // The order it named, if any; no key, as a refused command may name one there is not.
            $table->uuid('order_id')->nullable();
            $table->timestampTz('received_at', 3);

            $table->unique(['device_id', 'sequence']);
            $table->index('order_id');
            $table->foreign(['tenant_id', 'device_id'])->references(['tenant_id', 'id'])->on('devices');
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
        });

        // Each outlet's change feed: numbered from 1 with no gaps, the number taken from the outlet's counter row in
        // the transaction that makes the change, so a reader never sees a later number before an earlier one.
        Schema::create('change_counters', function (Blueprint $table) {
            $table->uuid('outlet_id')->primary();
            $table->bigInteger('tenant_id');
            $table->bigInteger('last_number')->default(0);

            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
        });

        Schema::create('changes', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->bigInteger('number');
            $table->string('record_type', 30);
            $table->uuid('record_id');
            $table->jsonb('document');
            $table->uuid('command_id')->nullable();
            $table->timestampTz('created_at', 3);

            $table->unique(['outlet_id', 'number']);
            $table->index('created_at');
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changes');
        Schema::dropIfExists('change_counters');
        Schema::dropIfExists('commands');
        Schema::dropIfExists('order_flags');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        DB::statement('DROP INDEX IF EXISTS devices_one_active_per_counter');
        Schema::table('devices', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
            $table->dropColumn('last_sequence');
        });
    }
};
