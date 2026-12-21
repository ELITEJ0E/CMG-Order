<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * A customer's mobile number, and their name, email and consent if given, taken on the order with no CDP to hand
 * (B11; the CDP's contract §8): the CDP finds or signs up the member when the completed order reaches it. It replaces
 * any member or capture the order had.
 *
 * The phone, the name and the email are personal data (PDPA): the server keeps them encrypted only until the CDP has
 * the order, keeps the command without them, and never puts them in the order's document or the change feed. A
 * problem with one never repeats its value.
 */
final readonly class MemberCaptured implements OrderCommand
{
    /** A mobile number in E.164: a plus, then 8 to 15 digits. Whether it is a Malaysian mobile is the CDP's call. */
    public const PHONE = '/^\+[1-9][0-9]{7,14}$/D';

    /** An address as typed, as ReceiptRequested takes one. */
    public const EMAIL = ReceiptRequested::EMAIL;

    /** The consent channels, all required: what the customer agreed to be messaged by. */
    public const CONSENT = ['sms', 'email', 'whatsapp'];

    /** @param  array{sms: bool, email: bool, whatsapp: bool}  $consent */
    public function __construct(
        public string $orderId,
        public string $phone,
        public ?string $firstName,
        public ?string $email,
        public array $consent,
    ) {}

    public static function type(): string
    {
        return 'MemberCaptured';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $phone = $reader->string('phone', 16, 9);
        if ($phone !== '' && preg_match(self::PHONE, $phone) !== 1) {
            $reader->problem('phone', 'must be a mobile number in E.164, as +60123456789');
        }
        $firstName = $reader->isNull('first_name') ? null : $reader->string('first_name', 100, 1);
        $email = $reader->isNull('email') ? null : $reader->string('email', 255, 3);
        if ($email !== null && $email !== '' && preg_match(self::EMAIL, $email) !== 1) {
            $reader->problem('email', 'must be an email address');
        }
        $consent = ['sms' => false, 'email' => false, 'whatsapp' => false];
        $given = $reader->object('consent');
        if ($given !== null) {
            foreach (self::CONSENT as $channel) {
                $consent[$channel] = $given->bool($channel);
            }
        }
        $reader->finish();

        return new self($orderId, $phone, $firstName, $email, $consent);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    /**
     * The command as the server keeps it: without the phone, the name and the email (the consent stays), which are
     * kept apart only until the CDP has the order.
     *
     * @param  array<string, mixed>  $command  an envelope as sent
     * @return array<string, mixed>
     */
    public static function withoutPersonalData(array $command): array
    {
        if (($command['type'] ?? null) !== self::type() || ! is_array($command['payload'] ?? null)) {
            return $command;
        }

        foreach (['phone', 'first_name', 'email'] as $key) {
            if (array_key_exists($key, $command['payload'])) {
                $command['payload'][$key] = null;
            }
        }

        return $command;
    }
}
