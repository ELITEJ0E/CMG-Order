<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Member Moments for the CDP prototype v1.1's eight Automation triggers (K8a): `profile_completed`, once per
     * Member; `tier_up`, with the tier reached as its detail, so two tiers reached on one day are two Moments; and
     * `points_expiring`, on the day a Member's points expire. Birthdays and expiring points are written days ahead, so
     * an Automation can fire before them. Automations read the Moments by the day they fall due, not by ID.
     */
    public function up(): void
    {
        Schema::table('member_moments', function (Blueprint $table) {
            // What the Moment was about, where its kind needs it: the tier code a `tier_up` reached.
            $table->string('detail', 40)->nullable();
        });

        DB::statement('alter table member_moments drop constraint member_moments_member_id_kind_occurred_on_unique');
        DB::statement('create unique index member_moments_unique on member_moments (member_id, kind, occurred_on, detail) nulls not distinct');
        DB::statement('drop index member_moments_once');
        DB::statement("create unique index member_moments_once on member_moments (member_id, kind) where kind in ('joined', 'first_visit', 'profile_completed')");

        Schema::table('member_moments', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'kind', 'id']);
            $table->index(['tenant_id', 'kind', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::table('member_moments', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'kind', 'occurred_on']);
            $table->index(['tenant_id', 'kind', 'id']);
        });

        DB::statement('drop index member_moments_once');
        DB::statement("create unique index member_moments_once on member_moments (member_id, kind) where kind in ('joined', 'first_visit')");
        DB::statement('drop index member_moments_unique');
        DB::statement('alter table member_moments add constraint member_moments_member_id_kind_occurred_on_unique unique (member_id, kind, occurred_on)');

        Schema::table('member_moments', function (Blueprint $table) {
            $table->dropColumn('detail');
        });
    }
};
