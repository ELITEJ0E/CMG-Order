<?php

namespace App\Customer\Messaging;

use App\Customer\BusinessDay;
use App\Messaging\MessageChannel;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * A Tenant's Messaging Rules (slice 10, D10): the quiet hours, in Malaysian time, inside which no marketing message is
 * sent; the frequency cap, the most marketing messages a Member gets in a number of days; and the channel order, which
 * of a send's channels is tried first for each Member (ADR-046).
 */
final readonly class MessagingRules
{
    public const string DEFAULT_QUIET_FROM = '21:00';

    public const string DEFAULT_QUIET_UNTIL = '09:00';

    public const int DEFAULT_CAP_MESSAGES = 3;

    public const int DEFAULT_CAP_DAYS = 7;

    public const int MAX_CAP_MESSAGES = 50;

    public const int MAX_CAP_DAYS = 90;

    /**
     * @param  string  $quietFrom  HH:MM
     * @param  string  $quietUntil  HH:MM; earlier than $quietFrom when the window runs past midnight
     */
    public function __construct(
        public string $quietFrom,
        public string $quietUntil,
        public int $capMessages,
        public int $capDays,
        /** @var list<MessageChannel> every channel once */
        public array $channelOrder = MessageChannel::REACH,
    ) {
        foreach ([$quietFrom, $quietUntil] as $time) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                throw new InvalidArgumentException("Quiet hours are HH:MM times, not {$time}.");
            }
        }

        if ($quietFrom === $quietUntil) {
            throw new InvalidArgumentException('Quiet hours must start and end at different times.');
        }

        if ($capMessages < 1 || $capMessages > self::MAX_CAP_MESSAGES || $capDays < 1 || $capDays > self::MAX_CAP_DAYS) {
            throw new InvalidArgumentException('The frequency cap is out of range.');
        }

        if (MessageChannel::order(array_map(fn (MessageChannel $channel): string => $channel->value, $channelOrder)) === null) {
            throw new InvalidArgumentException('The channel order names every channel once.');
        }
    }

    /**
     * The same rules, with another channel order.
     *
     * @param  list<MessageChannel>  $order
     */
    public function withChannelOrder(array $order): self
    {
        return new self($this->quietFrom, $this->quietUntil, $this->capMessages, $this->capDays, $order);
    }

    public static function defaults(): self
    {
        return new self(self::DEFAULT_QUIET_FROM, self::DEFAULT_QUIET_UNTIL, self::DEFAULT_CAP_MESSAGES, self::DEFAULT_CAP_DAYS);
    }

    public function isQuietAt(CarbonInterface $at): bool
    {
        $time = CarbonImmutable::instance($at)->setTimezone(BusinessDay::TIMEZONE)->format('H:i');

        return $this->quietFrom < $this->quietUntil
            ? $time >= $this->quietFrom && $time < $this->quietUntil
            : $time >= $this->quietFrom || $time < $this->quietUntil;
    }

    /**
     * $at itself when it is outside the quiet hours, or the moment they end.
     */
    public function nextSendableAt(CarbonInterface $at): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at);

        if (! $this->isQuietAt($at)) {
            return $at;
        }

        $local = $at->setTimezone(BusinessDay::TIMEZONE);
        [$hour, $minute] = array_map(intval(...), explode(':', $this->quietUntil));
        $end = $local->setTime($hour, $minute);

        return ($end->lessThanOrEqualTo($local) ? $end->addDay() : $end)->setTimezone($at->getTimezone());
    }

    /**
     * Marketing SMS sent to a Member after this moment count towards the cap.
     */
    public function capWindowStart(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->subDays($this->capDays);
    }

    /**
     * @return array{quiet_from: string, quiet_until: string, cap_messages: int, cap_days: int, channel_order: list<string>}
     */
    public function toArray(): array
    {
        return [
            'quiet_from' => $this->quietFrom,
            'quiet_until' => $this->quietUntil,
            'cap_messages' => $this->capMessages,
            'cap_days' => $this->capDays,
            'channel_order' => array_map(fn (MessageChannel $channel): string => $channel->value, $this->channelOrder),
        ];
    }
}
