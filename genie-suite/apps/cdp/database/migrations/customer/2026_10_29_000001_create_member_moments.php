<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Member Moments (slice 10, D12, D13): what happened to a Member that an Automation can act on, and each Member's
     * rhythm, from which the day they would lapse is known as soon as an order arrives.
     */
    public function up(): void
    {
        // Derived from the Member's POS Orders, and rebuilt from them by rhythms:rebuild.
        Schema::create('member_rhythms', function (Blueprint $table) {
            $table->uuid('member_id')->primary();
            $table->unsignedBigInteger('tenant_id');
            // Distinct business dates of the Member's orders that are not voided.
            $table->unsignedInteger('days_visited');
            $table->date('last_visit_on');
            // The median gap between those days, as dbt's int_cdp_member_gaps has it; null with one day visited.
            $table->decimal('usual_gap_days', 6, 1)->nullable();
            // The first day the Member is quiet for more than 2× their usual gap (held between 7 and 45 days): the day
            // they enter Lapsing. Null with one day visited (D3).
            $table->date('lapses_on')->nullable();
            $table->timestampTz('updated_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index('lapses_on');
        });

        Schema::create('member_moments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // joined, first_visit, birthday or lapsed.
            $table->string('kind', 20);
            // The business day it happened on, in Malaysian time.
            $table->date('occurred_on');
            $table->timestampTz('created_at');

            // A daily run that runs twice, or catches up on missed days, writes nothing twice.
            $table->unique(['member_id', 'kind', 'occurred_on']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            // Automations read each kind in order of ID.
            $table->index(['tenant_id', 'kind', 'id']);
        });

        // A Member joins once and visits for the first time once, even if their first order is voided later.
        DB::statement("create unique index member_moments_once on member_moments (member_id, kind) where kind in ('joined', 'first_visit')");
        // What happened stays as it happened (refuse_change() comes with the loyalty tables).
        DB::statement('create trigger member_moments_never_change before update or delete on member_moments for each row execute function refuse_change()');
    }

    public function down(): void
    {
        Schema::dropIfExists('member_moments');
        Schema::dropIfExists('member_rhythms');
    }
};
