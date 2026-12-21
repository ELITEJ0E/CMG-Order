<?php

namespace App\Messaging;

/**
 * A way a Broadcast reaches Members (ADR-046). A Broadcast names a set of them; the Tenant's channel order, a Messaging
 * Rule, decides which is tried first for each Member.
 */
enum MessageChannel: string
{
    case Whatsapp = 'whatsapp';
    case Sms = 'sms';
    case Push = 'push';

    /** The prototype's *reach* order, every Tenant's until it chooses another. */
    public const array REACH = [self::Whatsapp, self::Sms, self::Push];

    /** The prototype's *cost* order: the free channel first. */
    public const array COST = [self::Push, self::Whatsapp, self::Sms];

    /**
     * The channels given, in the order given: duplicates and the channels not in `$channels` left out.
     *
     * @param  list<self>  $order
     * @param  iterable<self>  $channels
     * @return list<self>
     */
    public static function ordered(array $order, iterable $channels): array
    {
        $chosen = [];

        foreach ($channels as $channel) {
            $chosen[$channel->value] = true;
        }

        return array_values(array_filter($order, fn (self $channel): bool => isset($chosen[$channel->value])));
    }

    /**
     * A whole order: every channel once.
     *
     * @param  list<string>  $values
     * @return list<self>|null null when it is not one
     */
    public static function order(array $values): ?array
    {
        $order = array_map(self::tryFrom(...), $values);

        return in_array(null, $order, true) || count(array_unique($values)) !== count(self::cases()) || count($values) !== count(self::cases())
            ? null : $order;
    }
}
