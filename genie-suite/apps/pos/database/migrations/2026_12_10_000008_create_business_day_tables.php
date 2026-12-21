<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The business day, the cash drawer, clock-in and the Z-report (B7).
     *
     * Business days, drawer sessions and clock entries keep their document as the reducers answer it (ADR-050), with
     * columns projected from it for queries. Orders and payments are filed under business days: an order under the
     * day it was opened (its number's day) and the day it was closed; a payment under the day it was taken, at the
     * counter that took it, and cash in that counter's drawer session.
     *
     * A Z-report counts the records that became final within its range of the outlet's change feed: each order,
     * payment and drawer session keeps the number of the change that made it final (`closed_change`,
     * `change_number`, `counted_change`). An issued Z-report is never changed: records that reach a closed day go in a
     * supplementary one, which `unreported_days` marks as due.
     */
    public function up(): void
    {
        Schema::create('business_days', function (Blueprint $table) {
            // A UUIDv5 of the outlet's ID and the date (App\Domain\BusinessDay\BusinessDay::idFor).
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->date('business_date');
            // open | closed (closing lasts only as long as the close's transaction).
            $table->string('status', 20);
            $table->uuid('opened_by');
            $table->timestampTz('opened_at', 3);
            $table->uuid('closed_by')->nullable();
            $table->timestampTz('closed_at', 3)->nullable();
            $table->boolean('flagged')->default(false);
            $table->timestampTz('changed_at', 3);
            $table->integer('revision');
            $table->jsonb('document');
            $table->timestampsTz();

            $table->unique(['outlet_id', 'business_date']);
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'opened_by'])->references(['tenant_id', 'id'])->on('staff');
            $table->foreign(['tenant_id', 'closed_by'])->references(['tenant_id', 'id'])->on('staff');
        });

        Schema::create('drawer_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->uuid('device_id');
            $table->date('business_date');
            // open | counted
            $table->string('status', 20);
            // Sen. expected = opening_float + floats_added + cash_sales − pickups − cash_refunds; variance = counted − expected.
            $table->integer('opening_float');
            $table->integer('floats_added');
            $table->integer('cash_sales');
            $table->integer('cash_refunds');
            $table->integer('pickups');
            $table->integer('expected');
            $table->integer('counted')->nullable();
            $table->integer('variance')->nullable();
            $table->string('variance_reason', 200)->nullable();
            $table->boolean('flagged')->default(false);
            $table->uuid('opened_by');
            $table->timestampTz('opened_at', 3);
            $table->uuid('counted_by')->nullable();
            $table->timestampTz('counted_at', 3)->nullable();
            // The number of the outlet's change that counted it: which Z-report counts it.
            $table->bigInteger('counted_change')->nullable();
            $table->timestampTz('changed_at', 3);
            $table->integer('revision');
            $table->jsonb('document');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->index(['outlet_id', 'business_date']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign(['tenant_id', 'device_id'])->references(['tenant_id', 'id'])->on('devices');
            $table->foreign(['tenant_id', 'opened_by'])->references(['tenant_id', 'id'])->on('staff');
            $table->foreign(['tenant_id', 'counted_by'])->references(['tenant_id', 'id'])->on('staff');
        });
        // A counter's drawer has one open session at most.
        DB::statement("CREATE UNIQUE INDEX drawer_sessions_one_open_per_counter ON drawer_sessions (counter_id) WHERE status = 'open'");

        // Each session's log, projected from its document: written again whole with it.
        Schema::create('drawer_movements', function (Blueprint $table) {
            $table->uuid('drawer_session_id');
            $table->uuid('command_id');
            $table->bigInteger('tenant_id');
            $table->integer('position');
            // App\Domain\Drawer\MovementKind; the amount is never negative.
            $table->string('kind', 20);
            $table->integer('amount');
            $table->string('reason', 200)->nullable();
            $table->uuid('staff_id');
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('occurred_at', 3);

            $table->primary(['drawer_session_id', 'command_id']);
            $table->foreign(['tenant_id', 'drawer_session_id'])->references(['tenant_id', 'id'])->on('drawer_sessions')->cascadeOnDelete();
        });

        Schema::create('clock_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->uuid('staff_id');
            $table->date('business_date');
            $table->timestampTz('clocked_in_at', 3);
            $table->timestampTz('clocked_out_at', 3)->nullable();
            $table->uuid('clocked_out_by')->nullable();
            $table->boolean('flagged')->default(false);
            $table->timestampTz('changed_at', 3);
            $table->integer('revision');
            $table->jsonb('document');
            $table->timestampsTz();

            $table->index(['outlet_id', 'business_date']);
            $table->index(['outlet_id', 'staff_id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign(['tenant_id', 'staff_id'])->references(['tenant_id', 'id'])->on('staff');
            $table->foreign(['tenant_id', 'clocked_out_by'])->references(['tenant_id', 'id'])->on('staff');
        });

        Schema::create('z_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('business_day_id');
            $table->date('business_date');
            // 1 for the close's; 2, 3, … for the supplementary ones. The number is Z-YYYYMMDD-nn.
            $table->smallInteger('sequence');
            $table->string('number', 20);
            $table->uuid('supplementary_of')->nullable();
            // The last change of the outlet's feed it counts: the next one of the day counts from there.
            $table->bigInteger('through_change');
            $table->uuid('closed_by')->nullable();
            $table->timestampTz('issued_at', 3);
            // The document as issued (resources/contracts/reports/z-report.schema.json): never changed, so kept as
            // its text (json, not jsonb), every key where it was issued.
            $table->json('document');
            $table->timestampTz('created_at', 3);

            $table->unique(['business_day_id', 'sequence']);
            $table->index(['outlet_id', 'business_date']);
            $table->foreign(['tenant_id', 'business_day_id'])->references(['tenant_id', 'id'])->on('business_days');
            $table->foreign(['tenant_id', 'closed_by'])->references(['tenant_id', 'id'])->on('staff');
        });

        // Once the table has its primary key.
        Schema::table('z_reports', function (Blueprint $table) {
            $table->foreign('supplementary_of')->references('id')->on('z_reports');
        });

        // A closed day that records reached after its last Z-report: a supplementary one is due.
        Schema::create('unreported_days', function (Blueprint $table) {
            $table->uuid('business_day_id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');

            $table->index('outlet_id');
            $table->foreign(['tenant_id', 'business_day_id'])->references(['tenant_id', 'id'])->on('business_days')->cascadeOnDelete();
        });

        Schema::table('orders', function (Blueprint $table) {
            // The day it was opened on (its number is unique in it), and the day it was completed or cancelled on.
            $table->date('business_date')->nullable();
            $table->date('closed_business_date')->nullable();
            // The number of the outlet's change that closed it: which Z-report counts it.
            $table->bigInteger('closed_change')->nullable();

            $table->dropIndex(['counter_id', 'number']);
            $table->index(['counter_id', 'business_date', 'number']);
            $table->index(['outlet_id', 'closed_business_date']);
            $table->index(['outlet_id', 'business_date']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->date('business_date')->nullable();
            $table->uuid('counter_id')->nullable();
            $table->uuid('drawer_session_id')->nullable();
            // The number of the outlet's change that took it: which Z-report counts it.
            $table->bigInteger('change_number')->nullable();

            $table->index('business_date');
            $table->index('drawer_session_id');
        });

        // Orders and payments from before B7 are filed under the outlet's date of when they happened.
        DB::statement(<<<'SQL'
            UPDATE orders SET
                business_date = (orders.opened_at AT TIME ZONE outlets.timezone)::date,
                closed_business_date = CASE WHEN orders.closed_at IS NULL THEN NULL ELSE (orders.closed_at AT TIME ZONE outlets.timezone)::date END,
                closed_change = CASE WHEN orders.closed_at IS NULL THEN NULL ELSE 0 END
            FROM outlets WHERE outlets.id = orders.outlet_id
            SQL);
        DB::statement(<<<'SQL'
            UPDATE payments SET
                business_date = (payments.taken_at AT TIME ZONE outlets.timezone)::date,
                counter_id = orders.counter_id,
                change_number = 0
            FROM orders JOIN outlets ON outlets.id = orders.outlet_id WHERE orders.id = payments.order_id
            SQL);
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document
                || jsonb_build_object('business_date', business_date::text, 'closed_business_date', closed_business_date::text)
                || jsonb_build_object('payments', (
                    SELECT coalesce(jsonb_agg(payment || jsonb_build_object(
                        'business_date', coalesce(payments.business_date, orders.business_date)::text,
                        'counter_id', coalesce(payments.counter_id, orders.counter_id),
                        'drawer_session_id', null
                    ) ORDER BY position), '[]'::jsonb)
                    FROM jsonb_array_elements(orders.document->'payments') WITH ORDINALITY AS given(payment, position)
                    LEFT JOIN payments ON payments.order_id = orders.id AND payments.id = (payment->>'id')::uuid
                ))
            SQL);

        Schema::table('orders', function (Blueprint $table) {
            $table->date('business_date')->nullable(false)->change();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->date('business_date')->nullable(false)->change();
            $table->uuid('counter_id')->nullable(false)->change();
            $table->bigInteger('change_number')->nullable(false)->change();
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign(['tenant_id', 'drawer_session_id'])->references(['tenant_id', 'id'])->on('drawer_sessions');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'counter_id']);
            $table->dropForeign(['tenant_id', 'drawer_session_id']);
            $table->dropIndex(['business_date']);
            $table->dropIndex(['drawer_session_id']);
            $table->dropColumn(['business_date', 'counter_id', 'drawer_session_id', 'change_number']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['counter_id', 'business_date', 'number']);
            $table->dropIndex(['outlet_id', 'closed_business_date']);
            $table->dropIndex(['outlet_id', 'business_date']);
            $table->index(['counter_id', 'number']);
            $table->dropColumn(['business_date', 'closed_business_date', 'closed_change']);
        });
        Schema::dropIfExists('unreported_days');
        Schema::dropIfExists('z_reports');
        Schema::dropIfExists('clock_entries');
        Schema::dropIfExists('drawer_movements');
        Schema::dropIfExists('drawer_sessions');
        Schema::dropIfExists('business_days');
    }
};
