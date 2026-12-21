<?php

namespace App\Broadcasting;

use App\Messaging\PushText;

/**
 * Staff's push as it is sent (slice 9c, D14): a title and a body, `{brand}` replaced by the Tenant's name in each,
 * short enough to show whole on a lock screen. Any language and emoji: a push costs nothing by its characters. No
 * `RM0`, which is an SMS rule.
 */
final class BroadcastPush
{
    public const int TITLE_LIMIT = 50;

    public const int BODY_LIMIT = 150;

    public static function compose(string $title, string $body, string $brand): PushText
    {
        return new PushText(self::fill($title, $brand), self::fill($body, $brand));
    }

    /**
     * Why staff's push cannot be saved, by field, if it cannot: each part fills in only `{brand}` and, filled in, fits
     * its limit.
     *
     * @param  list<string>  $blanks  the blanks it may hold, such as first_name (K2c)
     * @return array<'push_title'|'push_body', string>
     */
    public static function problems(string $title, string $body, array $blanks = []): array
    {
        $brand = BroadcastText::brand();
        $problems = [];

        foreach (['push_title' => [$title, self::TITLE_LIMIT], 'push_body' => [$body, self::BODY_LIMIT]] as $field => [$text, $limit]) {
            $unknown = BroadcastText::unknownPlaceholders($text, $blanks);

            if ($unknown !== []) {
                $problems[$field] = __('Only {brand} can be filled in. Remove :placeholders.', ['placeholders' => implode(', ', $unknown)]);
            } elseif (($length = mb_strlen(self::fill($text, $brand))) > $limit) {
                $problems[$field] = __('With your brand filled in, this is :length characters. A push shows :limit.', ['length' => $length, 'limit' => $limit]);
            }
        }

        return $problems;
    }

    /**
     * Why a composed push cannot be sent, if it cannot: the Tenant's name may have changed since it was written.
     */
    public static function refusal(PushText $push): ?string
    {
        return mb_strlen($push->title) > self::TITLE_LIMIT || mb_strlen($push->body) > self::BODY_LIMIT
            ? __('The push no longer fits with your brand filled in. Shorten it, then send.')
            : null;
    }

    private static function fill(string $text, string $brand): string
    {
        return trim(str_replace(BroadcastText::BRAND, $brand, BroadcastText::normalise($text)));
    }
}
