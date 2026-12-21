<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Order Payments: how a POS Order was paid, as POS or the Mini Program Backend sent it on `OrderCompleted`
     * (`payments`, POS contract v0.8). A newer `order_version` replaces them, as it does the lines; the earlier ones
     * stay in its event. Nothing to fill: no event sent them before.
     */
    public function up(): void
    {
        Schema::create('pos_order_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('pos_order_id', 100);
            // Its place in the order's `payments`, from 1.
            $table->unsignedSmallInteger('position');
            // A PaymentMethod: cash, ewallet, card, cash_voucher, duitnow, loyalty or other.
            $table->string('method', 30);
            // Who carried it, as sent (TNG eWallet, VISA, Maybank); null when it has none, as for cash.
            $table->string('provider', 100)->nullable();
            // What it paid towards the order, after any change given, in the order's currency's sen.
            $table->unsignedBigInteger('amount');

            $table->unique(['tenant_id', 'pos_order_id', 'position']);
            $table->foreign(['tenant_id', 'pos_order_id'])->references(['tenant_id', 'pos_order_id'])->on('pos_orders');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_order_payments');
    }
};
