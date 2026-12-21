<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff record refunds of a paid order in the portal, in full or in part: money
 * they gave back themselves (Genie moves none). Each refund is told to the CDP
 * as its own OrderRefunded.
 *
 *   orders.refunded        sen, the sum of its refunds; `status` becomes `refunded`
 *                          when it reaches `total`
 *
 *   order_refunds          one per refund
 *     uuid                 the refund's ID (the portal's form makes it), the
 *                          OrderRefunded's key: a form posted twice records one
 *     amount               sen, what was given back
 *     reason               the reason staff gave
 *     method               `manual` (given back by hand); slice C adds `gateway`
 *     refunded_by          the portal user; null once they are deleted
 *     refunded_at          when
 *
 *   order_refund_lines     a refund by items: each line and how many of it, with
 *                          its share of the refund in sen (none for a refund by amount)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('refunded')->default(0)->after('total');
        });

        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders');
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('amount');
            $table->string('reason', 255);
            $table->string('method', 20);
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at');
            $table->timestamps();
            $table->softDeletes();

            $table->index('order_id');
        });

        Schema::create('order_refund_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_refund_id')->constrained('order_refunds')->cascadeOnDelete();
            $table->foreignId('order_line_id')->constrained('order_lines');
            $table->unsignedSmallInteger('qty');
            $table->unsignedBigInteger('amount');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_refund_lines');
        Schema::dropIfExists('order_refunds');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('refunded');
        });
    }
};
