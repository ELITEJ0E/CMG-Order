<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Points offers (slice 13g): a Campaign or an Automation offers a Voucher or points for a complete profile. The
     * Voucher Issue becomes the Offer Issue, which records what was offered and on what terms (D9,
     * D10). `offer_members` records whom a points offer reached (D11), and a point entry the offer that gave it.
     */
    public function up(): void
    {
        Schema::rename('voucher_issues', 'offer_issues');
        $this->renameNames('voucher_issue', 'offer_issue');

        Schema::table('offer_issues', function (Blueprint $table) {
            // voucher or profile.
            $table->string('offer', 10)->default('voucher')->after('tenant_id');
            $table->unsignedBigInteger('voucher_id')->nullable()->change();
            // A profile offer's points.
            $table->unsignedInteger('points')->nullable()->after('voucher_id');
            // A profile offer's first and last days, in Malaysian time: from the day it went out.
            $table->date('starts_on')->nullable()->after('points');
            $table->date('ends_on')->nullable()->after('starts_on');
            // A profile offer's Members whose profile was complete when it went out, left out of it.
            $table->unsignedInteger('already_complete')->default(0)->after('already_held');
        });

        DB::statement('alter table offer_issues alter column offer drop default');
        DB::statement("alter table offer_issues add constraint offer_issues_voucher check ((offer = 'voucher') = (voucher_id is not null))");
        // A profile offer's terms (D10): its points, for at least a day.
        DB::statement("alter table offer_issues add constraint offer_issues_terms check (offer = 'voucher' or (offer = 'profile' and points > 0 and ends_on >= starts_on))");

        Schema::table('member_vouchers', function (Blueprint $table) {
            $table->renameColumn('voucher_issue_id', 'offer_issue_id');
        });
        DB::statement('alter table member_vouchers rename constraint member_vouchers_tenant_id_voucher_issue_id_foreign to member_vouchers_tenant_id_offer_issue_id_foreign');

        Schema::create('offer_members', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('offer_issue_id');
            $table->uuid('member_id');

            $table->primary(['offer_issue_id', 'member_id']);
            $table->foreign(['tenant_id', 'offer_issue_id'])->references(['tenant_id', 'id'])->on('offer_issues');
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id']);
        });

        Schema::table('point_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('offer_issue_id')->nullable()->after('member_voucher_id');

            $table->foreign(['tenant_id', 'offer_issue_id'])->references(['tenant_id', 'id'])->on('offer_issues');
        });

        // Whether the profile is complete (D5, D20), as Member::isProfileComplete() says: the warehouse loads this flag
        // and never the fields (ADR-022's column grants).
        DB::statement(<<<'SQL'
            alter table members add column profile_complete boolean generated always as (
                coalesce(trim(first_name), '') <> '' and coalesce(trim(last_name), '') <> ''
                and coalesce(trim(email), '') <> '' and birthday is not null and gender is not null
            ) stored
            SQL);

        // Points for a complete profile are earned once per Member, whichever offer gave them (D12).
        DB::statement("create unique index point_entries_one_profile on point_entries (tenant_id, member_id) where kind = 'profile'");
    }

    public function down(): void
    {
        DB::statement('alter table members drop column profile_complete');
        DB::statement('drop index point_entries_one_profile');

        Schema::table('point_entries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'offer_issue_id']);
            $table->dropColumn('offer_issue_id');
        });

        Schema::dropIfExists('offer_members');

        DB::statement('alter table member_vouchers rename constraint member_vouchers_tenant_id_offer_issue_id_foreign to member_vouchers_tenant_id_voucher_issue_id_foreign');
        Schema::table('member_vouchers', function (Blueprint $table) {
            $table->renameColumn('offer_issue_id', 'voucher_issue_id');
        });

        DB::statement('alter table offer_issues drop constraint offer_issues_terms');
        DB::statement('alter table offer_issues drop constraint offer_issues_voucher');

        Schema::table('offer_issues', function (Blueprint $table) {
            $table->dropColumn(['offer', 'points', 'starts_on', 'ends_on', 'already_complete']);
            $table->unsignedBigInteger('voucher_id')->nullable(false)->change();
        });

        Schema::rename('offer_issues', 'voucher_issues');
        $this->renameNames('offer_issue', 'voucher_issue');
    }

    /**
     * Postgres keeps a renamed table's index, constraint and sequence names: renamed with it, so that the names
     * Laravel derives from the table find them.
     */
    private function renameNames(string $from, string $to): void
    {
        foreach (['s_pkey', 's_tenant_id_id_unique', 's_tenant_id_issue_key_unique', 's_tenant_id_voucher_id_index'] as $suffix) {
            DB::statement("alter index {$from}{$suffix} rename to {$to}{$suffix}");
        }

        DB::statement("alter table {$to}s rename constraint {$from}s_tenant_id_voucher_id_foreign to {$to}s_tenant_id_voucher_id_foreign");
        DB::statement("alter sequence {$from}s_id_seq rename to {$to}s_id_seq");
    }
};
