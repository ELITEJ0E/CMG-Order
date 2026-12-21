<?php

use App\Cdp\CdpClient;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Str;
use Tests\Support\CdpContract;
use Tests\Support\FakeCdp;

/*
 * The POS against the CDP's own contract (B11), read in place from apps/cdp/resources/contracts/genie-pos-cdp: the
 * events the mapping cases expect, the sign-up the POS sends, and FakeCdp's canned answers, so neither the POS nor its
 * fake can drift from what the CDP takes and gives. The events DeliverCdpEvents sends are held to it in
 * CdpOutboxTest.
 */

/** @return array<string, list<array<string, mixed>>> each event the mapping cases expect, by case */
function expectedCdpEvents(): array
{
    $fixture = json_decode((string) file_get_contents(__DIR__.'/../../Unit/Domain/Cdp/cases.json'), true, flags: JSON_THROW_ON_ERROR);
    $events = [];
    foreach ($fixture['cases'] as $case) {
        $data = $case['completed'];
        // DeliverCdpEvents puts the capture's details in its place.
        if (isset($data['member']['capture'])) {
            $data['member'] = ['phone' => '+60123456789', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true], 'asked_by' => ['pos_staff_id' => '0193a000-0000-7000-8000-000000000101']];
        }
        $events["{$case['name']}: OrderCompleted"] = [['OrderCompleted', $data]];
        foreach ($case['refunded'] ?? [] as $index => $refunded) {
            $events["{$case['name']}: OrderRefunded {$index}"] = [['OrderRefunded', $refunded['data']]];
        }
    }

    return $events;
}

test('the CDP\'s contract is beside the POS', function () {
    expect(CdpContract::folder())->toEndWith('apps/cdp/resources/contracts/genie-pos-cdp');
});

test('the CDP takes each event the mapping cases expect', function (array $event) {
    [$type, $data] = $event;

    CdpContract::assertEvent([
        'event_id' => (string) Str::uuid7(),
        'event_type' => $type,
        'event_version' => 1,
        'tenant_id' => '3',
        'occurred_at' => '2026-12-10T05:00:00.000Z',
        'producer' => 'genie-pos',
        'data' => $data,
    ]);
})->with(expectedCdpEvents());

test('an OrderCompleted with the capture key left in is one the CDP rejects', function () {
    $data = expectedCdpEvents()[array_key_first(expectedCdpEvents())][0][1];

    expect(CdpContract::eventErrors(['event_id' => (string) Str::uuid7(), 'event_type' => 'OrderCompleted', 'event_version' => 1, 'tenant_id' => '3', 'occurred_at' => '2026-12-10T05:00:00Z', 'producer' => 'genie-pos', 'data' => [...$data, 'member' => ['capture' => (string) Str::uuid7()]]]))
        ->not->toBe([]);
});

test('the sign-up the POS sends is one the CDP takes', function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp'])]);
    $cdp = fakeCdp();
    $outlet = outlet();
    [, $token] = pairedDevice(counter($outlet));
    $staff = staffMember($outlet);

    foreach ([['first_name' => 'Aina', 'email' => 'aina@example.com'], ['first_name' => null, 'email' => null]] as $details) {
        terminal('POST', 'members', $token, [
            'phone' => '+60123456789',
            ...$details,
            'consent' => ['sms' => true, 'email' => true, 'whatsapp' => false],
            'staff_id' => $staff->id,
        ], ['Idempotency-Key' => (string) Str::uuid7()])->assertCreated();
    }

    foreach ($cdp->calls('members') as $call) {
        expect(CdpContract::componentErrors('SignUpMemberRequest', $call->data()))->toBe([]);
    }
});

test('FakeCdp answers as the CDP does', function () {
    expect(CdpContract::componentErrors('MemberResource', FakeCdp::member()))->toBe([])
        ->and(CdpContract::componentErrors('MemberResource', FakeCdp::member(['tier' => null, 'points_expiring' => null, 'next_tier' => null, 'first_name' => null])))->toBe([])
        ->and(CdpContract::componentErrors('LoyaltyProgrammeResource', FakeCdp::programme()))->toBe([]);

    foreach ([[400, 'invalid_request'], [403, 'cdp_not_entitled'], [404, 'member_not_found'], [409, 'request_in_progress'], [422, 'invalid_phone'], [429, 'too_many_requests'], [503, 'unavailable']] as [$status, $code]) {
        expect(CdpContract::componentErrors('Problem', FakeCdp::problem($status, $code, $status === 422 ? ['phone' => ['Not a mobile.']] : [])))->toBe([], $code);
    }
});

test('FakeCdp\'s event results are the CDP\'s', function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp'])]);
    $cdp = fakeCdp()->results(['accepted', 'duplicate', 'rejected']);

    $events = array_map(fn () => ['event_id' => (string) Str::uuid7()], range(1, 3));
    $results = app(CdpClient::class)->sendEvents(3, $events, 'pos-events:test', (string) Str::uuid7());

    expect(CdpContract::openApiErrors('/paths/~1events/post/responses/202/content/application~1json/schema', ['results' => $results]))->toBe([])
        ->and(array_column($results, 'status'))->toBe(['accepted', 'duplicate', 'rejected'])
        ->and($cdp->calls('events'))->toHaveCount(1);
});
