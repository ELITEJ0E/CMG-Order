<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who can use a Voucher (CDP prototype v1.1 `voucher-builder.html`, Who Can Use It): all Members, the Members on some
 * of the programme's tiers, or the Members in some Segments. A term, fixed once it is first issued. The CDP checks it
 * when the app holds a copy, and an issue leaves out the Members outside it, counted on the issue as `not_eligible`.
 * Existing Vouchers are for all Members.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            // all, tiers or segments.
            $table->string('who_can_use', 10)->default('all');
            // The programme's tier codes, for `tiers`.
            $table->jsonb('tier_codes')->nullable();
            // The CDP's Segment IDs, for `segments`.
            $table->jsonb('segment_ids')->nullable();
        });

        Schema::connection($this->connection)->table('offer_issues', function (Blueprint $table) {
            // The Members left out as they are not among those who can use the Voucher.
            $table->unsignedInteger('not_eligible')->default(0);
        });

        DB::connection($this->connection)->statement(
            "alter table vouchers add constraint vouchers_who_can_use check (
                (who_can_use = 'all' and tier_codes is null and segment_ids is null)
                or (who_can_use = 'tiers' and jsonb_typeof(tier_codes) = 'array' and jsonb_array_length(tier_codes) > 0 and segment_ids is null)
                or (who_can_use = 'segments' and jsonb_typeof(segment_ids) = 'array' and jsonb_array_length(segment_ids) > 0 and tier_codes is null)
            )",
        );
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement('alter table vouchers drop constraint vouchers_who_can_use');

        Schema::connection($this->connection)->table('offer_issues', fn (Blueprint $table) => $table->dropColumn('not_eligible'));
        Schema::connection($this->connection)->table('vouchers', fn (Blueprint $table) => $table->dropColumn(['who_can_use', 'tier_codes', 'segment_ids']));
    }
};
