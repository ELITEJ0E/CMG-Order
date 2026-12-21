<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each Order Line names the order version it came with (HITL 3 group A, A4): a newer version deletes the order's lines
 * and inserts its own, so the warehouse, which loads lines as they are written and never sees a delete, keeps only
 * the lines of each order's current version. The lines there now are their order's current version's.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('pos_order_lines', function (Blueprint $table) {
            $table->unsignedInteger('order_version')->nullable();
        });

        DB::connection($this->getConnection())->statement(<<<'SQL'
            update pos_order_lines
            set order_version = pos_orders.order_version
            from pos_orders
            where pos_orders.tenant_id = pos_order_lines.tenant_id and pos_orders.pos_order_id = pos_order_lines.pos_order_id
            SQL);

        Schema::connection($this->getConnection())->table('pos_order_lines', function (Blueprint $table) {
            $table->unsignedInteger('order_version')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('pos_order_lines', function (Blueprint $table) {
            $table->dropColumn('order_version');
        });
    }
};
