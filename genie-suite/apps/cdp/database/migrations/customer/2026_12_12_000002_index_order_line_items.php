<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The voucher builder's Eligible Items (KnownItems, voucher builder V5) read a Tenant's distinct items and each one's
 * category from its order lines: this index lets them step from one item to the next, a few reads an item, rather
 * than read every line.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('pos_order_lines', function (Blueprint $table) {
            $table->index(['tenant_id', 'item_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('pos_order_lines', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'item_id', 'category_id']);
        });
    }
};
