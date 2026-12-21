<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Points offers (slice 13g): a Campaign's or an Automation's offer is a Voucher or points for a complete profile,
     * or none (D4). An Automation run keeps the offer it ran with, as it keeps its Voucher. The Voucher
     * Issue they record is the Customer API's Offer Issue now (D9).
     */
    public function up(): void
    {
        foreach (['campaigns', 'automations', 'automation_runs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // voucher or profile; null for none.
                $table->string('offer', 10)->nullable()->after('voucher_id');
                // A profile offer's points.
                $table->unsignedInteger('offer_points')->nullable()->after('offer');
                // How many days a profile offer is open, from the day it goes out.
                $table->unsignedSmallInteger('offer_days')->nullable()->after('offer_points');
            });

            DB::table($name)->whereNotNull('voucher_id')->update(['offer' => 'voucher']);
        }

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->renameColumn('voucher_issue_id', 'offer_issue_id');
        });

        Schema::table('automation_runs', function (Blueprint $table) {
            $table->renameColumn('voucher_issue_id', 'offer_issue_id');
        });
    }

    public function down(): void
    {
        Schema::table('automation_runs', function (Blueprint $table) {
            $table->renameColumn('offer_issue_id', 'voucher_issue_id');
        });

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->renameColumn('offer_issue_id', 'voucher_issue_id');
        });

        foreach (['campaigns', 'automations', 'automation_runs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['offer', 'offer_points', 'offer_days']);
            });
        }
    }
};
