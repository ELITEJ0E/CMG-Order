<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Draft is an unfinished save (CDP prototype v1.1 `voucher-builder.html` Save as Draft; ADR-041 §3 as revised): Create
 * Voucher makes a Voucher active, and Save as Draft keeps one as it is, which may have no name (stored as ''), no days and
 * not yet its offer's value or its Who Can Use It. A Voucher that is not a draft keeps every term it had to have, so the
 * checks hold as before for it alone. The builder's choices that have no column of their own (how Members get it, a
 * Reward's points, redemptions and last day) are kept with the draft, at the step staff left, as a Campaign's are, and
 * cleared when it is created.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $db = DB::connection($this->connection);

        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            // A draft's builder state that has no column (VoucherDraft), and the step staff left it on; null once created.
            $table->jsonb('draft')->nullable();
            $table->unsignedSmallInteger('draft_step')->nullable();
        });

        $db->statement('alter table vouchers alter column valid_from drop not null');
        $db->statement('alter table vouchers alter column valid_until drop not null');
        $db->statement("alter table vouchers add constraint vouchers_complete check (status = 'draft' or (name <> '' and valid_from is not null and valid_until is not null))");

        $db->statement('alter table vouchers drop constraint vouchers_validity');
        $db->statement("alter table vouchers add constraint vouchers_validity check ((validity_days is null or validity = 'days') and (status = 'draft' or (validity = 'days') = (validity_days is not null)))");
        $db->statement('alter table vouchers drop constraint vouchers_bonus_points');
        $db->statement("alter table vouchers add constraint vouchers_bonus_points check ((kind = 'bonus_points' or points_multiplier is null) and (status = 'draft' or (kind = 'bonus_points') = (points_multiplier is not null)) and (kind <> 'bonus_points' or (discount_type is null and amount is null and percent is null and max_discount is null and (points_multiplier is null or (points_multiplier between 150 and 1000 and points_multiplier % 50 = 0)))))");
        $db->statement('alter table vouchers drop constraint vouchers_who_can_use');
        $db->statement(
            "alter table vouchers add constraint vouchers_who_can_use check (
                (who_can_use = 'all' and tier_codes is null and segment_ids is null)
                or (who_can_use = 'tiers' and (status = 'draft' or (jsonb_typeof(tier_codes) = 'array' and jsonb_array_length(tier_codes) > 0)) and segment_ids is null)
                or (who_can_use = 'segments' and (status = 'draft' or (jsonb_typeof(segment_ids) = 'array' and jsonb_array_length(segment_ids) > 0)) and tier_codes is null)
            )",
        );
        $db->statement("alter table vouchers add constraint vouchers_draft check (status = 'draft' or (draft is null and draft_step is null))");
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);

        // The drafts the old checks would refuse go: unfinished saves, never issued.
        $db->statement(
            "delete from vouchers where status = 'draft' and (
                name = '' or valid_from is null or valid_until is null
                or ((validity = 'days') <> (validity_days is not null))
                or ((kind = 'bonus_points') <> (points_multiplier is not null))
                or (who_can_use = 'tiers' and (tier_codes is null or jsonb_array_length(tier_codes) = 0))
                or (who_can_use = 'segments' and (segment_ids is null or jsonb_array_length(segment_ids) = 0))
            )",
        );

        $db->statement('alter table vouchers drop constraint vouchers_draft');
        $db->statement('alter table vouchers drop constraint vouchers_who_can_use');
        $db->statement(
            "alter table vouchers add constraint vouchers_who_can_use check (
                (who_can_use = 'all' and tier_codes is null and segment_ids is null)
                or (who_can_use = 'tiers' and jsonb_typeof(tier_codes) = 'array' and jsonb_array_length(tier_codes) > 0 and segment_ids is null)
                or (who_can_use = 'segments' and jsonb_typeof(segment_ids) = 'array' and jsonb_array_length(segment_ids) > 0 and tier_codes is null)
            )",
        );
        $db->statement('alter table vouchers drop constraint vouchers_bonus_points');
        $db->statement("alter table vouchers add constraint vouchers_bonus_points check ((kind = 'bonus_points') = (points_multiplier is not null) and (kind <> 'bonus_points' or (discount_type is null and amount is null and percent is null and max_discount is null and points_multiplier between 150 and 1000 and points_multiplier % 50 = 0)))");
        $db->statement('alter table vouchers drop constraint vouchers_validity');
        $db->statement("alter table vouchers add constraint vouchers_validity check ((validity = 'days') = (validity_days is not null))");
        $db->statement('alter table vouchers drop constraint vouchers_complete');
        $db->statement('alter table vouchers alter column valid_until set not null');
        $db->statement('alter table vouchers alter column valid_from set not null');

        Schema::connection($this->connection)->table('vouchers', fn (Blueprint $table) => $table->dropColumn(['draft', 'draft_step']));
    }
};
