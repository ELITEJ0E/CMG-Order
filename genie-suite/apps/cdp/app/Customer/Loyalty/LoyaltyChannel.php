<?php

namespace App\Customer\Loyalty;

use App\Customer\Consumer\ConsumerClient;

/**
 * Where Members earn and spend points (HITL 37): the order channels the CDP knows. Genie POS reports the till's orders
 * (`pos`, or any other channel it names), and the app's (`app`); the Mini Program Backend its own (`mini_program`).
 * Points are spent as money off only through the consumer API, so only in the mini program and the app: spending at
 * the till was withdrawn (POS contract v0.4).
 */
enum LoyaltyChannel: string
{
    case Pos = 'pos';
    case MiniProgram = 'mini_program';
    case App = 'app';

    /** Where points are earned, in the order the settings show them. */
    public const array EARNING = [self::Pos, self::MiniProgram, self::App];

    /** Where points are spent as money off. */
    public const array SPENDING = [self::MiniProgram, self::App];

    /**
     * An order's channel as POS Events give it: the mini program's and the app's by name, every other one the till's.
     */
    public static function ofOrder(string $channel): self
    {
        return self::tryFrom($channel) ?? self::Pos;
    }

    /**
     * The channel a consumer API client's orders are in.
     */
    public static function ofClient(ConsumerClient $client): self
    {
        return match ($client) {
            ConsumerClient::MiniProgram => self::MiniProgram,
            ConsumerClient::MobileApp => self::App,
        };
    }

    /**
     * Whether the channel comes with the Mobile App, a product a Tenant may not have. The POS and the mini program
     * come with the CDP.
     */
    public function needsMobileApp(): bool
    {
        return $this === self::App;
    }
}
