<?php

namespace App\Customer\Members\Imports;

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Members\Member;
use Carbon\CarbonImmutable;

/**
 * Applies one opening balances row (HITL 60): the Member's balance from the system the Tenant used before, as one
 * lot, once per Member. A balance of 0 opens nothing. The check before importing holds back the rows of phones that
 * are no Member's, or of Members who already have an opening balance; this checks again, for a Member anonymised or
 * given a balance by another import since.
 */
final readonly class ImportBalance
{
    public function __construct(private PointsLedger $ledger) {}

    /**
     * @param  array{points: int, expires_on: string|null}  $values
     * @return int the points credited
     *
     * @throws RowHeldBack
     */
    public function apply(MemberImport $import, string $phone, array $values): int
    {
        $member = Member::query()->where('phone', $phone)->first() ?? throw new RowHeldBack(__('No Member has this mobile: import their profile first.'));

        if ($values['points'] === 0) {
            return 0;
        }

        $account = MemberPoints::lockFor($member->id);

        if (PointEntry::query()->where('member_id', $member->id)->where('kind', PointKind::Opening)->exists()) {
            throw new RowHeldBack(__('This Member already has an opening balance.'));
        }

        $expiresOn = $values['expires_on'] !== null ? CarbonImmutable::parse($values['expires_on']) : null;
        $this->ledger->open($account, $values['points'], $import->id, $import->user_id, $expiresOn);

        return $values['points'];
    }
}
