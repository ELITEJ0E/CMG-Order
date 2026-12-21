<?php

use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\IsmsGateway;
use App\Customer\Messaging\NoGatewayAvailable;
use App\Customer\Messaging\OutgoingSms;
use App\Customer\Messaging\SmsGateway;
use App\Customer\Messaging\SmsGateways;
use App\Customer\Messaging\SmsOutcome;
use App\Messaging\GatewayUnavailable;
use App\Messaging\SmsEncoding;
use App\Messaging\SmsText;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

const ISMS_URL = 'https://www.isms.com.my/isms_send_json.php';

function isms(?string $senderId = 'HUNGRYHSE'): IsmsGateway
{
    return new IsmsGateway(app(Factory::class), ISMS_URL, 'genie', 'secret', $senderId, '8');
}

/**
 * A gateway whose answer the test chooses: outcomes by key, or an exception, and how often it was asked.
 */
function scriptedGateway(string $name, Closure $answer): SmsGateway
{
    return new class($name, $answer) implements SmsGateway
    {
        public int $calls = 0;

        public function __construct(private string $gatewayName, private Closure $answer) {}

        public function name(): string
        {
            return $this->gatewayName;
        }

        public function ratePerPart(): string
        {
            return '7.5';
        }

        public function send(array $messages): array
        {
            $this->calls++;

            return ($this->answer)(array_map(fn (OutgoingSms $message): string => $message->phone, $messages));
        }
    };
}

/**
 * One text to each phone, as the caller hands a gateway: by the same keys.
 *
 * @param  array<string, string>  $phones
 * @return array<string, OutgoingSms>
 */
function outgoing(string $text, array $phones): array
{
    return array_map(fn (string $phone): OutgoingSms => new OutgoingSms($phone, SmsText::of($text)), $phones);
}

function acceptAll(): Closure
{
    return fn (array $phones): array => array_map(fn (string $phone): SmsOutcome => SmsOutcome::accepted("id-{$phone}"), $phones);
}

function failRequest(): Closure
{
    return fn (): never => throw new GatewayUnavailable('down');
}

test('a text is ASCII in 153 characters a part, or Unicode in 63, counting an emoji as two', function () {
    $ascii = SmsText::of(str_repeat('a', 153));
    $over = SmsText::of(str_repeat('a', 154));
    $chinese = SmsText::of(str_repeat('好', 63));
    $emoji = SmsText::of('Hi 🍜');

    expect([$ascii->encoding, $ascii->length, $ascii->fitsOnePart(), $ascii->parts()])->toBe([SmsEncoding::Ascii, 153, true, 1])
        ->and([$over->fitsOnePart(), $over->parts()])->toBe([false, 2])
        ->and([$chinese->encoding, $chinese->length, $chinese->fitsOnePart()])->toBe([SmsEncoding::Unicode, 63, true])
        ->and(SmsText::of(str_repeat('好', 64))->fitsOnePart())->toBeFalse()
        ->and([$emoji->encoding, $emoji->length])->toBe([SmsEncoding::Unicode, 5])
        ->and(SmsText::of("Line one\nLine two")->encoding)->toBe(SmsEncoding::Ascii)
        ->and(SmsText::of('Café')->encoding)->toBe(SmsEncoding::Unicode);
});

test('iSMS gets one JSON request per batch, and each number\'s result is its own', function () {
    Http::fake([ISMS_URL => Http::response([
        'status' => 'OK', 'code' => '2000', 'message' => 'SUCCESS',
        'results' => [
            ['dstno' => '60123456789', 'code' => '2000', 'status' => 'SUCCESS', 'sms_id' => 'MT1001'],
            ['dstno' => '60198765432', 'code' => '-1008', 'status' => 'INVALID NUMBER', 'sms_id' => ''],
        ],
    ])]);

    $outcomes = isms()->send(outgoing('RM0 Hello', ['a' => '60123456789', 'b' => '60198765432', 'c' => '60111111111']));

    expect($outcomes['a']->messageId)->toBe('MT1001')
        ->and($outcomes['b']->isAccepted())->toBeFalse()
        ->and($outcomes['b']->failure)->toBe('iSMS code -1008')
        ->and($outcomes['c']->isAccepted())->toBeFalse();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->data() === [
        'un' => 'genie',
        'pwd' => 'secret',
        'type' => '1',
        'agreedterm' => 'YES',
        'sendid' => 'HUNGRYHSE',
        'messages' => [
            ['dstno' => '60123456789', 'msg' => 'RM0 Hello'],
            ['dstno' => '60198765432', 'msg' => 'RM0 Hello'],
            ['dstno' => '60111111111', 'msg' => 'RM0 Hello'],
        ],
    ]);
});

test('iSMS sends each number its own text in the one request, for each Member\'s opt-out link (slice 9d)', function () {
    Http::fake([ISMS_URL => Http::response(['code' => '2000', 'results' => [
        ['dstno' => '60123456789', 'code' => '2000', 'sms_id' => 'MT1'],
        ['dstno' => '60198765432', 'code' => '2000', 'sms_id' => 'MT2'],
    ]])]);

    isms()->send([
        'a' => new OutgoingSms('60123456789', SmsText::of("RM0 Hello\nOpt out: x/o/AAAAAAAAAA")),
        'b' => new OutgoingSms('60198765432', SmsText::of("RM0 Hello\nOpt out: x/o/BBBBBBBBBB")),
    ]);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['messages'] === [
        ['dstno' => '60123456789', 'msg' => "RM0 Hello\nOpt out: x/o/AAAAAAAAAA"],
        ['dstno' => '60198765432', 'msg' => "RM0 Hello\nOpt out: x/o/BBBBBBBBBB"],
    ]);
});

