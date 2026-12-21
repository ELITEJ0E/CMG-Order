<?php

namespace App\Reports;

use App\Domain\BusinessDay\BusinessDay;
use App\Domain\BusinessDay\BusinessDayDocument;
use App\Domain\BusinessDay\BusinessDayReducer;
use App\Domain\Report\EndOfDay;
use App\Domain\Report\ZReport;
use App\Domain\Staff\Permission;
use App\Domain\Sync\Approval;
use App\Domain\Sync\Time;
use App\Http\Api\ApiProblem;
use App\Models\BusinessDay as BusinessDayRecord;
use App\Models\Device;
use App\Models\Outlet;
use App\Models\ZReport as ZReportRecord;
use App\Staff\ManagerApproval;
use App\Sync\BusinessDayStore;
use App\Sync\ChangeFeed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Closes business days and issues their Z-reports (B7). An issued Z-report is never changed.
 *
 * - The close (`close()`) needs the network: only the server has every counter's records. It takes the day's row for
 *   update, so every command filed under the day has committed, or will find it closed; runs the end-of-day checks;
 *   closes the day, whose change in the outlet's feed is the last the day's first Z-report counts; and issues
 *   `Z-YYYYMMDD-01` from the day's records final by then.
 * - Records that reach the day after it (flagged `after_day_close`) mark it in `unreported_days`. After each batch of
 *   commands, `issueDue()` issues a supplementary Z-report for each day so marked, counting the day's records that
 *   became final since its last one: `-02`, `-03`, ….
 */
final readonly class ZReports
{
    public function __construct(
        private ChangeFeed $feed,
        private DayRecords $records,
        private EndOfDayChecks $checks,
        private BusinessDayStore $days,
        private BusinessDayReducer $reducer,
    ) {}

    /**
     * Closes the device's outlet's business day of the date, by `$staffId`, and issues its first Z-report.
     *
     * @throws ApiProblem 403 `manager_approval_required`, 404 `day_not_open`, 409 `day_already_closed`,
     *                    409 `end_of_day_blocked` (with the failing `checks`)
     */
    public function close(Device $device, string $businessDate, string $staffId, ?Approval $approval, ?string $reason): ZReportRecord
    {
        ManagerApproval::assert($device->outlet_id, $staffId, $approval, Permission::CloseBusinessDay, 'Closing the business day needs a manager: their PIN, as the approval for close_business_day.');

        return DB::transaction(function () use ($device, $businessDate, $staffId, $approval, $reason): ZReportRecord {
            $day = $this->days->lockForUpdate($device->outlet_id, $businessDate)
                ?? throw new ApiProblem(404, 'day_not_open', "The outlet has no business day {$businessDate}: it was never opened.");
            if ($day->isClosed()) {
                throw new ApiProblem(409, 'day_already_closed', "The business day {$businessDate} is closed already: its Z-reports are issued.");
            }

            $checks = $this->checks->of($device->outlet_id, $businessDate);
            $failing = EndOfDay::failing($checks);
            if ($failing !== [] && $reason === null) {
                throw new ApiProblem(409, 'end_of_day_blocked', 'End-of-day checks fail: clear them, or close with a manager\'s reason.', ['checks' => $failing]);
            }

            $closed = $this->reducer->close($day, $staffId, CarbonImmutable::now());
            $through = $this->feed->append($device->tenant_id, $closed->outletId, ChangeFeed::BUSINESS_DAY, $closed->id, BusinessDayDocument::toArray($closed), null);
            $this->days->save($closed, $device->tenant_id);

            return $this->issue($closed, $device->tenant_id, 1, 0, $through, $staffId, $approval, $reason, $checks);
        });
    }

    /**
     * Issues a supplementary Z-report for each closed day of the outlet that records reached since its last one.
     */
    public function issueDue(string $outletId): void
    {
        foreach (DB::table('unreported_days')->where('outlet_id', $outletId)->pluck('business_day_id') as $dayId) {
            DB::transaction(function () use ($dayId): void {
                $record = BusinessDayRecord::query()->withoutGlobalScope('tenant')->lockForUpdate()->find($dayId);
                $last = ZReportRecord::query()->withoutGlobalScope('tenant')->where('business_day_id', $dayId)->orderByDesc('sequence')->first();

                if ($record !== null && $last !== null) {
                    $day = BusinessDayDocument::fromArray($record->document);
                    $head = $this->feed->head($day->outletId);

                    if ($day->isClosed() && $this->records->any($day->outletId, $day->businessDate, [$last->through_change, $head])) {
                        $this->issue($day, $record->tenant_id, $last->sequence + 1, $last->through_change, $head, null, null, null, []);
                    }
                }

                DB::table('unreported_days')->where('business_day_id', $dayId)->delete();
            });
        }
    }

    /**
     * Marks a closed day as having records past its last Z-report, in the command's transaction: done last, as it
     * may wait for another command marking the same day.
     */
    public function markDue(BusinessDay $day, int $tenantId): void
    {
        DB::table('unreported_days')->insertOrIgnore(['business_day_id' => $day->id, 'tenant_id' => $tenantId, 'outlet_id' => $day->outletId]);
    }

    /**
     * @param  list<array<string, mixed>>  $checks
     */
    private function issue(BusinessDay $day, int $tenantId, int $sequence, int $from, int $through, ?string $closedBy, ?Approval $approval, ?string $reason, array $checks): ZReportRecord
    {
        $outlet = Outlet::query()->withoutGlobalScope('tenant')->findOrFail($day->outletId);
        $id = (string) Str::uuid7();
        $issuedAt = CarbonImmutable::now();
        $document = ZReport::document(
            id: $id,
            businessDate: $day->businessDate,
            sequence: $sequence,
            outlet: ['id' => $outlet->id, 'name' => $outlet->name],
            issuedAt: Time::format($issuedAt),
            closedBy: $closedBy,
            approval: $approval === null ? null : ['staff_id' => $approval->staffId, 'permission' => $approval->permission->value],
            reason: $reason,
            checks: $checks,
            summary: $this->records->summary($day->outletId, $day->businessDate, range: [$from, $through]),
        );

        $report = (new ZReportRecord)->forceFill([
            'id' => $id,
            'tenant_id' => $tenantId,
            'outlet_id' => $day->outletId,
            'business_day_id' => $day->id,
            'business_date' => $day->businessDate,
            'sequence' => $sequence,
            'number' => $document['number'],
            'supplementary_of' => $sequence === 1 ? null : ZReportRecord::query()->withoutGlobalScope('tenant')->where(['business_day_id' => $day->id, 'sequence' => 1])->value('id'),
            'through_change' => $through,
            'closed_by' => $closedBy,
            'issued_at' => $issuedAt,
            'document' => $document,
        ]);
        $report->save();

        return $report;
    }
}
