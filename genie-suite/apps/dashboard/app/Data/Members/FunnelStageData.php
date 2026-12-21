<?php

namespace App\Data\Members;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One stage of the Members Acquisition Funnel for the period, with the share
 * of the stage before it that reached this one. Null on the first stage, on
 * Unique Members (orders grouped into members) and where the stage before is
 * empty. See MemberFunnel for each stage's rule.
 */
#[TypeScript(location: ['Members'])]
class FunnelStageData extends Data
{
    public function __construct(
        /** guestOrders | memberOrders | uniqueMembers | appUsers | rewardRedeemers */
        public readonly string $key,
        public readonly int $value,
        public readonly ?float $ratePct,
    ) {}
}
