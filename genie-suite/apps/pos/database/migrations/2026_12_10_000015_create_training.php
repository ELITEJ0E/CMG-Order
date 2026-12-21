<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training mode (B15).
     *
     * A device's training session is its own record, started by `TrainingStarted` (with a manager's approval) and ended
     * by `TrainingEnded`; the device's open one is on its row (`devices.training_session_id`), the mode the reducers read
     * at each of its commands. The practice orders of a session live in their own ledger, `training_orders`, with their
     * document and a few columns and no projection rows: every reader of sales reads `orders` and the tables beside it,
     * so none can count practice. A change on the feed may be for one device only (`changes.visible_to_device_id`): a
     * training session's and a training order's are seen by their own device alone.
     */
    public function up(): void
    {
        Schema::create('training_sessions', function (Blueprint $table) {
            // Made by the device (UUIDv7).
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->uuid('device_id');
            $table->uuid('started_by');
            // The manager whose approval the start carried; null for a manager's own start, or none (then flagged).
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('started_at', 3);
            $table->timestampTz('ended_at', 3)->nullable();
            $table->uuid('ended_by')->nullable();
            $table->boolean('flagged')->default(false);
            $table->timestampTz('changed_at', 3);
            $table->integer('revision');
            $table->jsonb('document');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->index(['outlet_id', 'started_at']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign(['tenant_id', 'device_id'])->references(['tenant_id', 'id'])->on('devices');
            $table->foreign(['tenant_id', 'started_by'])->references(['tenant_id', 'id'])->on('staff');
            $table->foreign(['tenant_id', 'approved_by'])->references(['tenant_id', 'id'])->on('staff');
            $table->foreign(['tenant_id', 'ended_by'])->references(['tenant_id', 'id'])->on('staff');
        });

        Schema::table('devices', function (Blueprint $table) {
            // The device's open training session, if any: set and cleared with the session (App\Sync\TrainingStore).
            $table->uuid('training_session_id')->nullable();

            $table->foreign(['tenant_id', 'training_session_id'])->references(['tenant_id', 'id'])->on('training_sessions');
        });

        Schema::create('training_orders', function (Blueprint $table) {
            // Made by the device (UUIDv7), as a real order's.
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->uuid('device_id');
            $table->uuid('training_session_id');
            $table->string('type', 20);
            // The counter's practice series for the business day: TR-T1-0001.
            $table->integer('number');
            $table->string('display_number', 30);
            // For numbering and retention only: practice is filed under no business day.
            $table->date('business_date');
            $table->string('status', 30);
            $table->boolean('in_kitchen')->default(false);
            $table->bigInteger('total');
            $table->timestampTz('opened_at', 3);
            $table->timestampTz('closed_at', 3)->nullable();
            $table->timestampTz('changed_at', 3);
            $table->integer('revision');
            // The number of the outlet's change that last wrote it.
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
            // Null for a change every device of the outlet reads; else the one device that reads it (training).
            $table->uuid('visible_to_device_id')->nullable();

            $table->foreign(['tenant_id', 'visible_to_device_id'])->references(['tenant_id', 'id'])->on('devices');
        });

        // Orders from before B15 are real ones; the feed's past order changes too, so a device reading them finds the
        // same shape.
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document || '{"training_session_id": null}'::jsonb
            SQL);
        DB::statement(<<<'SQL'
            UPDATE changes SET document = document || '{"training_session_id": null}'::jsonb WHERE record_type = 'order'
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE changes SET document = document - 'training_session_id' WHERE record_type = 'order'
            SQL);
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document - 'training_session_id'
            SQL);
        // The feed's training changes go with their records.
        DB::table('changes')->whereNotNull('visible_to_device_id')->delete();
        Schema::table('changes', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'visible_to_device_id']);
            $table->dropColumn('visible_to_device_id');
        });
        Schema::dropIfExists('training_orders');
        // The device's key to its session first: the two tables point at each other.
        Schema::table('devices', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'training_session_id']);
            $table->dropColumn('training_session_id');
        });
        Schema::dropIfExists('training_sessions');
    }
};
