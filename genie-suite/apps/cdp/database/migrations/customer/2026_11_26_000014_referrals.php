<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Referrals (CDP hi-fi v1.0 `referral-rules.html`, `referrals.html`, `all-referrals.html`; group D5): Members of a
 * Tenant with the Mobile App invite friends with their code; a friend who signs up in the app with it, and then places
 * a qualifying first order, rewards both, once.
 *
 * - `referral_rules`: the Tenant's rules, one row, saved by staff (the Change Log keeps each change);
 * - `referral_codes`: each Member's own code, made the first time the app asks for it, and kept;
 * - `referrals`: one per Member who joined with a code, with the rules as they were when they joined, how far it got,
 *   and what each side was given;
 * - `referral_invites`: the invites the app says a Member sent, counted only: no friend's name or number is kept;
 * - `point_entries.referral_id`: the referral a `referral` points entry rewarded or took back.
 *
 * None of these reach the warehouse: the loader's grants are by column, and Referral Performance reads them live.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);
        $db = DB::connection($this->connection);

        $schema->create('referral_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->unique();
            $table->boolean('enabled');
            // The lowest tier that may refer, by code; null: any Member.
            $table->string('min_tier', 30)->nullable();
            // The least a first order must come to, after refunds, in sen; 0: any amount.
            $table->unsignedInteger('min_order');
            // Days from joining to place it in; null: no limit.
            $table->unsignedSmallInteger('within_days')->nullable();
            // Each side's reward, or null for none: {"kind": "voucher", "voucher_id": 7} or {"kind": "points", "points": 200}.
            $table->jsonb('referrer_reward')->nullable();
            $table->jsonb('member_reward')->nullable();
            // Rewarded referrals a referrer may have in a calendar year.
            $table->unsignedSmallInteger('yearly_cap');
            // The checks against referring oneself: `phone`, `device`.
            $table->jsonb('checks');
            $table->unsignedBigInteger('user_id');
            $table->timestampsTz();
        });

        $schema->create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            $table->string('code', 12);
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'member_id']);
            $table->unique(['tenant_id', 'code']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
        });

        $schema->create('referrals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('referrer_id');
            $table->uuid('member_id');
            $table->string('code', 12);
            // The rules when the Member joined: min_order, within_days, referrer_reward, member_reward, yearly_cap.
            $table->jsonb('rules');
            // pending | blocked | rewarded | taken_back. Expired is read: pending past expires_on.
            $table->string('status', 12);
            // Why it is blocked: `same_device` (the referrer's phone, or one another referral joined on) or `same_phone`
            // (the number was a Member's before, who was anonymised).
            $table->string('blocked_reason', 20)->nullable();
            // A hash of the app's ID for the phone the Member joined on, so one phone brings in one referral.
            $table->char('device_hash', 64)->nullable();
            $table->date('joined_on');
            $table->date('expires_on')->nullable();
            // The first order that qualified, as it stood then.
            $table->string('pos_order_id', 64)->nullable();
            $table->unsignedInteger('first_order_amount')->nullable();
            $table->date('qualified_on')->nullable();
            $table->timestampTz('qualified_at')->nullable();
            // Each side: given | capped | not_given | none, with what was given, and why not.
            $table->string('referrer_outcome', 12)->nullable();
            $table->uuid('referrer_member_voucher_id')->nullable();
            $table->unsignedInteger('referrer_points')->nullable();
            $table->string('referrer_note', 200)->nullable();
            $table->string('member_outcome', 12)->nullable();
            $table->uuid('member_member_voucher_id')->nullable();
            $table->unsignedInteger('member_points')->nullable();
            $table->string('member_note', 200)->nullable();
            // A void or refund took the rewards back.
            $table->timestampTz('taken_back_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'member_id']);
            $table->foreign(['tenant_id', 'referrer_id'])->references(['tenant_id', 'id'])->on('members');
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->foreign('referrer_member_voucher_id')->references('id')->on('member_vouchers');
            $table->foreign('member_member_voucher_id')->references('id')->on('member_vouchers');
            $table->index(['tenant_id', 'referrer_id']);
            $table->index(['tenant_id', 'joined_on']);
            $table->index(['tenant_id', 'qualified_on']);
        });

        $db->statement("alter table referrals add constraint referrals_status check (status in ('pending', 'blocked', 'rewarded', 'taken_back'))");
        $db->statement("alter table referrals add constraint referrals_outcomes check (referrer_outcome in ('given', 'capped', 'not_given', 'none') and member_outcome in ('given', 'not_given', 'none'))");
        $db->statement('create unique index referrals_one_per_device on referrals (tenant_id, device_hash) where device_hash is not null');

        $schema->create('referral_invites', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // How the app shared it, as the app names it: `whatsapp`, `sms`, `copy`, `other`.
            $table->string('channel', 20)->nullable();
            $table->date('sent_on');
            $table->timestampTz('sent_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'sent_on']);
            $table->index(['tenant_id', 'member_id']);
        });

        $schema->table('point_entries', function (Blueprint $table) {
            // For kind `referral`: the referral it rewarded, or took back.
            $table->unsignedBigInteger('referral_id')->nullable();
            $table->foreign('referral_id')->references('id')->on('referrals');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);
        $schema->table('point_entries', function (Blueprint $table) {
            $table->dropForeign(['referral_id']);
            $table->dropColumn('referral_id');
        });
        $schema->dropIfExists('referral_invites');
        $schema->dropIfExists('referrals');
        $schema->dropIfExists('referral_codes');
        $schema->dropIfExists('referral_rules');
    }
};
