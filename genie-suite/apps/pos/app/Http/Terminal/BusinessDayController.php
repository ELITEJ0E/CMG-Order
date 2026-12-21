<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Domain\Staff\Permission;
use App\Domain\Sync\Approval;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Http\Reports\BusinessDate;
use App\Http\Reports\ZReportResource;
use App\Models\BusinessDay;
use App\Reports\DayRecords;
use App\Reports\EndOfDayChecks;
use App\Reports\ZReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The outlet's business day at its end (B7): the checks, the close, and its Z-reports. A day opens on a device, offline
 * (BusinessDayOpened); it closes here, online, as only the server has every counter's records.
 */
final class BusinessDayController
{
    /**
     * End of day.
     *
     * The day's end-of-day checks and its summary so far, from what every counter of the outlet has sent: what the
     * close screen shows. Each blocking check that fails (`passed` false) blocks the close unless the manager gives a
     * reason. Send the device's outbox first, so its own records are counted.
     */
    #[RespondsWithProblem(404, 'day_not_open', 'The outlet has no business day of the date: it was never opened.')]
    public function endOfDay(CurrentDevice $device, string $date, EndOfDayChecks $checks, DayRecords $records): JsonResponse
    {
        $day = $this->day($device, $date);

        return new JsonResponse([
            /** @format date */
            'business_date' => $day->date(),
            /** @var 'open'|'closed' */
            'status' => $day->status->value,
            /**
             * The checks, in order: `orders_cleared`, `kitchen_cleared` (each round not collected: `order_id`,
             * `display_number`, `round_id`, `status`), `drawers_counted`, `staff_clocked_out` (blocking), then
             * `cash_pickups` and `card_settlement` (for information).
             *
             * @var list<array{code: string, blocking: bool, passed: bool, count: int, total: int|null, items: list<array<string, mixed>>, note: string|null}>
             */
            'checks' => $checks->of($device->get()->outlet_id, $day->date()),
            /**
             * resources/contracts/reports/summary.schema.json, for the whole outlet.
             *
             * @var array<string, mixed>
             */
            'summary' => $records->summary($device->get()->outlet_id, $day->date()),
        ]);
    }

    /**
     * Close the business day.
     *
     * Closes the outlet's business day and issues its Z-report, `Z-YYYYMMDD-01`, as the answer. A manager closes it:
     * `staff_id` holds `close_business_day`, or `approval` is a manager's PIN for it. Blocking checks that fail need
     * a `reason` (kept on the Z-report); without one the close is refused with the failing `checks`. Sales sent later
     * under the day are applied, flagged `after_day_close`, and counted in a supplementary Z-report (`-02`, …); the
     * first never changes.
     */
    #[RespondsWithProblem(403, 'manager_approval_required', 'Neither `staff_id` nor the approver is an active manager of the outlet who may close the business day.')]
    #[RespondsWithProblem(404, 'day_not_open', 'The outlet has no business day of the date: it was never opened.')]
    #[RespondsWithProblem(409, 'day_already_closed', 'The business day is closed already: read its Z-reports.')]
    #[RespondsWithProblem(409, 'end_of_day_blocked', 'Blocking end-of-day checks fail and no `reason` was given: `checks` lists them.')]
    #[RespondsWithProblem(409, 'training_mode', 'The counter is in training mode: end training first.')]
    public function close(Request $request, CurrentDevice $device, string $date, ZReports $zReports): JsonResponse
    {
        $data = $request->validate([
            /**
             * The staff member signed in on the device, who closes the day.
             *
             * @format uuid
             */
            'staff_id' => ['required', 'uuid'],
            /** A manager's PIN on the device, when `staff_id` may not close the day. */
            'approval' => ['nullable', 'array:staff_id,permission'],
            /** @format uuid */
            'approval.staff_id' => ['required_with:approval', 'uuid'],
            /** @var 'close_business_day' */
            'approval.permission' => ['required_with:approval', Rule::in([Permission::CloseBusinessDay->value])],
            /** Why the day closes with blocking checks failing; kept on the Z-report. */
            'reason' => ['nullable', 'string', 'min:1', 'max:200'],
        ]);

        $approval = isset($data['approval']) ? new Approval($data['approval']['staff_id'], Permission::from($data['approval']['permission'])) : null;
        $report = $zReports->close($device->get(), BusinessDate::from($date), $data['staff_id'], $approval, $data['reason'] ?? null);

        return (new ZReportResource($report))->response()->setStatusCode(201);
    }

    /**
     * The day's Z-reports.
     *
     * Every Z-report issued for the outlet's business day, the close's first, then the supplementary ones: what a
     * device prints or shows again. None while the day is open.
     */
    #[RespondsWithProblem(404, 'day_not_open', 'The outlet has no business day of the date: it was never opened.')]
    public function zReports(CurrentDevice $device, string $date): AnonymousResourceCollection
    {
        return ZReportResource::collection($this->day($device, $date)->zReports()->get());
    }

    /** @throws ApiProblem 404 `day_not_open` */
    private function day(CurrentDevice $device, string $date): BusinessDay
    {
        return BusinessDay::query()
            ->where(['outlet_id' => $device->get()->outlet_id, 'business_date' => BusinessDate::from($date)])
            ->first()
            ?? throw new ApiProblem(404, 'day_not_open', "The outlet has no business day {$date}: it was never opened.");
    }
}
