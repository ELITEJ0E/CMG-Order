<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Full tax invoices and LHDN's MyInvois (B14a).
     *
     * A supplier is the legal entity an outlet sells as: the e-invoice's supplier, with its TIN and LHDN data (the POS's
     * own for now, behind the admin API, until the Back Office models companies). An order's `TaxInvoiceRequested` puts
     * the request in its document (`tax_invoice`, never the buyer) and a row in `tax_invoices`, which holds the buyer,
     * encrypted, and the document submitted. The server numbers an invoice when the request and a sold order meet, from
     * a counter per supplier, series and year locked in the same transaction: no gaps, never reused. The submissions
     * and polls wait in an outbox, written with the invoice.
     */
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            // Its registered name, as LHDN has it.
            $table->string('name', 300);
            $table->string('tin', 14);
            // BRN, NRIC, PASSPORT, ARMY: the kind of id_value.
            $table->string('id_type', 10);
            $table->string('id_value', 30);
            $table->string('sst_no', 35)->nullable();
            $table->string('tourism_tax_no', 35)->nullable();
            $table->string('msic_code', 5);
            $table->string('business_activity', 300);
            // {line1, line2, line3, postcode, city, state_code, country_code}.
            $table->jsonb('address');
            $table->string('phone', 20);
            $table->string('email', 254);
            // Whether its outlets offer tax invoices.
            $table->boolean('einvoicing')->default(false);
            // Its own MyInvois credentials, when it does not go through Genie as intermediary; the secret encrypted.
            $table->string('client_id', 100)->nullable();
            $table->text('client_secret')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'tin']);
        });

        Schema::table('outlets', function (Blueprint $table) {
            // The supplier it sells as; null for none: then it offers no tax invoices.
            $table->uuid('supplier_id')->nullable();

            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
        });

        Schema::create('einvoice_counters', function (Blueprint $table) {
            $table->uuid('supplier_id');
            // INV, RN, CN.
            $table->string('series', 4);
            // The issue year in Malaysia.
            $table->smallInteger('year');
            // The last number given.
            $table->integer('last');
            $table->timestampsTz();

            $table->primary(['supplier_id', 'series', 'year']);
            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
        });

        Schema::create('tax_invoices', function (Blueprint $table) {
            // An invoice's is the device's (TaxInvoiceRequested); a note's is the server's (UUIDv7).
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('supplier_id');
            $table->uuid('outlet_id');
            $table->uuid('order_id')->nullable();
            // A refund note's refund.
            $table->uuid('refund_id')->nullable();
            // invoice, refund_note, credit_note.
            $table->string('kind', 30);
            // A note's invoice.
            $table->uuid('references_id')->nullable();
            // INV-2026-00418: null until issued.
            $table->string('number', 30)->nullable();
            // App\Einvoice\InvoiceStatus.
            $table->string('status', 20);
            // The buyer, encrypted (PDPA): cleared when withdrawn, the row deleted 7 years after the year of issue.
            $table->text('buyer')->nullable();
            // The document as submitted, encrypted (it holds the buyer too), and its SHA-256.
            $table->text('document')->nullable();
            $table->char('document_hash', 64)->nullable();
            // Tax included, in sen: the order's bill total, or the refund's.
            $table->bigInteger('total')->default(0);
            $table->uuid('requested_by')->nullable();
            $table->uuid('approved_by')->nullable();
            // The command that asked for it (an invoice) or raised it (a note's refund).
            $table->uuid('command_id')->nullable();
            $table->timestampTz('issued_at', 3)->nullable();
            // LHDN's: the submission, the document's UUID and its long ID (for the validation link).
            $table->string('submission_uid', 64)->nullable();
            $table->string('lhdn_uuid', 64)->nullable();
            $table->string('long_id', 128)->nullable();
            $table->text('validation_url')->nullable();
            $table->timestampTz('validated_at', 3)->nullable();
            $table->timestampTz('cancelled_at', 3)->nullable();
            // LHDN's error codes and property paths when invalid or failed, never a value.
            $table->jsonb('problem')->nullable();
            // The buyer's copy, GET /i/{token}: 32 hex, made when issued.
            $table->char('view_token', 32)->nullable()->unique();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['supplier_id', 'number']);
            $table->index(['tenant_id', 'order_id']);
            $table->index(['supplier_id', 'status']);
            $table->index(['outlet_id', 'issued_at']);
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers');
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders');
        });
        // After the table, its primary key in place. A note outlives its invoice when issued in a later year: its
        // document keeps the reference.
        Schema::table('tax_invoices', function (Blueprint $table) {
            $table->foreign('references_id')->references('id')->on('tax_invoices')->nullOnDelete();
        });

        Schema::create('einvoice_outbox', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('tenant_id')->index();
            $table->uuid('tax_invoice_id');
            // submit, poll.
            $table->string('action', 20);
            // App\Outbox\OutboxStatus.
            $table->string('status', 20);
            $table->integer('attempts')->default(0);
            $table->timestampTz('next_attempt_at');
            // submit: 72 hours after it was queued; poll: 24 hours. Then it is given up, `failed`.
            $table->timestampTz('give_up_at');
            // A code and a status, never a document or a buyer.
            $table->text('last_error')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'next_attempt_at']);
            $table->index('tax_invoice_id');
            $table->foreign(['tenant_id', 'tax_invoice_id'])->references(['tenant_id', 'id'])->on('tax_invoices')->cascadeOnDelete();
        });

        // Orders from before B14a have no tax invoice requested; the feed's past order changes and practice orders
        // likewise, so a device reading them finds the same shape.
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document || '{"tax_invoice": null}'::jsonb
            SQL);
        DB::statement(<<<'SQL'
            UPDATE training_orders SET document = document || '{"tax_invoice": null}'::jsonb
            SQL);
        DB::statement(<<<'SQL'
            UPDATE changes SET document = document || '{"tax_invoice": null}'::jsonb WHERE record_type = 'order'
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE changes SET document = document - 'tax_invoice' WHERE record_type = 'order'
            SQL);
        DB::statement(<<<'SQL'
            UPDATE training_orders SET document = document - 'tax_invoice'
            SQL);
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document - 'tax_invoice'
            SQL);
        // The feed's tax invoice changes go with their records.
        DB::table('changes')->where('record_type', 'tax_invoice')->delete();
        Schema::dropIfExists('einvoice_outbox');
        Schema::dropIfExists('tax_invoices');
        Schema::dropIfExists('einvoice_counters');
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'supplier_id']);
            $table->dropColumn('supplier_id');
        });
        Schema::dropIfExists('suppliers');
    }
};
