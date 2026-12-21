<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Messaging\OptOutLink;

/**
 * Opting out of marketing on the opt-out page, and back in (slices 9b and 9d, ADR-033 and ADR-037). Opting out
 * withdraws every channel at the Member's Tenant. Opting back in turns on exactly what the page turned off (D5): each
 * channel whose current consent is the page's withdrawal. A withdrawal is only recorded over a grant, so those are
 * the channels the Member had agreed to; one turned off anywhere else stays off.
 */
final readonly class OptOuts
{
    public function __construct(private SelfService $members) {}

    /**
     * The Member an opt-out link's code names, at any Tenant, deleted or not.
     *
     * @return array{member_id: string, tenant_id: int}|null
     */
    public function named(string $code): ?array
    {
        if (preg_match('/^[0-9A-Za-z]{'.OptOutLink::CODE_LENGTH.'}$/', $code) !== 1) {
            return null;
        }

        $member = Member::withoutGlobalScope('tenant')->withTrashed()->where('opt_out_code', $code)->first(['id', 'tenant_id']);

        return $member === null ? null : ['member_id' => $member->id, 'tenant_id' => $member->tenant_id];
    }

    /**
     * Withdraws marketing on every channel. Doing it again adds no rows.
     */
    public function optOut(Member $member): void
    {
        $this->members->setConsent($member, array_fill_keys(array_column(Channel::cases(), 'value'), false), ConsentSource::OptOutPage);
    }

    /**
     * Grants again each channel the page withdrew (D7).
     *
     * @return bool whether any channel was turned back on
     */
    public function optIn(Member $member): bool
    {
        return CustomerDatabase::transaction(function () use ($member): bool {
            Member::query()->whereKey($member->id)->lockForUpdate()->sole();

            // Filtered after `current()` picks each channel's latest row, never before it.
            $withdrawn = MemberConsent::current()->where('member_id', $member->id)->get()
                ->filter(fn (MemberConsent $row): bool => ! $row->granted && $row->source === ConsentSource::OptOutPage)
                ->map(fn (MemberConsent $row): string => $row->channel->value)
                ->values()
                ->all();

            if ($withdrawn === []) {
                return false;
            }

            $this->members->setConsent($member, array_fill_keys($withdrawn, true), ConsentSource::OptInPage);

            return true;
        });
    }
}
