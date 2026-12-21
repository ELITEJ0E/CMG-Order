<?php

declare(strict_types=1);

use App\Domain\Report\DaySummary;
use App\Domain\Report\ReportCounter;
use App\Domain\Report\ReportDrawer;
use App\Domain\Report\ReportOrder;
use App\Domain\Report\ReportPayment;
use App\Domain\Report\ReportRefund;
use App\Domain\Report\ZReport;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Tests\Unit\Domain\Sync\SyncCases;

const REPORTS = __DIR__.'/../../../../resources/contracts/reports';

/** @return array<string, list<array<string, mixed>>> each shared summary case, by name */
function summaryCases(): array
{
    $fixture = json_decode((string) file_get_contents(REPORTS.'/cases/summary.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_combine(array_column($fixture['cases'], 'name'), array_map(fn (array $case) => [$case], $fixture['cases']));
}

/** @return list<string> what is wrong with `$value` as `$path` under resources/contracts says */
function reportContractErrors(mixed $value, string $path): array
{
    $validator = new Validator(max_errors: 10, stop_at_first_error: false);
    $validator->resolver()->registerPrefix('https://pos.genie.test/contracts/', REPORTS.'/../');
    $result = $validator->validate(json_decode(json_encode($value, JSON_THROW_ON_ERROR)), "https://pos.genie.test/contracts/{$path}");

    return $result->isValid() ? [] : array_map(
        fn (string $pointer, array $messages) => "{$pointer}: ".implode('; ', $messages),
        array_keys($errors = (new ErrorFormatter)->format($result->error())),
        $errors,
    );
}

/** @param  array<string, mixed>  $input */
function summaryOf(array $input): array
{
    return DaySummary::of(
        $input['business_date'],
        $input['counter'] === null ? null : ReportCounter::fromArray($input['counter']),
        array_map(ReportOrder::fromArray(...), $input['orders']),
        array_map(ReportPayment::fromArray(...), $input['payments']),
        array_map(ReportRefund::fromArray(...), $input['refunds']),
        array_map(ReportDrawer::fromArray(...), $input['drawers']),
    );
}

it('makes the summary each shared case expects', function (array $case) {
    expect(SyncCases::canonical(summaryOf($case['input'])))->toBe(SyncCases::canonical($case['expected']));
})->with(summaryCases());

it('holds each expected summary to the summary schema', function (array $case) {
    expect(reportContractErrors($case['expected'], 'reports/summary.schema.json'))->toBe([]);
})->with(summaryCases());

it('numbers Z-reports by date and sequence, a supplementary one naming the first', function () {
    $summary = summaryOf(summaryCases()['a day with no records'][0]['input']);
    $first = ZReport::document('0193b000-0000-7000-8000-00000000f001', '2026-12-10', 1, ['id' => '0193a000-0000-7000-8000-000000000001', 'name' => 'Hungry House KLCC'], '2026-12-10T15:00:00.000Z', '0193a000-0000-7000-8000-000000000102', null, null, [], $summary);
    $second = ZReport::document('0193b000-0000-7000-8000-00000000f002', '2026-12-10', 2, ['id' => '0193a000-0000-7000-8000-000000000001', 'name' => 'Hungry House KLCC'], '2026-12-11T01:00:00.000Z', null, null, null, [], $summary);

    expect($first['number'])->toBe('Z-20261210-01')
        ->and($first['supplementary_of'])->toBeNull()
        ->and($second['number'])->toBe('Z-20261210-02')
        ->and($second['supplementary_of'])->toBe('Z-20261210-01')
        ->and(reportContractErrors($first, 'reports/z-report.schema.json'))->toBe([])
        ->and(reportContractErrors($second, 'reports/z-report.schema.json'))->toBe([]);
});
