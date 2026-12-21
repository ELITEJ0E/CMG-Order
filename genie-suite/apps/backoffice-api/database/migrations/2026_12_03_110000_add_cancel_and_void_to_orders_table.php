<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff close an order in the portal: cancel a placed (unpaid) one, or void a
 * paid one that shouldn't count. `orders.status` gains `cancelled` and `voided`
 * (Genie\Shared\Enums\OrderStatus), both final.
 *
 *   cancelled_at  when it was cancelled
 *   voided_at     when it was voided (the OrderVoided event's `occurred_at`)
 *   closed_by     the portal user who cancelled or voided it; null once they are deleted
 *   close_reason  the reason they gave
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('paid_at');
            $table->timestamp('voided_at')->nullable()->after('cancelled_at');
            $table->foreignId('closed_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
            $table->string('close_reason', 255)->nullable()->after('closed_by');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['cancelled_at', 'voided_at', 'close_reason']);
        });
    }
};