test('iSMS refuses a request mixing encodings, which it sets once a request', function () {
    Http::fake();

    expect(fn () => isms()->send([
        'a' => new OutgoingSms('60123456789', SmsText::of('Hello')),
        'b' => new OutgoingSms('60198765432', SmsText::of('你好')),
    ]))->toThrow(LogicException::class);

    Http::assertNothingSent();
});

test('iSMS sends Unicode as type 2, and leaves the sender ID out when there is none', function () {
    Http::fake([ISMS_URL => Http::response(['code' => '2000', 'results' => [['dstno' => '60123456789', 'code' => '2000', 'sms_id' => 'MT1']]])]);

    isms(senderId: null)->send(outgoing('RM0 你好 回复STOP退订', ['a' => '60123456789']));

    Http::assertSent(fn (Request $request): bool => $request['type'] === '2' && ! array_key_exists('sendid', $request->data()));
});

test('iSMS is unavailable when it cannot be reached, answers a 5xx or refuses the account', function (Closure $response) {
    Http::fake([ISMS_URL => $response]);

    expect(fn () => isms()->send(outgoing('Hi', ['a' => '60123456789'])))->toThrow(GatewayUnavailable::class);
})->with([
    'unreachable' => fn () => fn () => throw new ConnectionException('timed out'),
    'a 5xx' => fn () => Http::response('Bad gateway', 502),
    'not JSON' => fn () => Http::response('<html>maintenance</html>'),
    'IP not whitelisted' => fn () => Http::response(['status' => 'ERROR', 'code' => '-1003', 'message' => 'IP NOT WHITELISTED']),
    'no credit' => fn () => Http::response(['status' => 'ERROR', 'code' => '-1004', 'message' => 'INSUFFICIENT CREDITS']),
]);

test('a batch is at most 50 numbers, so a failover never resends an accepted one', function () {
    $phones = array_map(fn (int $i): string => '6012'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), range(1, 51));

    expect(fn () => isms()->send(outgoing('Hi', $phones)))->toThrow(LogicException::class)
        ->and(fn () => (new SmsGateways([scriptedGateway('a', acceptAll())], Cache::store()))->send(outgoing('Hi', $phones)))->toThrow(LogicException::class);
});

test('the chain fails over when a gateway takes nothing, and not when it refuses a number', function () {
    $first = scriptedGateway('first', failRequest());
    $second = scriptedGateway('second', fn (array $phones): array => ['a' => SmsOutcome::refused('invalid number')]);
    $third = scriptedGateway('third', acceptAll());

    $sent = (new SmsGateways([$first, $second, $third], Cache::store()))->send(outgoing('Hi', ['a' => '60123456789']));

    expect($sent->gateway)->toBe('second')
        ->and($sent->ratePerPart)->toBe('7.5')
        ->and($sent->outcomes['a']->failure)->toBe('invalid number')
        ->and([$first->calls, $second->calls, $third->calls])->toBe([1, 1, 0]);
});

test('a gateway that failed three times in a row is skipped for five minutes', function () {
    $flaky = scriptedGateway('flaky', failRequest());
    $backup = scriptedGateway('backup', acceptAll());
    $chain = new SmsGateways([$flaky, $backup], Cache::store());

    foreach (range(1, 5) as $ignored) {
        $chain->send(outgoing('Hi', ['a' => '60123456789']));
    }

    expect($flaky->calls)->toBe(3)->and($backup->calls)->toBe(5);

    $this->travel(301)->seconds();
    $chain->send(outgoing('Hi', ['a' => '60123456789']));

    expect($flaky->calls)->toBe(4);
});

test('when every gateway fails, nothing is sent and the caller hears so', function () {
    $chain = new SmsGateways([scriptedGateway('a', failRequest()), scriptedGateway('b', failRequest())], Cache::store());

    expect(fn () => $chain->send(outgoing('Hi', ['a' => '60123456789'])))->toThrow(NoGatewayAvailable::class);
});

test('the fake gateway accepts every number and keeps the latest messages for the Fake phone', function () {
    $fake = new FakeSmsGateway(Cache::store(), '8');

    $fake->send(outgoing('First', ['a' => '60123456789']));
    $outcomes = $fake->send(outgoing('Second', ['a' => '60123456789', 'b' => '60198765432']));

    expect($outcomes['a']->isAccepted())->toBeTrue()
        ->and(array_map(fn (array $message): array => [$message['phone'], $message['text']], $fake->all()))->toBe([
            ['60123456789', 'Second'],
            ['60198765432', 'Second'],
            ['60123456789', 'First'],
        ]);
});

test('SMS_GATEWAYS names the chain, and the fake gateway is refused in production', function () {
    config(['cdp.sms.gateways' => ['isms', 'fake']]);
    app()->forgetInstance(SmsGateways::class);

    expect(app(SmsGateways::class)->names())->toBe(['isms', 'fake']);

    app()->forgetInstance(SmsGateways::class);
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(SmsGateways::class))->toThrow(LogicException::class, 'The fake SMS gateway');

    config(['cdp.sms.gateways' => ['nexmo']]);
    expect(fn () => app(SmsGateways::class))->toThrow(LogicException::class, 'Unknown SMS gateway nexmo');
});
