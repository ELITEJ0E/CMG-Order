<?php

namespace App\Customer\Messaging;

use App\Messaging\GatewayUnavailable;
use App\Messaging\SmsEncoding;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use LogicException;

/**
 * iSMS's JSON API (https://www.isms.com.my/sms-api-documentation.php): up to 50 numbers a request, each with its own
 * result. `2000` means the telco took the message; its `sms_id` is the ID delivery reports quote as `trx_id`.
 * Requests must come from a server IP that iSMS has whitelisted.
 *
 * Built from the documentation only: there is no account yet (slice 9, D14).
 */
final readonly class IsmsGateway implements SmsGateway
{
    /** Codes about the account or the request as a whole: no number was sent, so another gateway may try. */
    private const array REQUEST_FAILURES = ['-1000', '-1001', '-1002', '-1003', '-1004', '-1005', '-1010', '-1013', '-1014', '-1015'];

    public function __construct(
        private Factory $http,
        private string $url,
        private string $username,
        private string $password,
        private ?string $senderId,
        private string $rate,
    ) {}

    public function name(): string
    {
        return 'isms';
    }

    public function ratePerPart(): string
    {
        return $this->rate;
    }

    public function send(array $messages): array
    {
        // One request only: splitting here would let a later batch fail over and resend an earlier, accepted one.
        if (count($messages) > SmsGateways::BATCH) {
            throw new LogicException('iSMS takes at most '.SmsGateways::BATCH.' numbers a request.');
        }

        // iSMS sets the encoding per request, and each number gets its own `msg` (slice 9d, D6).
        $encodings = array_values(array_unique(array_map(fn (OutgoingSms $message): string => $message->text->encoding->value, $messages)));

        if (count($encodings) > 1) {
            throw new LogicException('iSMS sends one encoding a request.');
        }

        $unicode = $encodings === [SmsEncoding::Unicode->value];

        try {
            $response = $this->http->timeout(10)->acceptJson()->post($this->url, array_filter([
                'un' => $this->username,
                'pwd' => $this->password,
                'type' => $unicode ? '2' : '1',
                'agreedterm' => 'YES',
                'sendid' => $this->senderId,
                'messages' => array_map(fn (OutgoingSms $message): array => ['dstno' => $message->phone, 'msg' => $message->text->text], array_values($messages)),
            ], fn ($value): bool => $value !== null));
        } catch (ConnectionException $exception) {
            throw new GatewayUnavailable("iSMS is unreachable: {$exception->getMessage()}", previous: $exception);
        }

        $body = $response->json();
        $code = is_array($body) ? (string) ($body['code'] ?? '') : '';

        if (! $response->successful() || ! is_array($body) || in_array($code, self::REQUEST_FAILURES, true)) {
            throw new GatewayUnavailable("iSMS refused the request: HTTP {$response->status()}, code {$code}");
        }

        $results = collect($body['results'] ?? [])->keyBy(fn (array $result): string => (string) ($result['dstno'] ?? ''));

        return array_map(function (OutgoingSms $message) use ($results, $code): SmsOutcome {
            $result = $results->get($message->phone);

            if ($result === null) {
                return SmsOutcome::refused("iSMS returned no result for this number (request code {$code})");
            }

            return (string) ($result['code'] ?? '') === '2000' && ($result['sms_id'] ?? '') !== ''
                ? SmsOutcome::accepted((string) $result['sms_id'])
                : SmsOutcome::refused('iSMS code '.($result['code'] ?? 'none'));
        }, $messages);
    }
}
