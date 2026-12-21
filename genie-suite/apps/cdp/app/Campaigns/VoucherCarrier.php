<?php

namespace App\Campaigns;

/**
 * A Campaign or an Automation whose offer is a Voucher (CDP prototype v1.1 `voucher.html`'s Campaigns Sending It),
 * as VoucherCarriers reads it for the Voucher's page and stage.
 */
final readonly class VoucherCarrier
{
    /**
     * @param  'campaign'|'automation'  $kind
     * @param  string  $status  a Campaign's CampaignStatus value; an Automation's `on` or `off`
     * @param  string|null  $timing  a Campaign's CampaignTiming value; null for an Automation
     * @param  string|null  $repeat  a repeating Campaign's Repeat value
     * @param  bool  $live  it gives the Voucher now or will: a launched Campaign not ended, or an Automation switched on
     * @param  string|null  $startsOn  a Scheduled Campaign's first send, the Malaysian day of its earliest scheduled send or
     *                                 a self-promote Campaign's first day (YYYY-MM-DD); null when it has none scheduled,
     *                                 and for any other Campaign or an Automation
     * @param  list<int>  $issueIds  the Offer Issues its sends or runs gave the Voucher through
     */
    public function __construct(
        public string $kind,
        public int $id,
        public string $name,
        public string $status,
        public ?string $timing,
        public ?string $repeat,
        public bool $live,
        public ?string $startsOn,
        public array $issueIds,
    ) {}

    /**
     * It gives the Voucher now: live, and not waiting for its first send (an Automation gives on each trigger).
     */
    public function givesNow(): bool
    {
        return $this->live && ! $this->sendsLater();
    }

    /**
     * It will give the Voucher at its first send, still to come: a Scheduled Campaign, on `startsOn` when it has a send
     * scheduled (or a self-promote Campaign's first day), on a day not set yet when it has none.
     */
    public function sendsLater(): bool
    {
        return $this->live && $this->kind === 'campaign' && $this->status === CampaignStatus::Scheduled->value;
    }
}
