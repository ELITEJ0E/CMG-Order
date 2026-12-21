<?php

namespace App\Customer\Vouchers;

use App\Campaigns\VoucherCarrier;
use App\Customer\BusinessDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Where a Voucher is in its life, as every list and page shows it (CDP prototype v1.1 `voucher-data.js` `statusOf`;
 * HITL 104): Draft, Ready, Scheduled, Running, Paused or Ended. A Draft is an unfinished save (ADR-041 §3), a Draft
 * whatever its days, which it may not have yet; Create Voucher makes it active, which is Ready, Scheduled or Running by
 * its first day, its issues and what gives it:
 *
 * - **Scheduled** when its first day is still to come, or, never issued and given by nothing now, a Scheduled Campaign
 *   carries it: it starts on the earlier of its first day and a Campaign's first send, or at that Campaign's first send
 *   (a day not set yet when the Campaign has no send scheduled).
 * - **Ready** when it has started, has never been issued and nothing gives it: no live Campaign, no Automation that
 *   is on, no Reward in the shop, no tier's or referral's reward. Its note: not in a campaign yet.
 * - **Running** otherwise. A Direct to Wallet Voucher is in Wallets from its first day (ADR-049), so it is Running
 *   then, never Ready; so is a promo Voucher with a batch of codes to collect (ADR-050).
 */
final readonly class VoucherStage
{
    /**
     * @param  'draft'|'ready'|'scheduled'|'running'|'paused'|'ended'  $key
     * @param  string|null  $startsOn  a Scheduled Voucher's start, its first day or its Campaign's first send (YYYY-MM-DD);
     *                                 null when its Campaign has no send scheduled yet
     * @param  string|null  $campaign  the Campaign whose first send starts a Scheduled Voucher
     */
    private function __construct(public string $key, public ?string $startsOn = null, public ?string $campaign = null) {}

    /**
     * @param  list<VoucherCarrier>  $carriers  the Campaigns and Automations that give it (VoucherCarriers)
     * @param  bool  $rewarded  a Reward in the shop, a tier's reward, a referral's reward or a batch of promo codes gives it
     * @param  CarbonInterface|null  $at  the moment it is read at, now by default
     */
    public static function of(Voucher $voucher, array $carriers, bool $rewarded, ?CarbonInterface $at = null): self
    {
        $at ??= now();
        $today = CarbonImmutable::instance($at)->setTimezone(BusinessDay::TIMEZONE)->toDateString();

        // A draft may have no days yet, so it is read before them.
        if ($voucher->isDraft()) {
            return new self('draft');
        }

        if ($voucher->isEnded() || $voucher->terms()->expiredAt($at)) {
            return new self('ended');
        }

        if ($voucher->status !== VoucherStatus::Active) {
            return new self($voucher->status->value);
        }

        $from = $voucher->valid_from->toDateString();
        // The Campaigns still to send it, the first send first; one with no send scheduled yet last.
        $later = collect($carriers)->filter(fn (VoucherCarrier $carrier): bool => $carrier->sendsLater())
            ->sortBy(fn (VoucherCarrier $carrier): string => $carrier->startsOn ?? '9999-12-31')->values();

        if ($from > $today) {
            // It starts later: on its first day, or at a Campaign's send before it, the earlier of the two.
            $first = $later->first(fn (VoucherCarrier $carrier): bool => $carrier->startsOn !== null && $carrier->startsOn < $from);

            return $first === null ? new self('scheduled', $from) : new self('scheduled', $first->startsOn, $first->name);
        }

        $givesNow = $voucher->isDirect() || $rewarded || array_filter($carriers, fn (VoucherCarrier $carrier): bool => $carrier->givesNow()) !== [];

        if ($voucher->isIssued() || $givesNow) {
            return new self('running');
        }

        $next = $later->first();

        return $next === null ? new self('ready') : new self('scheduled', $next->startsOn, $next->name);
    }

    /**
     * @return array{key: string, startsOn: string|null, campaign: string|null}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'startsOn' => $this->startsOn, 'campaign' => $this->campaign];
    }
}
