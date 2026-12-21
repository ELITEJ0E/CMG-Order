<?php

namespace App\Home;

use App\Automations\Automation;
use App\Campaigns\Campaign;
use App\Customer\CustomerSearch;
use App\Segments\Segment;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * The top bar's search (CDP prototype v1.1 `searchResults`): the current Tenant's records whose name or number holds
 * the words, grouped as the palette shows them, Members, Orders, Segments, Vouchers, Campaigns and Automations. A group
 * holds at most LIMIT, with how many there are in all; an empty group is left out. Pages come from the app's own menu.
 *
 * Each group is for the staff who may open its records: Members for those who see personal data, Segments for those
 * who build them, Vouchers for Tenants with the Mobile App. Fewer than MIN_LENGTH characters find nothing here: one
 * letter is in most names.
 */
final readonly class Search
{
    public const int LIMIT = 5;

    public const int MIN_LENGTH = 2;

    /** Longer words are cut, as the lists' own searches cut them. */
    public const int MAX_LENGTH = 100;

    public function __construct(private CustomerSearch $customer) {}

    /**
     * @return list<array{group: string, total: int, items: list<array<string, mixed>>}>
     */
    public function find(string $words): array
    {
        $words = mb_substr(trim($words), 0, self::MAX_LENGTH);

        if (mb_strlen($words) < self::MIN_LENGTH) {
            return [];
        }

        $groups = [
            'members' => fn (): ?array => Gate::allows(Permission::ViewMemberPersonalData->value) ? $this->customer->members($words, self::LIMIT) : null,
            'orders' => fn (): array => $this->customer->orders($words, self::LIMIT),
            'segments' => fn (): ?array => Gate::allows(Permission::BuildSegments->value) ? $this->segments($words) : null,
            'vouchers' => fn (): ?array => Gate::allows(Entitlement::MobileApp->value) ? $this->customer->vouchers($words, self::LIMIT) : null,
            'campaigns' => fn (): array => $this->named(Campaign::query(), $words, fn (Campaign $campaign): array => [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'status' => $campaign->status->value,
            ]),
            'automations' => fn (): array => $this->named(Automation::query(), $words, fn (Automation $automation): array => [
                'id' => $automation->id,
                'name' => $automation->name,
                'trigger' => $automation->trigger->value,
            ]),
        ];

        $found = [];

        foreach ($groups as $group => $find) {
            $result = $find();

            if ($result !== null && $result['total'] > 0) {
                $found[] = ['group' => $group, ...$result];
            }
        }

        return $found;
    }

    /**
     * Segments by name, the Prebuilt ones by their name in English as they are kept, archived ones too.
     *
     * @return array{total: int, items: list<array{id: int, name: string, family: string, archived: bool}>}
     */
    private function segments(string $words): array
    {
        return $this->named(Segment::query(), $words, fn (Segment $segment): array => [
            'id' => $segment->id,
            'name' => $segment->displayName(),
            'family' => $segment->family()?->value ?? 'custom',
            'archived' => $segment->isArchived(),
        ]);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): array<string, mixed>  $item
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function named(Builder $query, string $words, callable $item): array
    {
        $query->where('name', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words).'%');

        return [
            'total' => (clone $query)->count(),
            'items' => $query->orderBy('name')->orderBy('id')->limit(self::LIMIT)->get()->map($item)->values()->all(),
        ];
    }
}
