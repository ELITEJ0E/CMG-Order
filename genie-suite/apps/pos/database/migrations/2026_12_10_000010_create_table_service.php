<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables and dine-in (B9).
     *
     * A dine-in order is at a table of its outlet, with its guests, its kitchen rounds and its Bill state; a table's
     * own state (free, seated, billed) is derived from the open orders on it, never stored. A merged-away order names
     * the order it went to. A table lease is a device's short, advisory hold on a table it is serving online.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('table_id')->nullable();
            // Summed on a merge, so it may pass a table's 99 seats.
            $table->smallInteger('guests')->nullable();
            $table->timestampTz('seated_at', 3)->nullable();
            $table->timestampTz('bill_printed_at', 3)->nullable();
            $table->uuid('bill_printed_by')->nullable();
            $table->uuid('merged_into')->nullable();
            // A merge keeps both tables' notes, one per line, so a note may pass OrderNoteSet's 500 characters.
            $table->text('note')->default('')->change();

            $table->foreign(['tenant_id', 'table_id'])->references(['tenant_id', 'id'])->on('tables');
        });

        // The open orders on a table (App\Sync\DatabaseContext::tableTaken), and so the floor's state.
        DB::statement("CREATE INDEX orders_open_tables_index ON orders (outlet_id, table_id) WHERE status = 'open'");

        Schema::table('order_lines', function (Blueprint $table) {
            // The kitchen round that sent it.
            $table->uuid('round_id')->nullable();
            $table->string('void_reason', 200)->nullable();
        });

        Schema::table('commands', function (Blueprint $table) {
            // A merge's second order, the one merged away, and its revision the merge made: its ledger lists the merge.
            $table->uuid('source_order_id')->nullable();
            $table->integer('source_order_revision')->nullable();
            $table->index('source_order_id');
        });

        // The till's floor editor saves a whole floor at once, names swapped between tables included: a name is unique
        // in the outlet when the save commits (App\Catalog\FloorLayout), not after each row.
        foreach (['areas', 'tables'] as $floor) {
            DB::statement("ALTER TABLE {$floor} DROP CONSTRAINT {$floor}_outlet_id_name_unique");
            DB::statement("ALTER TABLE {$floor} ADD CONSTRAINT {$floor}_outlet_id_name_unique UNIQUE (outlet_id, name) DEFERRABLE INITIALLY IMMEDIATE");
        }

        Schema::create('table_leases', function (Blueprint $table) {
            // One lease per table: taking it overwrites an expired one.
            $table->uuid('table_id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('device_id');
            $table->uuid('staff_id')->nullable();
            $table->timestampTz('acquired_at', 3);
            $table->timestampTz('expires_at', 3);

            $table->index(['outlet_id', 'expires_at']);
            $table->foreign(['tenant_id', 'table_id'])->references(['tenant_id', 'id'])->on('tables')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'device_id'])->references(['tenant_id', 'id'])->on('devices')->cascadeOnDelete();
        });

        // Orders from before B9 are takeaways: no table, no rounds, no void on a line.
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document || jsonb_build_object(
                'table_id', null, 'guests', null, 'seated_at', null, 'rounds', '[]'::jsonb,
                'bill_printed_at', null, 'bill_printed_by', null, 'merged_into', null,
                'lines', COALESCE((
                    SELECT jsonb_agg(line || jsonb_build_object('round_id', null, 'void_reason', null) ORDER BY position)
                    FROM jsonb_array_elements(document->'lines') WITH ORDINALITY AS lines(line, position)
                ), '[]'::jsonb)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE orders SET document = (document - 'table_id' - 'guests' - 'seated_at' - 'rounds' - 'bill_printed_at'
                - 'bill_printed_by' - 'merged_into') || jsonb_build_object('lines', COALESCE((
                    SELECT jsonb_agg(line - 'round_id' - 'void_reason' ORDER BY position)
                    FROM jsonb_array_elements(document->'lines') WITH ORDINALITY AS lines(line, position)
                ), '[]'::jsonb))
            SQL);
        Schema::dropIfExists('table_leases');
        foreach (['areas', 'tables'] as $floor) {
            DB::statement("ALTER TABLE {$floor} DROP CONSTRAINT {$floor}_outlet_id_name_unique");
            DB::statement("ALTER TABLE {$floor} ADD CONSTRAINT {$floor}_outlet_id_name_unique UNIQUE (outlet_id, name)");
        }
        Schema::table('commands', function (Blueprint $table) {
            $table->dropIndex(['source_order_id']);
            $table->dropColumn(['source_order_id', 'source_order_revision']);
        });
        Schema::table('order_lines', function (Blueprint $table) {
            $table->dropColumn(['round_id', 'void_reason']);
        });
        DB::statement('DROP INDEX orders_open_tables_index');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'table_id']);
            $table->dropColumn(['table_id', 'guests', 'seated_at', 'bill_printed_at', 'bill_printed_by', 'merged_into']);
            $table->string('note', 500)->default('')->change();
        });
    }
};
