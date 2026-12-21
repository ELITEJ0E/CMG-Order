<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Import Members (CDP HITL 60, group B1): a file of Members' profiles and consent, or of their opening points
 * balances, from the system the Tenant used before. The file's rows are kept here, in the Customer API's database,
 * as all personal data is (ADR-022), not on a disk; a taken row's cells are cleared once its import finishes, and a
 * held one's after 30 days. Also the CDP's change log (HITL 64): one row for each staff action on settings, offers,
 * points and imports, from today on.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::create('member_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id');
            // profiles or balances.
            $table->string('kind', 10);
            $table->string('file_name', 255);
            // draft, queued, checking, importing, done, refused or failed.
            $table->string('status', 10);
            // The file as uploaded, in UTF-8, until its rows are read into member_import_rows; then null.
            $table->text('file')->nullable();
            // The file's column headers, and the first row's values under them, for Check & Import.
            $table->jsonb('header');
            $table->jsonb('sample');
            // {field: column index}, set when the import is started.
            $table->jsonb('mapping')->nullable();
            // Balances: the old system's total, typed by staff; the import refuses to run when the rows differ.
            $table->bigInteger('expected_points')->nullable();
            $table->unsignedInteger('rows');
            $table->unsignedInteger('taken')->default(0);
            $table->unsignedInteger('held')->default(0);
            $table->unsignedInteger('created_members')->default(0);
            $table->unsignedInteger('matched_members')->default(0);
            // Balances: the points the valid rows add up to (checked), then the points credited.
            $table->bigInteger('points')->default(0);
            // The last line read, then the last line applied, so each job takes up after the one before.
            $table->unsignedInteger('cursor')->default(0);
            // Reading: where in `file` the next row starts, so a large file is read a part per job.
            $table->unsignedBigInteger('read_offset')->default(0);
            $table->text('failure')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['status', 'updated_at']);
        });

        DB::statement("alter table member_imports add constraint member_imports_kind check (kind in ('profiles', 'balances'))");
        DB::statement("alter table member_imports add constraint member_imports_status check (status in ('draft', 'queued', 'checking', 'importing', 'done', 'refused', 'failed'))");

        Schema::create('member_import_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('member_import_id');
            // The row's line in the file, the header being line 1.
            $table->unsignedInteger('line');
            // The row's values as in the file; null once taken and the import done, or 30 days after (ADR-022).
            $table->jsonb('cells')->nullable();
            // The mobile normalised (ADR-013), null when it isn't a Malaysian mobile.
            $table->string('phone', 15)->nullable();
            // The values read from the cells, for the batch that applies them.
            $table->jsonb('fields')->nullable();
            // valid, held or taken.
            $table->string('status', 10);
            // Why a held row was held back.
            $table->string('reason', 200)->nullable();

            $table->foreign(['tenant_id', 'member_import_id'])->references(['tenant_id', 'id'])->on('member_imports')->cascadeOnDelete();
            $table->unique(['member_import_id', 'line']);
            $table->index(['member_import_id', 'status', 'line']);
            $table->index(['member_import_id', 'phone']);
        });

        Schema::table('members', function (Blueprint $table) {
            // The Member's ID in the system the Tenant used before, from an import.
            $table->string('legacy_member_id', 100)->nullable();
        });

        Schema::table('member_consents', function (Blueprint $table) {
            // For source `import`: the import, and the file's consent_source as said there.
            $table->unsignedBigInteger('member_import_id')->nullable();
            $table->string('note', 200)->nullable();
        });

        Schema::table('point_entries', function (Blueprint $table) {
            // For kind `opening`: the import that brought the balance in.
            $table->unsignedBigInteger('member_import_id')->nullable();
        });

        // One opening balance per Member (HITL 60): a second file, or the same one run again, cannot add to it.
        DB::statement("create unique index point_entries_one_opening on point_entries (tenant_id, member_id) where kind = 'opening'");

        Schema::create('change_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id');
            // The page's area tab: imports, points, tiers, vouchers, … (ChangeArea).
            $table->string('area', 20);
            // What was done, a code the page words: e.g. `import.profiles`.
            $table->string('action', 40);
            // The record it was done to, which the page opens: its kind and its key.
            $table->string('subject_type', 30)->nullable();
            $table->string('subject_id', 100)->nullable();
            // [{field, before, after}]: what changed, before null for something new.
            $table->jsonb('details');
            // The day the change takes effect from, when not the day it was made.
            $table->date('applies_from')->nullable();
            $table->timestampTz('recorded_at');

            $table->index(['tenant_id', 'recorded_at']);
            $table->index(['tenant_id', 'area', 'recorded_at']);
        });

        // A log is never rewritten (refuse_change: the loyalty tables' migration).
        DB::statement('create trigger change_log_never_change before update or delete on change_log for each row execute function refuse_change()');
    }

    public function down(): void
    {
        Schema::dropIfExists('change_log');
        DB::statement('drop index if exists point_entries_one_opening');
        Schema::table('point_entries', fn (Blueprint $table) => $table->dropColumn('member_import_id'));
        Schema::table('member_consents', fn (Blueprint $table) => $table->dropColumn(['member_import_id', 'note']));
        Schema::table('members', fn (Blueprint $table) => $table->dropColumn('legacy_member_id'));
        Schema::dropIfExists('member_import_rows');
        Schema::dropIfExists('member_imports');
    }
};
