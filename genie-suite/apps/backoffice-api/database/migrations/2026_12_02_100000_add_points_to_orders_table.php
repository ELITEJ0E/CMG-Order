<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Points as money off on an order (the CDP contract, §3.2), taken off the
 * subtotal before service charge and SST:
 *
 *   points_used      the points the CDP held for the order (0: none)
 *   points_discount  what they took off, in sen
 *
 * `total` = `subtotal` − `points_discount` + `service_charge` + `tax`. The hold
 * itself is a `points_holds` row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('points_used')->default(0)->after('subtotal');
            $table->unsignedBigInteger('points_discount')->default(0)->after('points_used');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['points_used', 'points_discount']);
        });
    }
};
