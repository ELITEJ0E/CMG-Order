<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membership history (slice 8c, D8): each Segment is run once per as-of date, and each Member's period in it is
     * recorded from the date they first matched to the first date they no longer did. Member IDs only, with no
     * foreign key: Members are in the Customer API's database (ADR-025).
     */
    public function up(): void
    {
        Schema::create('segment_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('segment_id')->constrained();
            // The version that ran: the latest when the run happened.
            $table->foreignId('segment_version_id')->constrained();
            // The warehouse's as-of date (the last Closed Day) the run used.
            $table->date('as_of_date');
            // Members matching after the run, and how many entered and left with it.
            $table->unsignedInteger('members');
            $table->unsignedInteger('entered');
            $table->unsignedInteger('exited');
            $table->timestampTz('ran_at');

            // What makes a run happen once per Segment and date.
            $table->unique(['segment_id', 'as_of_date']);
        });

        Schema::create('segment_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('segment_id')->constrained();
            $table->uuid('member_id');
            // The as-of date of the run they first matched in, and the version that matched them.
            $table->date('entered_on');
            $table->foreignId('entered_version_id')->constrained('segment_versions');
            // The as-of date of the first run they no longer matched in; null while they are in the Segment.
            $table->date('exited_on')->nullable();
            // The data pipeline's cursor: a row changes once, when it is closed.
            $table->timestampTz('updated_at');

            $table->index(['tenant_id', 'member_id']);
        });

        // At most one open period per Segment and Member.
        DB::statement('create unique index segment_memberships_open_unique on segment_memberships (segment_id, member_id) where exited_on is null');

        // refuse_change() comes with the Segment tables (slice 8b).
        DB::statement('create trigger segment_runs_never_change before update or delete on segment_runs for each row execute function refuse_change()');
    }

    public function down(): void
    {
        Schema::dropIfExists('segment_memberships');
        Schema::dropIfExists('segment_runs');
    }
};
