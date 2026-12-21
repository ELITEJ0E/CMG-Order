<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Direct to Wallet (CDP prototype v1.1 `voucher-builder.html` Distribution, its "Member offer"; ADR-049): a Voucher in
 * every eligible Member's Wallet from its first day while it is active, which nothing gives out. How Members get a
 * Voucher is a term now: `catalogue`, given out by Campaigns, Automations, Rewards, tiers and referrals (Redeem with
 * Points is a Reward that gives it), or `wallet`. A direct Voucher may last **until paused** (v1.1's Valid For): no last
 * day, so neither its `valid_until` nor its copies' `expires_on` has one, and it lasts until staff end it. Existing
 * Vouchers are saved to the catalogue.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $db = DB::connection($this->connection);

        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            // catalogue or wallet.
            $table->string('distribution', 10)->default('catalogue');
        });

        $db->statement("alter table vouchers add constraint vouchers_distribution check (distribution in ('catalogue', 'wallet'))");
        // until_paused is longer than the ten characters the column took.
        $db->statement('alter table vouchers alter column validity type varchar(20)');
        $db->statement('alter table vouchers drop constraint vouchers_complete');
        $db->statement("alter table vouchers add constraint vouchers_complete check (status = 'draft' or (name <> '' and valid_from is not null and (valid_until is not null or validity = 'until_paused')))");
        $db->statement("alter table vouchers add constraint vouchers_until_paused check (validity <> 'until_paused' or (distribution = 'wallet' and valid_until is null))");
        // A copy of a Voucher that lasts until paused has no last day either.
        $db->statement('alter table member_vouchers alter column expires_on drop not null');
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);

        // A Voucher with no last day gets today's (or its first day, if later), and so do its copies.
        $db->statement('update member_vouchers set expires_on = greatest(valid_from, current_date) where expires_on is null');
        $db->statement("update vouchers set validity = 'fixed', valid_until = greatest(valid_from, current_date) where validity = 'until_paused'");
        $db->statement('alter table member_vouchers alter column expires_on set not null');
        $db->statement('alter table vouchers drop constraint vouchers_until_paused');
        $db->statement('alter table vouchers drop constraint vouchers_complete');
        $db->statement("alter table vouchers add constraint vouchers_complete check (status = 'draft' or (name <> '' and valid_from is not null and valid_until is not null))");
        $db->statement('alter table vouchers alter column validity type varchar(10)');
        $db->statement('alter table vouchers drop constraint vouchers_distribution');

        Schema::connection($this->connection)->table('vouchers', fn (Blueprint $table) => $table->dropColumn('distribution'));
    }
};
