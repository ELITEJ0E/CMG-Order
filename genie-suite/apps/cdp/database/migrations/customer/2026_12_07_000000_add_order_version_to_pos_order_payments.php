<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each Order Payment names the order version it came with (CDP v1.1 gaps W6, a Member's Preferred Payment), as Order
 * Lines do: a newer version deletes the order's payments and inserts its own, so the warehouse, which loads payments
 * as they are written and never sees a delete, keeps only those of each order's current version. The payments there
 * now are their order's current version's.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('pos_order_payments', function (Blueprint $table) {
            $table->unsignedInteger('order_version')->nullable();
        });

        DB::connection($this->getConnection())->statement(<<<'SQL'
            update pos_order_payments
            set order_version = pos_orders.order_version
            from pos_orders
            where pos_orders.tenant_id = pos_order_payments.tenant_id
                and pos_orders.pos_order_id = pos_order_payments.pos_order_id
            SQL);

        Schema::connection($this->getConnection())->table('pos_order_payments', function (Blueprint $table) {
            $table->unsignedInteger('order_version')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('pos_order_payments', function (Blueprint $table) {
            $table->dropColumn('order_version');
        });
    }
};
