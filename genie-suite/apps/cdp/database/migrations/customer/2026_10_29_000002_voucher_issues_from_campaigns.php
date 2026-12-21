<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * A Voucher is issued by a Campaign or an Automation now (slice 10, D9), not by staff to a Segment. Each issue
     * names what issued it, and its key makes issuing again for the same Campaign or Automation run a no-op.
     */
    public function up(): void
    {
        Schema::table('voucher_issues', function (Blueprint $table) {
            // segment, for slice 7's issues by staff; campaign or automation.
            $table->string('source', 20)->default('segment')->after('voucher_id');
            // The Campaign's or Automation's name as it was, or the Segment's for slice 7's.
            $table->string('source_name', 200)->nullable()->after('source');
            // e.g. campaign:12 or automation-run:40; null for slice 7's.
            $table->string('issue_key', 60)->nullable()->after('source_name');
            $table->unsignedBigInteger('segment_id')->nullable()->change();
            $table->unsignedBigInteger('segment_version_id')->nullable()->change();
            $table->string('segment_name', 200)->nullable()->change();
            $table->date('facts_as_of')->nullable()->change();
            $table->unsignedBigInteger('issued_by')->nullable()->change();

            $table->unique(['tenant_id', 'issue_key']);
        });

        DB::statement('update voucher_issues set source_name = segment_name');
        DB::statement('alter table voucher_issues alter column source drop default');
    }

    public function down(): void
    {
        Schema::table('voucher_issues', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'issue_key']);
            $table->dropColumn(['source', 'source_name', 'issue_key']);
        });
    }
};
