<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Models\Counter;
use App\Reports\DayRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class ReportController
{
    /**
     * Day summary.
     *
     * The summary report of a business day of the device's outlet (resources/contracts/reports/summary.schema.json):
     * sales, payments by tender, drawers and cash, and the flagged orders, from what every counter has sent. With
     * `counter`, that counter's only: its orders, the payments it took, its drawers. Any date: one with no records
     * is all zeros.
     *
     * @response array{business_date: string, counter: array{id: string, number: int, name: string}|null, sales: array{gross: int, discount: int, net: int, service_charge: int, tax: int, total: int}, orders: array{completed: int, cancelled: int, voided: int, refunded: int}, payments: array{count: int, amount: int, rounding: int, collected: int}, tenders: list<array{tender: string, count: int, collected: int, online: int, offline: int}>, refunds: array{count: int, amount: int, rounding: int, total: int, sales: array{gross: int, discount: int, net: int, service_charge: int, tax: int, total: int}, tenders: list<array{tender: string, count: int, refunded: int}>}, drawers: list<array<string, mixed>>, cash: array{expected: int, counted: int, variance: int, uncounted: int}, flagged_orders: list<array{order_id: string, display_number: string, status: string, flags: list<string>}>}
     */
    public function summary(Request $request, CurrentDevice $device, DayRecords $records): JsonResponse
    {
        $data = $request->validate([
            /**
             * The business date.
             *
             * @example 2026-12-10
             */
            'date' => ['required', 'date_format:Y-m-d'],
            /**
             * A counter of the outlet, for its figures only.
             *
             * @format uuid
             */
            'counter' => ['sometimes', 'uuid', $this->outletCounter($device)],
        ]);

        $counter = isset($data['counter']) ? Counter::query()->findOrFail($data['counter']) : null;

        return new JsonResponse($records->summary($device->get()->outlet_id, $data['date'], $counter));
    }

    private function outletCounter(CurrentDevice $device): Exists
    {
        return Rule::exists('counters', 'id')->where('outlet_id', $device->get()->outlet_id);
    }
}
