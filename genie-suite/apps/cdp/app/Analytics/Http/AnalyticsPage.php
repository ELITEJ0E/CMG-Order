<?php

namespace App\Analytics\Http;

use App\Analytics\Period;
use App\Warehouse\FactsAsOf;
use App\Warehouse\LifecycleHistory;
use Closure;
use Genie\Auth\Access\Permission;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * What every customer analytics page starts with (slice 12): the as-of date, the Tenant's first order and the period
 * (D7, D12). The warehouse is another database, so when it cannot be read the page still opens and says so.
 */
final readonly class AnalyticsPage
{
    public function __construct(private LifecycleHistory $history) {}

    /**
     * The period the request asks for (`period`, `compare`, `align`; none, the default), then what the page reads for
     * it. Before the first build or the Tenant's first order there is nothing to read yet.
     *
     * @param  Closure(Period, FactsAsOf): array<string, mixed>  $read
     * @return array<string, mixed>
     */
    public function read(?Request $request, Closure $read): array
    {
        try {
            $asOf = FactsAsOf::latest();
            $firstOrderOn = $asOf === null ? null : $this->history->firstOrderOn();

            if ($asOf === null || $firstOrderOn === null) {
                return ['unavailable' => false, 'asOf' => $asOf?->date->toDateString(), 'firstOrderOn' => null, 'period' => null];
            }

            $period = Period::fromRequest($request, $asOf->date, $firstOrderOn);

            return [
                'unavailable' => false,
                'asOf' => $asOf->date->toDateString(),
                'firstOrderOn' => $firstOrderOn->toDateString(),
                'period' => $period->toArray(),
                ...$read($period, $asOf),
            ];
        } catch (QueryException $exception) {
            report($exception);

            return ['unavailable' => true, 'asOf' => null, 'firstOrderOn' => null, 'period' => null];
        }
    }

    /**
     * Whether *Save as Segment* is offered (D11).
     */
    public static function canBuild(): bool
    {
        return Gate::allows(Permission::BuildSegments->value);
    }
}
