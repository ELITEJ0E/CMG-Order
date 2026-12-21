<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Split bills (B10).
     *
     * The split lives in the order's document only, as rounds do. A payment names the split part it pays and may carry
     * its own e-receipt token, unique across Tenants as an order's is (the token is the e-receipt's only key). A receipt
     * email may be one payment's receipt.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->uuid('part_id')->nullable();
            $table->string('receipt_token', 32)->nullable()->unique();
        });

        Schema::table('receipt_emails', function (Blueprint $table) {
            // The payment whose receipt it is; null for the order's own.
            $table->uuid('payment_id')->nullable();
        });

        // Orders from before B10 have no split; their payments no part or token, their receipts no payment.
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document || jsonb_build_object(
                'split', null,
                'payments', COALESCE((
                    SELECT jsonb_agg(payment || jsonb_build_object('part_id', null, 'receipt_token', null) ORDER BY position)
                    FROM jsonb_array_elements(document->'payments') WITH ORDINALITY AS payments(payment, position)
                ), '[]'::jsonb),
                'receipts', COALESCE((
                    SELECT jsonb_agg(receipt || jsonb_build_object('payment_id', null) ORDER BY position)
                    FROM jsonb_array_elements(document->'receipts') WITH ORDINALITY AS receipts(receipt, position)
                ), '[]'::jsonb)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE orders SET document = (document - 'split') || jsonb_build_object(
                'payments', COALESCE((
                    SELECT jsonb_agg(payment - 'part_id' - 'receipt_token' ORDER BY position)
                    FROM jsonb_array_elements(document->'payments') WITH ORDINALITY AS payments(payment, position)
                ), '[]'::jsonb),
                'receipts', COALESCE((
                    SELECT jsonb_agg(receipt - 'payment_id' ORDER BY position)
                    FROM jsonb_array_elements(document->'receipts') WITH ORDINALITY AS receipts(receipt, position)
                ), '[]'::jsonb)
            )
            SQL);
        Schema::table('receipt_emails', function (Blueprint $table) {
            $table->dropColumn('payment_id');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['receipt_token']);
            $table->dropColumn(['part_id', 'receipt_token']);
        });
    }
};
