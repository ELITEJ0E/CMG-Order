<?php

namespace App\Campaigns;

/**
 * From Message to Order (CDP prototype v1.1, K3; ADR-045): the Members a Campaign, or an Automation, messaged, each
 * once; of them, those who ordered after (an order credited to it), those who used its Voucher, and those who opted
 * out of the channel it reached them on. From `cdp_campaign_members`.
 */
final readonly class CampaignFunnel
{
    public function __construct(
        public int $messaged,
        public int $orderedAfter,
        public int $usedVoucher,
        public int $optedOut,
    ) {}

    public static function fromRow(object $row): self
    {
        return new self((int) $row->messaged, (int) $row->ordered_after, (int) $row->used_voucher, (int) $row->opted_out);
    }

    /**
     * Members who ordered after ÷ Members messaged, as a fraction; null with nobody messaged.
     */
    public function responseRate(): ?float
    {
        return $this->messaged === 0 ? null : $this->orderedAfter / $this->messaged;
    }

    /**
     * @return array{messaged: int, orderedAfter: int, usedVoucher: int, optedOut: int, responseRate: float|null}
     */
    public function toArray(): array
    {
        return [
            'messaged' => $this->messaged,
            'orderedAfter' => $this->orderedAfter,
            'usedVoucher' => $this->usedVoucher,
            'optedOut' => $this->optedOut,
            'responseRate' => $this->responseRate(),
        ];
    }
}
