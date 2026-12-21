<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;

/**
 * Who a Campaign can reach today, and who it cannot (CDP v1.1 `members.html`'s Reachable drawer, gaps W6): the Members
 * whose account is open, by the combination of broadcast channels they consent to now, each Member in one. The rest
 * are apart by why: no consent at all, Do Not Direct Market (HITL 10a), or consent only to channels the CDP does not
 * broadcast on. Counts only, never a Member: the customer analytics read it, as the seam the Customer API opens to them
 * (ADR-025).
 *
 * Broadcast channels are SMS, WhatsApp, and app push for a Tenant with the Mobile App (`MemberList::reachableChannels`):
 * counted by consent, as the Campaign builder's Reach counts SMS and WhatsApp, since whether a number is on WhatsApp
 * is known only as a message goes out. Without the Mobile App a Member who consents to push only cannot be reached.
 */
final readonly class MemberReach
{
    /** The broadcast channels, in the order a combination names them. */
    public const CHANNELS = ['sms', 'whatsapp', 'push'];

    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @return array{channels: list<string>, members: int, reachable: int, combinations: list<array{channels: list<string>, members: int}>, noConsent: int, doNotMarket: int, otherChannels: int}
     *
     * @throws TenantNotSet
     */
    public function today(bool $push): array
    {
        $tenantId = $this->tenant->id();
        $dnd = MemberColumn::DND_SQL;
        $rows = CustomerDatabase::connection()->select(<<<SQL
            with consents as (
                select
                    member_id,
                    bool_or(granted) filter (where channel = 'sms') as sms,
                    bool_or(granted) filter (where channel = 'whatsapp') as whatsapp,
                    bool_or(granted) filter (where channel = 'push') as push,
                    bool_or(granted) as any
                from member_current_consents
                where tenant_id = ?
                group by member_id
            )
            select
                coalesce(consents.sms, false) as sms,
                coalesce(consents.whatsapp, false) as whatsapp,
                coalesce(consents.push, false) as push,
                coalesce(consents.any, false) as any,
                (not coalesce(consents.any, false) and {$dnd}) as dnd,
                count(*) as members
            from members
            left join consents on consents.member_id = members.id
            where members.tenant_id = ? and members.deleted_at is null
            group by 1, 2, 3, 4, 5
            SQL, [$tenantId, $tenantId]);

        $channels = MemberList::reachableChannels($push);
        $combinations = [];
        $figures = ['members' => 0, 'noConsent' => 0, 'doNotMarket' => 0, 'otherChannels' => 0];

        foreach ($rows as $row) {
            $members = (int) $row->members;
            $figures['members'] += $members;
            $on = array_values(array_filter(self::CHANNELS, fn (string $channel): bool => in_array($channel, $channels, true) && (bool) $row->{$channel}));

            if ($on !== []) {
                $key = implode('+', $on);
                $combinations[$key] = ['channels' => $on, 'members' => ($combinations[$key]['members'] ?? 0) + $members];
            } else {
                $figures[match (true) {
                    (bool) $row->any => 'otherChannels',
                    (bool) $row->dnd => 'doNotMarket',
                    default => 'noConsent',
                }] += $members;
            }
        }

        // In one order whatever the rows' order: SMS's first, then WhatsApp's, then push alone; more channels first.
        uksort($combinations, fn (string $a, string $b): int => self::rank($a) <=> self::rank($b));

        return [
            'channels' => $channels,
            'members' => $figures['members'],
            'reachable' => array_sum(array_column($combinations, 'members')),
            'combinations' => array_values($combinations),
            'noConsent' => $figures['noConsent'],
            'doNotMarket' => $figures['doNotMarket'],
            'otherChannels' => $figures['otherChannels'],
        ];
    }

    /**
     * A combination's place: a digit per channel, 0 when it has it (`sms+whatsapp` 001 before `sms` 011 before `whatsapp` 101).
     */
    private static function rank(string $combination): string
    {
        $on = explode('+', $combination);

        return implode('', array_map(fn (string $channel): string => in_array($channel, $on, true) ? '0' : '1', self::CHANNELS));
    }
}
