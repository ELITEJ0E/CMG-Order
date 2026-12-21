<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a Voucher can be used, as CDP prototype v1.1's builder has it (`voucher-builder.html`, When It Can Be Used): one
 * set of days, with up to three times in the day, and Not on Public Holidays (the days most states keep:
 * PublicHolidays). Both are terms, fixed once it is first issued. A Voucher's one time of day becomes its one window;
 * a draft with only one end of it keeps neither, as no window can be made of half.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $db = DB::connection($this->connection);

        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            // A list of up to three {starts_at, ends_at}, HH:MM, Malaysian, by start; ends_at 24:00 for midnight, not
            // included. Null for all day.
            $table->jsonb('times')->nullable();
            // Not on the public holidays most states keep (PublicHolidays::isVoucherHoliday).
            $table->boolean('not_on_public_holidays')->default(false);
        });

        $db->statement(
            "update vouchers set times = jsonb_build_array(jsonb_build_object('starts_at', to_char(starts_at, 'HH24:MI'), 'ends_at', to_char(ends_at, 'HH24:MI')))
            where starts_at is not null and ends_at is not null",
        );

        Schema::connection($this->connection)->table('vouchers', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'ends_at']));

        $db->statement("alter table vouchers add constraint vouchers_times check (times is null or (jsonb_typeof(times) = 'array' and jsonb_array_length(times) between 1 and 3))");
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);

        $db->statement('alter table vouchers drop constraint vouchers_times');

        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
        });

        // The first window only (Postgres' time takes 24:00).
        $db->statement("update vouchers set starts_at = (times->0->>'starts_at')::time, ends_at = (times->0->>'ends_at')::time where times is not null");

        Schema::connection($this->connection)->table('vouchers', fn (Blueprint $table) => $table->dropColumn(['times', 'not_on_public_holidays']));
    }
};
