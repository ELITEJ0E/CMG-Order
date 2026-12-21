<?php

namespace App\Home;

/**
 * The Setup Guide's steps, in the prototype's order (CDP hi-fi `shell.js` `CDP_SETUP`). Each opens where it is done.
 */
enum SetupStep: string
{
    case Import = 'import';
    case Loyalty = 'loyalty';
    case Tiers = 'tiers';
    case Messaging = 'messaging';
    case Referral = 'referral';
    case Content = 'content';
    case Voucher = 'voucher';
    case Campaign = 'campaign';

    /** The prototype's groups: Foundation, Channels and engagement, Launch. */
    public function group(): string
    {
        return match ($this) {
            self::Import, self::Loyalty, self::Tiers => 'foundation',
            self::Messaging, self::Referral, self::Content => 'channels',
            self::Voucher, self::Campaign => 'launch',
        };
    }

    public function href(): string
    {
        return match ($this) {
            self::Import => '/members/imports/create',
            self::Loyalty => '/loyalty/edit/points',
            self::Tiers => '/loyalty/edit/tiers',
            self::Messaging => '/messaging/rules',
            self::Referral => '/referrals/rules',
            self::Content => '/content/create',
            self::Voucher => '/vouchers/create',
            self::Campaign => '/campaigns/create',
        };
    }

    /** The step that must be done first, as the prototype: a first Campaign waits for a first Voucher. */
    public function lockedBy(): ?self
    {
        return $this === self::Campaign ? self::Voucher : null;
    }
}
