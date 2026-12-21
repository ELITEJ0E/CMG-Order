<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Queue, the kitchen and 86 (B12a).
     *
     * Each kitchen round has a kitchen status (new, preparing, ready, collected) and when it reached it; Ready serves the
     * round's lines. An order still in the kitchen (`in_kitchen`: a round not collected, on an order not cancelled,
     * voided or merged) is in the change feed's snapshot and blocks the day's close, a paid takeaway included. An 86
     * from the till records who made it.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Written with the document (App\Sync\OrderStore) from Order::inKitchen().
            $table->boolean('in_kitchen')->default(false);
        });
        // The snapshot's and the end of day's orders still in the kitchen.
        DB::statement('CREATE INDEX orders_in_kitchen_index ON orders (outlet_id) WHERE in_kitchen');

        Schema::table('item_availability', function (Blueprint $table) {
            // The staff member who switched it at the till; null for the Back Office's writes.
            $table->uuid('changed_by')->nullable();
            $table->foreign(['tenant_id', 'changed_by'])->references(['tenant_id', 'id'])->on('staff');
        });

        // Rounds sent before B12a are history: collected, so they fill no Queue and block no close; their sent lines
        // are served. The feed's past order changes from B9 on too, so a device reading them finds the same shape.
        foreach (['orders' => "document->'rounds' IS NOT NULL", 'changes' => "record_type = 'order' AND document->'rounds' IS NOT NULL"] as $table => $where) {
            DB::statement(<<<SQL
                UPDATE {$table} SET document = document || jsonb_build_object(
                    'rounds', COALESCE((
                        SELECT jsonb_agg(round || jsonb_build_object('status', 'collected', 'status_at', round->'sent_at') ORDER BY position)
                        FROM jsonb_array_elements(document->'rounds') WITH ORDINALITY AS rounds(round, position)
                    ), '[]'::jsonb),
                    'lines', COALESCE((
                        SELECT jsonb_agg(
                            CASE WHEN line->>'status' = 'sent' THEN line || '{"status": "served"}'::jsonb ELSE line END
                            ORDER BY position
                        )
                        FROM jsonb_array_elements(document->'lines') WITH ORDINALITY AS lines(line, position)
                    ), '[]'::jsonb)
                )
                WHERE {$where}
                SQL);
        }
        DB::table('order_lines')->where('status', 'sent')->update(['status' => 'served']);
    }

    public function down(): void
    {
        // Served lines stay served: a status B9 already had.
        foreach (['orders' => "document->'rounds' IS NOT NULL", 'changes' => "record_type = 'order' AND document->'rounds' IS NOT NULL"] as $table => $where) {
            DB::statement(<<<SQL
                UPDATE {$table} SET document = document || jsonb_build_object('rounds', COALESCE((
                    SELECT jsonb_agg(round - 'status' - 'status_at' ORDER BY position)
                    FROM jsonb_array_elements(document->'rounds') WITH ORDINALITY AS rounds(round, position)
                ), '[]'::jsonb))
                WHERE {$where}
                SQL);
        }
        Schema::table('item_availability', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'changed_by']);
            $table->dropColumn('changed_by');
        });
        DB::statement('DROP INDEX orders_in_kitchen_index');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('in_kitchen');
        });
    }
};
