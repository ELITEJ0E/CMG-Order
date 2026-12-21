<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consolidated monthly e-invoices and corrections (B14c).
     *
     * A sale nobody asked a tax invoice for goes into its outlet's consolidated e-invoice for the month, to General
     * Public: `consolidated_orders` says which invoice covers which order (one live invoice an order at most; a
     * cancelled invoice's rows are released, `released_at`, for the next build), `consolidated_refunds` which
     * consolidated refund note covers which sale refund. The Back Office cancels a document within 72 hours of
     * validation, or raises a credit note after; LHDN's word on a buyer's rejection request is kept. A supplier's sales
     * are e-invoiced from `einvoicing_from` on.
     */
    public function up(): void
    {
        Schema::create('consolidated_orders', function (Blueprint $table) {
            // The consolidated invoice.
            $table->uuid('tax_invoice_id');
            $table->bigInteger('tenant_id');
            $table->uuid('order_id');
            // Set when its invoice was cancelled: the order goes back to the next build.
            $table->timestampTz('released_at', 3)->nullable();

            $table->primary(['tax_invoice_id', 'order_id']);
            $table->index('order_id');
            $table->foreign(['tenant_id', 'tax_invoice_id'])->references(['tenant_id', 'id'])->on('tax_invoices')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders');
        });
        DB::statement('CREATE UNIQUE INDEX consolidated_orders_live_unique ON consolidated_orders (order_id) WHERE released_at IS NULL');

        Schema::create('consolidated_refunds', function (Blueprint $table) {
            // The consolidated refund note.
            $table->uuid('tax_invoice_id');
            $table->bigInteger('tenant_id');
            $table->uuid('order_id');
            $table->uuid('refund_id');
            $table->timestampTz('released_at', 3)->nullable();

            $table->primary(['tax_invoice_id', 'order_id', 'refund_id']);
            $table->index(['order_id', 'refund_id']);
            $table->foreign(['tenant_id', 'tax_invoice_id'])->references(['tenant_id', 'id'])->on('tax_invoices')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders');
            $table->foreign(['order_id', 'refund_id'])->references(['order_id', 'id'])->on('refunds');
        });
        DB::statement('CREATE UNIQUE INDEX consolidated_refunds_live_unique ON consolidated_refunds (order_id, refund_id) WHERE released_at IS NULL');

        Schema::table('tax_invoices', function (Blueprint $table) {
            // A consolidated document's month (its InvoicePeriod).
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            // A cancellation's or a credit note's, as the Back Office gave it (sent to LHDN with a cancel).
            $table->string('reason', 300)->nullable();
            // LHDN's word that the buyer asked for the document to be rejected.
            $table->timestampTz('rejection_requested_at', 3)->nullable();

            $table->index(['outlet_id', 'kind', 'period_start']);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            // The first business date its outlets' sales are e-invoiced: nothing before it is consolidated.
            $table->date('einvoicing_from')->nullable();
        });
        DB::statement(<<<'SQL'
            UPDATE suppliers SET einvoicing_from = (created_at AT TIME ZONE 'Asia/Kuala_Lumpur')::date WHERE einvoicing
            SQL);

        DB::statement("COMMENT ON COLUMN einvoice_outbox.action IS 'submit, poll, cancel, watch'");
    }

    public function down(): void
    {
        DB::statement('COMMENT ON COLUMN einvoice_outbox.action IS NULL');
        // The steps and documents only this slice makes go with it: cancels, watches, the consolidated and
        // general-public documents, their notes and every declined request.
        DB::table('einvoice_outbox')->whereIn('action', ['cancel', 'watch'])->delete();
        DB::table('consolidated_refunds')->delete();
        DB::table('consolidated_orders')->delete();
        DB::statement(<<<'SQL'
            DELETE FROM tax_invoices
            WHERE kind IN ('general_public_invoice', 'consolidated_invoice', 'consolidated_refund_note')
               OR references_id IN (SELECT id FROM tax_invoices WHERE kind IN ('general_public_invoice', 'consolidated_invoice'))
               OR status = 'declined'
            SQL);
        DB::table('changes')->where('record_type', 'tax_invoice')->whereRaw("document->>'status' = 'declined'")->delete();

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('einvoicing_from');
        });
        Schema::table('tax_invoices', function (Blueprint $table) {
            $table->dropIndex(['outlet_id', 'kind', 'period_start']);
            $table->dropColumn(['period_start', 'period_end', 'reason', 'rejection_requested_at']);
        });
        Schema::dropIfExists('consolidated_refunds');
        Schema::dropIfExists('consolidated_orders');
    }
};
