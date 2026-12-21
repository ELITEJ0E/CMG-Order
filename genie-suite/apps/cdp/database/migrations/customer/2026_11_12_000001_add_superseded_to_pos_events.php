<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * A superseded POS Event: an `OrderCompleted` or `OrderVoided` that arrived when its order already had its
     * `order_version` or a newer one, so it changed nothing. It was marked `processed`, the same as an applied one;
     * now it says so, and which version superseded it.
     */
    public function up(): void
    {
        Schema::table('pos_events', function (Blueprint $table) {
            // The order's version when it arrived; set only on a superseded event.
            $table->unsignedInteger('superseded_by_version')->nullable()->after('failure_detail');
        });

        $this->fillSuperseded();
    }

    public function down(): void
    {
        DB::connection($this->connection)->table('pos_events')->where('status', 'superseded')->update(['status' => 'processed']);

        Schema::table('pos_events', function (Blueprint $table) {
            $table->dropColumn('superseded_by_version');
        });
    }

    /**
     * An event was superseded when an earlier completion or void of its order, processed in an earlier second, had
     * its version or a newer one: versions only go up, so the order had reached it already. `processed_at` keeps
     * whole seconds, so one superseded in the same second as the version that beat it stays `processed`: the fill
     * misses some, and never marks an applied event. Refunds leave the version alone and are never superseded.
     */
    private function fillSuperseded(): void
    {
        DB::connection($this->connection)->update(<<<'SQL'
            update pos_events event
            set status = 'superseded', superseded_by_version = earlier.version
            from (
                select later.id, max((before.payload->'data'->>'order_version')::int) as version
                from pos_events later
                join pos_events before
                    on before.tenant_id = later.tenant_id
                    and before.payload->'data'->>'pos_order_id' = later.payload->'data'->>'pos_order_id'
                    and before.event_type in ('OrderCompleted', 'OrderVoided')
                    and before.status = 'processed'
                    and before.processed_at < later.processed_at
                where later.event_type in ('OrderCompleted', 'OrderVoided') and later.status = 'processed'
                group by later.id
            ) earlier
            where event.id = earlier.id
                and earlier.version >= (event.payload->'data'->>'order_version')::int
            SQL);
    }
};
