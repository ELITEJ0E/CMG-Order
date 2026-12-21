<?php

namespace App\Customer\Orders\Http;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Members\Member;
use App\Customer\Orders\OrderColumn;
use App\Customer\Orders\OrderLedger;
use App\Customer\Orders\OrderNames;
use App\Customer\Orders\OrderQuery;
use App\Customer\Orders\OrderRecord;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\RecordOrderSort;
use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * All Orders (slice 12d; CDP hi-fi `transactions.html`): every POS Order the CDP recorded, for every CDP user (D3),
 * live (D2). Member IDs link to the profile only for users who may see personal data.
 */
final class TransactionsController
{
    public function index(Request $request, OrderLedger $ledger, OrderNames $names): Response
    {
        $query = OrderQuery::from($request->query());
        $period = $ledger->period($request);
        $choices = $period === null ? null : $ledger->choices($period);

        return Inertia::render('Transactions/Index', [
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            'tabs' => $period === null ? null : $ledger->tabs($period, $query),
            'list' => $period === null ? null : $ledger->page($period, $query, $ledger->count($period, $query)),
            'choices' => $choices,
            'query' => [...$query->toQuery(), 'page' => $query->page],
            'defaultColumns' => array_map(fn (OrderColumn $column): string => $column->value, OrderColumn::DEFAULTS),
            'perPageOptions' => OrderQuery::PER_PAGE,
            'tiers' => self::tiers(),
            'names' => $names->of($choices['outlet'] ?? []),
            'can' => ['viewMembers' => Gate::allows(Permission::ViewMemberPersonalData->value)],
        ]);
    }

    public function show(Request $request, PosOrder $order, OrderRecord $record, OrderNames $names): Response
    {
        $read = $record->read($order, max(1, (int) $request->integer('others', 1)), RecordOrderSort::from($request->query('others_sort'), OrderRecord::OTHERS_SORTS));
        $back = $request->query('back');
        $personal = Gate::allows(Permission::ViewMemberPersonalData->value);

        return Inertia::render('Transactions/Show', [
            ...$read,
            // The business day: a date in its year is written without the year.
            'asOf' => BusinessDay::today()->toDateString(),
            'tiers' => self::tiers(),
            'names' => $names->of([$order->outlet_id], array_column($read['lines'], 'item_id'), array_values(array_filter(array_column($read['lines'], 'category_id')))),
            // The list the order was opened from, with its filters, sort and page (D4); a Member's Visits otherwise.
            'back' => $request->query('from') === 'member' && $order->member_id !== null
                ? ['href' => "/members/{$order->member_id}", 'label' => 'member']
                : ['href' => '/transactions'.(is_string($back) && str_starts_with($back, '?') ? $back : ''), 'label' => 'list'],
            // The heading line names the Member (v1.1 `transaction.html`) to those who may see personal data.
            'memberName' => $personal && $order->member_id !== null ? Member::query()->find($order->member_id)?->name : null,
            'can' => ['viewMembers' => $personal],
        ]);
    }

    /**
     * The filtered list as a CSV (D9), every column, in its sort. Member IDs and no personal data.
     */
    public function export(Request $request, OrderLedger $ledger): StreamedResponse
    {
        $query = OrderQuery::from($request->query());
        $period = $ledger->period($request);
        $name = $period === null ? 'transactions.csv' : "transactions-{$period->start()->toDateString()}-to-{$period->end->toDateString()}.csv";

        return response()->streamDownload(function () use ($ledger, $period, $query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_values(OrderExport::HEADINGS), escape: '');

            if ($period !== null) {
                $ledger->each($period, $query, fn (array $row) => fputcsv($out, OrderExport::line($row), escape: ''));
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The programme's tiers by code, for their names.
     *
     * @return array<string, string>
     */
    private static function tiers(): array
    {
        return collect(app(ProgrammeTerms::class)->current()['tiers'])->mapWithKeys(fn (array $tier): array => [$tier['code'] => $tier['name']])->all();
    }
}
