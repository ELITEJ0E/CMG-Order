<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * All Members sorts and filters on each Member's Visits, what they spent and their first and last Visit, live
     * (slice 15, D5). They are kept with the rest of the Member's rhythm, from the same orders, in the same
     * transaction, and match dbt's `cdp_member_profile`: Visits are orders not voided, and spent is what they
     * collected less what was refunded (the user, 2026-11-04).
     */
    public function up(): void
    {
        Schema::table('member_rhythms', function (Blueprint $table) {
            $table->date('first_visit_on')->nullable();
            // Orders not voided: each is one Visit, even two on one day (`days_visited` counts the days).
            $table->unsignedInteger('visits')->default(0);
            // In sen: what those orders collected less what was refunded.
            $table->unsignedBigInteger('spent')->default(0);
        });

        DB::connection($this->connection)->statement(<<<'SQL'
            update member_rhythms
            set first_visit_on = totals.first_visit_on, visits = totals.visits, spent = totals.spent
            from (
                select member_id, min(business_date) as first_visit_on, count(*) as visits, sum(greatest(collected - refunded, 0)) as spent
                from pos_orders
                where member_id is not null and voided_at is null
                group by member_id
            ) as totals
            where totals.member_id = member_rhythms.member_id
            SQL);

        // A rhythm with no order left is removed by Rhythms, so every row has a first Visit.
        DB::connection($this->connection)->statement('delete from member_rhythms where first_visit_on is null');

        Schema::table('member_rhythms', function (Blueprint $table) {
            $table->date('first_visit_on')->nullable(false)->change();
            // All Members' sorts, within the Tenant (D5).
            $table->index(['tenant_id', 'last_visit_on']);
            $table->index(['tenant_id', 'visits']);
            $table->index(['tenant_id', 'spent']);
        });
    }

    public function down(): void
    {
        Schema::table('member_rhythms', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'last_visit_on']);
            $table->dropIndex(['tenant_id', 'visits']);
            $table->dropIndex(['tenant_id', 'spent']);
            $table->dropColumn(['first_visit_on', 'visits', 'spent']);
        });
    }
};
