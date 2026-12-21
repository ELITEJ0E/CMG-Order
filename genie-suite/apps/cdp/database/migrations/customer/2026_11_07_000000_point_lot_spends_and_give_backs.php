<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Refunds give back what the order spent (slice 06b). `point_lot_spends` records which lots each entry took from
     * or returned to (D7), so points given back go to their own lots (D2, D6). A Voucher reservation records when its
     * copy was given back (D10). The spends made before are rebuilt by replaying each Member's ledger (D8).
     */
    public function up(): void
    {
        Schema::create('point_lot_spends', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id');
            $table->foreignId('point_entry_id')->constrained('point_entries');
            $table->foreignId('point_lot_id')->constrained('point_lots');
            // Taken from the lot; negative when given back to it. For each lot, its points are the sum of these and
            // what remains.
            $table->bigInteger('points');
            // Rebuilt by the replay below, not written as the entry was posted.
            $table->boolean('inferred')->default(false);

            $table->primary(['point_entry_id', 'point_lot_id']);
            $table->index(['tenant_id', 'point_lot_id']);
        });

        DB::statement('create trigger point_lot_spends_never_change before update or delete on point_lot_spends for each row execute function refuse_change()');

        Schema::table('reservations', function (Blueprint $table) {
            // A Voucher reservation whose copy a void or full refund of its order gave back.
            $table->timestampTz('returned_at')->nullable()->after('released_at');
        });

        $this->replay();
    }

    public function down(): void
    {
        Schema::table('reservations', fn (Blueprint $table) => $table->dropColumn('returned_at'));
        Schema::dropIfExists('point_lot_spends');
    }

    /**
     * Rebuilds the spends of each Member's debits by replaying their ledger with the ledger's rules: a credit's lot
     * opens with all its points; an expiry takes every lot due by the day it ran; a take-back takes from the order's
     * own lot first; anything else takes the lots that expire first. A Member whose replay does not end with every
     * lot's stored `remaining` gets no rows, and is listed.
     */
    private function replay(): void
    {
        $lots = DB::table('point_lots')->orderBy('id')->get()->keyBy('point_entry_id');
        $disagree = [];

        DB::table('point_entries')->orderBy('tenant_id')->orderBy('member_id')->orderBy('id')
            ->get(['id', 'tenant_id', 'member_id', 'kind', 'points', 'pos_order_id', 'recorded_at'])
            ->groupBy(fn (object $entry): string => "{$entry->tenant_id}:{$entry->member_id}")
            ->each(function (Collection $entries) use ($lots, &$disagree): void {
                /** @var array<int, object{id: int, points: int, remaining: int, stored: int, expires_on: string|null, pos_order_id: string|null}> $open */
                $open = [];
                $rows = [];

                foreach ($entries as $entry) {
                    if (isset($lots[$entry->id])) {
                        $lot = $lots[$entry->id];
                        $open[$lot->id] = (object) ['id' => $lot->id, 'points' => (int) $lot->points, 'remaining' => (int) $lot->points, 'stored' => (int) $lot->remaining, 'expires_on' => $lot->expires_on, 'pos_order_id' => $lot->pos_order_id];

                        continue;
                    }

                    if ($entry->points >= 0) {
                        continue;
                    }

                    $left = -$entry->points;

                    foreach ($this->drawOrder($open, $entry) as $lot) {
                        if ($left === 0) {
                            break;
                        }

                        $take = $entry->kind === 'expire' ? $lot->remaining : min($left, $lot->remaining);
                        $lot->remaining -= $take;
                        $left -= $take;
                        $rows[] = ['tenant_id' => $entry->tenant_id, 'point_entry_id' => $entry->id, 'point_lot_id' => $lot->id, 'points' => $take, 'inferred' => true];
                    }
                }

                if (collect($open)->contains(fn (object $lot): bool => $lot->remaining !== $lot->stored)) {
                    $disagree[] = "{$entries->first()->tenant_id}:{$entries->first()->member_id}";

                    return;
                }

                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('point_lot_spends')->insert($chunk);
                }
            });

        if ($disagree !== []) {
            echo '  point_lot_spends: no spends rebuilt for '.count($disagree).' Member(s) whose replay disagrees with their lots: '.implode(', ', $disagree).PHP_EOL;
        }
    }

    /**
     * The open lots, in the order the entry took from them.
     *
     * @param  array<int, object>  $open
     * @return list<object>
     */
    private function drawOrder(array $open, object $entry): array
    {
        $lots = array_values(array_filter($open, fn (object $lot): bool => $lot->remaining > 0));

        if ($entry->kind === 'expire') {
            $day = CarbonImmutable::parse($entry->recorded_at)->setTimezone('Asia/Kuala_Lumpur')->toDateString();

            return array_values(array_filter($lots, fn (object $lot): bool => $lot->expires_on !== null && $lot->expires_on <= $day));
        }

        $orderFirst = $entry->kind === 'order_change' ? $entry->pos_order_id : null;

        usort($lots, fn (object $a, object $b): int => [$orderFirst !== null && $b->pos_order_id === $orderFirst, $a->expires_on === null, $a->expires_on, $a->id]
            <=> [$orderFirst !== null && $a->pos_order_id === $orderFirst, $b->expires_on === null, $b->expires_on, $b->id]);

        return $lots;
    }
};
