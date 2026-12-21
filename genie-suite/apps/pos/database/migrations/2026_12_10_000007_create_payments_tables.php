<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payments, discounts and receipts (B6). The order's document stays the record (ADR-050); these are its projection
     * for the Back Office and reports: each discount as sold, each payment as taken, the cash rounding and what was
     * collected, who closed it, and its e-receipt token. Payments are final once taken: their rows are only ever added.
     *
     * An email receipt's address is kept here only until the mail is sent (PDPA): never in the order's document, its
     * change feed or the stored command.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Σ the cash payments' 5-sen rounding, and Σ what the payments collected (their amounts and rounding).
            $table->integer('rounding')->default(0);
            $table->integer('paid')->default(0);
            // The e-receipt's token (/r/{token}): 128 random bits the device made, as 32 hex characters.
            $table->string('receipt_token', 32)->nullable()->unique();
            $table->uuid('closed_by')->nullable();

            $table->foreign(['tenant_id', 'closed_by'])->references(['tenant_id', 'id'])->on('staff');
        });

        Schema::table('order_lines', function (Blueprint $table) {
            // The item discount pinned to the line.
            $table->uuid('discount_id')->nullable();
        });

        Schema::create('order_discounts', function (Blueprint $table) {
            $table->uuid('order_id');
            $table->uuid('discount_id');
            $table->bigInteger('tenant_id');
            $table->integer('position');
            // As sold: the device's catalogue's code, name and terms.
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('level', 10);
            $table->smallInteger('percent_bp')->nullable();
            $table->integer('amount')->nullable();
            $table->integer('cap')->nullable();
            $table->uuid('category_id')->nullable();
            // What it takes off the bill, and from which line (an item discount's).
            $table->integer('taken');
            $table->uuid('line_id')->nullable();

            $table->primary(['order_id', 'discount_id']);
            $table->index('discount_id');
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'discount_id'])->references(['tenant_id', 'id'])->on('discounts');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('order_id');
            // Made by the device (UUIDv7), unique within its order.
            $table->uuid('id');
            $table->bigInteger('tenant_id');
            // App\Domain\Payment\Tender.
            $table->string('tender', 20);
            // The sen of the bill it settles; cash's rounding on it; cash received and change.
            $table->integer('amount');
            $table->smallInteger('rounding');
            $table->integer('received')->nullable();
            $table->integer('change')->nullable();
            // Taken with the terminal or the provider unreachable, with the reason given.
            $table->boolean('offline');
            $table->string('reason', 200)->nullable();
            // The card type or e-wallet, and what the terminal, provider or slip said.
            $table->string('provider', 50)->nullable();
            $table->string('approval_code', 20)->nullable();
            $table->string('trace_number', 20)->nullable();
            $table->string('reference', 64)->nullable();
            $table->uuid('staff_id');
            $table->timestampTz('taken_at', 3);

            $table->primary(['order_id', 'id']);
            $table->index(['tenant_id', 'taken_at']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'staff_id'])->references(['tenant_id', 'id'])->on('staff');
        });

        Schema::create('receipt_emails', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('tenant_id');
            $table->uuid('order_id');
            // The ReceiptRequested command that asked for it: one mail per command, however often it is sent.
            $table->uuid('command_id')->unique();
            // Encrypted, and cleared once the mail is sent or has failed for good.
            $table->text('address')->nullable();
            // App\Receipts\ReceiptEmailStatus.
            $table->string('status', 20);
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_emails');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_discounts');
        Schema::table('order_lines', function (Blueprint $table) {
            $table->dropColumn('discount_id');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'closed_by']);
            $table->dropUnique(['receipt_token']);
            $table->dropColumn(['rounding', 'paid', 'receipt_token', 'closed_by']);
        });
    }
};
