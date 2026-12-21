<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Promo codes (CDP prototype v1.1 `voucher-builder.html` Distribution's Promo Code, `add-voucher-codes.html`,
 * `voucher.html`'s Codes tab; ADR-050): a third way Members get a Voucher, `promo_code`. A Member types a code in the app
 * and a copy goes in their Wallet; the POS never takes a code. The Voucher keeps the builder's Promo Code as terms: one
 * Shared code, or a number of Unique single-use codes with a prefix and suffix, and who can collect one (any Member, or
 * those who joined after, or before, the code went live). The codes themselves are in batches: the builder's first,
 * made as the Voucher goes live, then one per place staff share more (Add Voucher Codes, always unique codes). A code is
 * unique in the Tenant forever, across every Voucher, ended ones too, so an old poster never lands on a new Voucher; it
 * is kept in capitals. A unique code points at the copy it was collected into; a shared code's collections are the
 * copies under its batch's Offer Issue.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $schema = Schema::connection($this->connection);

        $schema->table('vouchers', function (Blueprint $table) {
            // shared or unique; null unless the Voucher is collected by promo code.
            $table->string('promo_kind', 10)->nullable();
            // The shared code, in capitals.
            $table->string('promo_code', 16)->nullable();
            // The builder's first batch: how many unique codes, and the letters before and after each one's six.
            $table->unsignedInteger('promo_count')->nullable();
            $table->string('promo_prefix', 6)->nullable();
            $table->string('promo_suffix', 6)->nullable();
            // Who can collect a code: any, new (joined after it went live) or existing (joined before).
            $table->string('promo_who', 10)->nullable();
        });

        $db->statement('alter table vouchers drop constraint vouchers_distribution');
        $db->statement("alter table vouchers add constraint vouchers_distribution check (distribution in ('catalogue', 'wallet', 'promo_code'))");
        $db->statement("alter table vouchers add constraint vouchers_promo check ((distribution = 'promo_code') = (promo_kind is not null) and (promo_kind is null) = (promo_who is null) and (promo_kind is null or promo_kind in ('shared', 'unique')) and (promo_who is null or promo_who in ('any', 'new', 'existing')))");
        // A created promo Voucher has its code, or its count of codes; a draft may not yet.
        $db->statement("alter table vouchers add constraint vouchers_promo_complete check (status = 'draft' or promo_kind is null or (promo_kind = 'shared' and promo_code is not null) or (promo_kind = 'unique' and promo_count between 1 and 100000))");
        $db->statement('create unique index vouchers_promo_code on vouchers (tenant_id, promo_code) where promo_code is not null');

        $schema->create('voucher_code_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('voucher_id');
            // shared (one code for every Member) or unique (single-use codes).
            $table->string('kind', 10);
            // Where staff share it (Add Voucher Codes); null for the builder's first batch.
            $table->string('place', 20)->nullable();
            $table->string('prefix', 6)->nullable();
            $table->string('suffix', 6)->nullable();
            // How many codes it has: 1 for a shared code.
            $table->unsignedInteger('codes');
            // The CDP user (no foreign key across databases).
            $table->unsignedBigInteger('created_by');
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'id']);
            // A draft's delete takes its batches with it; a created Voucher is never deleted.
            $table->foreign(['tenant_id', 'voucher_id'])->references(['tenant_id', 'id'])->on('vouchers')->cascadeOnDelete();
            $table->index(['tenant_id', 'voucher_id']);
        });

        $db->statement("alter table voucher_code_batches add constraint voucher_code_batches_kind check (kind in ('shared', 'unique') and (place is null or place in ('instagram', 'facebook', 'tiktok', 'influencer', 'posters', 'other')) and codes between 1 and 100000)");

        $schema->create('voucher_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('voucher_id');
            // In capitals: a prefix, six characters and a suffix, or a shared code.
            $table->string('code', 18);
            // A unique code's copy and when it was collected; never set on a shared code's row.
            $table->uuid('member_voucher_id')->nullable();
            $table->timestampTz('collected_at')->nullable();

            // A code is unique in the Tenant forever, across every Voucher.
            $table->unique(['tenant_id', 'code']);
            $table->foreign(['tenant_id', 'batch_id'])->references(['tenant_id', 'id'])->on('voucher_code_batches')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'voucher_id'])->references(['tenant_id', 'id'])->on('vouchers')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'member_voucher_id'])->references(['tenant_id', 'id'])->on('member_vouchers');
            $table->index(['tenant_id', 'batch_id', 'id']);
        });

        $db->statement('alter table voucher_codes add constraint voucher_codes_collected check ((member_voucher_id is null) = (collected_at is null))');
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $schema = Schema::connection($this->connection);

        $schema->drop('voucher_codes');
        $schema->drop('voucher_code_batches');
        $db->statement('drop index vouchers_promo_code');
        $db->statement('alter table vouchers drop constraint vouchers_promo_complete');
        $db->statement('alter table vouchers drop constraint vouchers_promo');
        // A promo Voucher goes back to the catalogue, the only way it could be given out before.
        $db->statement("update vouchers set distribution = 'catalogue' where distribution = 'promo_code'");
        $db->statement('alter table vouchers drop constraint vouchers_distribution');
        $db->statement("alter table vouchers add constraint vouchers_distribution check (distribution in ('catalogue', 'wallet'))");

        $schema->table('vouchers', fn (Blueprint $table) => $table->dropColumn(['promo_kind', 'promo_code', 'promo_count', 'promo_prefix', 'promo_suffix', 'promo_who']));
    }
};
