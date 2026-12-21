<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How tiers are counted (CDP HITL 35, group C3): each version of the loyalty programme says what a tier is counted on
 * (the 12 months up to the day, or the calendar year), how often tiers are reviewed (monthly, quarterly, yearly) and
 * how a Member moves down (one tier at a time, or to the tier they qualify for). Thresholds become qualifying points,
 * an order's points at the base rate: each version's RM thresholds are converted at its own base rate, so a Member
 * reaches the same tier on the same orders. Every version so far counted as the defaults do now.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('loyalty_programme_versions', function (Blueprint $table) {
            $table->string('tier_period', 20)->default('rolling_12');
            $table->string('tier_review', 20)->default('monthly');
            $table->string('tier_move_down', 20)->default('qualified');
        });

        $db = DB::connection($this->connection);
        $db->statement("alter table loyalty_programme_versions add constraint loyalty_programme_versions_tier_period check (tier_period in ('rolling_12', 'calendar_year'))");
        $db->statement("alter table loyalty_programme_versions add constraint loyalty_programme_versions_tier_review check (tier_review in ('monthly', 'quarterly', 'yearly'))");
        $db->statement("alter table loyalty_programme_versions add constraint loyalty_programme_versions_tier_move_down check (tier_move_down in ('one_tier', 'qualified'))");

        $this->convert(fn (array $tier, int $rate): array => [
            'code' => $tier['code'],
            'name' => $tier['name'],
            // Sen at hundredths of a point per RM1: RM1,500 at 1 point per RM1 is 1,500 points.
            'from_points' => (int) round($tier['from_collected'] * $rate / 10000),
            'multiplier_bp' => $tier['multiplier_bp'],
        ]);
    }

    public function down(): void
    {
        $this->convert(fn (array $tier, int $rate): array => [
            'code' => $tier['code'],
            'name' => $tier['name'],
            'from_collected' => (int) round($tier['from_points'] * 10000 / $rate),
            'multiplier_bp' => $tier['multiplier_bp'],
        ]);

        Schema::connection($this->connection)->table('loyalty_programme_versions', function (Blueprint $table) {
            $table->dropColumn(['tier_period', 'tier_review', 'tier_move_down']);
        });
    }

    /**
     * Rewrites every version's tiers. The versions refuse any change, so this steps past the trigger once.
     *
     * @param  Closure(array<string, mixed>, int): array<string, mixed>  $tier
     */
    private function convert(Closure $tier): void
    {
        $db = DB::connection($this->connection);
        $db->statement('alter table loyalty_programme_versions disable trigger loyalty_programme_versions_never_change');

        foreach ($db->table('loyalty_programme_versions')->select(['id', 'points_per_ringgit', 'tiers'])->orderBy('id')->get() as $version) {
            $rate = max(1, (int) round((float) $version->points_per_ringgit * 100));
            $tiers = array_map(fn (array $one): array => $tier($one, $rate), json_decode($version->tiers, true));
            $db->table('loyalty_programme_versions')->where('id', $version->id)->update(['tiers' => json_encode($tiers)]);
        }

        $db->statement('alter table loyalty_programme_versions enable trigger loyalty_programme_versions_never_change');
    }
};
