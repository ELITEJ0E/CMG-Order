<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mini program orders, priced by the API from the store's menu. Money is in sen.
 *
 *   uuid          the order's ID from the browser (the API's `order_id`), once per business
 *   number        the business's own order number: 1, 2, 3, ...
 *   status        Genie\Shared\Enums\OrderStatus (placed, paid)
 *   member_id     the CDP Member who placed it; null for a guest
 *   client_total  what the browser showed (lines + charges), kept to spot a mismatch
 *
 * Orders are records of money taken: their business, store and items are never
 * deleted from under them (no cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->foreignId('store_id')->constrained('stores');
            $table->uuid('uuid');
            $table->unsignedInteger('number');
            $table->string('service_type', 30)->nullable();
            $table->string('table_number', 20)->nullable();
            $table->string('payment_channel', 30)->nullable();
            $table->string('member_id', 64)->nullable();
            $table->string('status', 20)->default('placed');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('service_charge');
            $table->unsignedBigInteger('tax');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('client_total')->nullable();
            $table->timestamp('placed_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['business_id', 'uuid']);
            $table->unique(['business_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
