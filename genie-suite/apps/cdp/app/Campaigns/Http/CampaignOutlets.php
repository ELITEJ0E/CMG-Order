<?php

namespace App\Campaigns\Http;

use App\Customer\Orders\OrderNames;
use App\Segments\SegmentFacts;
use Illuminate\Database\QueryException;

/**
 * The outlets Members order from, for the outlet goal and the Preferred Outlet (K5) and the Campaign page's Set-up
 * (K6): the facts' own IDs, each named as the POS names it once it sends names (OrderNames), and as itself until then.
 * None when the Member facts cannot be read.
 */
final readonly class CampaignOutlets
{
    public function __construct(private SegmentFacts $facts, private OrderNames $names) {}

    /**
     * @return list<array{id: string, name: string}>
     */
    public function all(): array
    {
        try {
            $ids = $this->facts->choices()['outlets'];
        } catch (QueryException $exception) {
            report($exception);

            return [];
        }

        $names = $this->names->of($ids)['outlets'];

        return array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? $id], $ids);
    }
}
