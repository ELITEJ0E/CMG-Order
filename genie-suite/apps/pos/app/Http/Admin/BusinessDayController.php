<?php

namespace App\Http\Admin;

use App\Http\Api\ApiProblem;
use App\Http\Reports\BusinessDate;
use App\Http\Reports\ZReportResource;
use App\Models\BusinessDay;
use App\Models\DrawerSession;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * An outlet's business days and what they issued (B7), to read: the devices open and close them.
 */
final class BusinessDayController
{
    public const DEFAULT_LIMIT = 31;

    public const MAX_LIMIT = 366;

    /**
     * An outlet's business days.
     *
     * The latest first. Page back with `before`: the last `business_date` of the page.
     */
    public function index(Request $request, Outlet $outlet): AnonymousResourceCollection
    {
        $data = $request->validate([
            /**
             * Only days before this date.
             *
             * @example 2026-11-01
             */
            'before' => ['sometimes', 'date_format:Y-m-d'],
            /**
             * Days per answer.
             *
             * @default 31
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
        ]);

        return BusinessDayResource::collection($outlet->businessDays()
            ->when(isset($data['before']), fn (Builder $query) => $query->where('business_date', '<', $data['before']))
            ->orderByDesc('business_date')
            ->limit((int) ($data['limit'] ?? self::DEFAULT_LIMIT))
            ->get());
    }

    /**
     * A business day's Z-reports.
     *
     * The close's first, then its supplementary ones (sales that reached the day after it closed). None while the
     * day is open.
     */
    public function zReports(Outlet $outlet, string $date): AnonymousResourceCollection
    {
        return ZReportResource::collection($this->day($outlet, $date)->zReports()->get());
    }

    /**
     * A business day's drawer sessions.
     *
     * Each counter's drawer sessions of the day, with their movements (opening float, floats added, pickups, no-sale
     * openings, the count) and how far the count was off, in the order they opened.
     */
    public function drawerSessions(Outlet $outlet, string $date): AnonymousResourceCollection
    {
        $day = $this->day($outlet, $date);

        return DrawerSessionResource::collection(DrawerSession::query()
            ->where(['outlet_id' => $outlet->id, 'business_date' => $day->date()])
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get());
    }

    /** @throws ApiProblem 404 `not_found` */
    private function day(Outlet $outlet, string $date): BusinessDay
    {
        return $outlet->businessDays()->where('business_date', BusinessDate::from($date))->first()
            ?? throw new ApiProblem(404, 'not_found', 'There is no such endpoint or resource.');
    }
}
