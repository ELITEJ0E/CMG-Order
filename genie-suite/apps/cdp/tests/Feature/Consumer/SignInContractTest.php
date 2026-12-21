<?php

use App\Customer\Members\Member;
use Illuminate\Testing\TestResponse;
use Tests\Support\ConsumerContract;

/*
 * Sign-in (contract §3.1) answers what the OpenAPI document says, for each outcome a backend must handle. The Mini
 * Program Backend tests its client against fakes that follow the document, so these keep the fakes honest.
 */

beforeEach(function () {
    fakeGeniePos();
    $this->travelTo('2026-10-28T04:00:00Z');
    $this->otp = fakeOtpSender();
    $this->ticked = ['outlet_id' => 'OUT-12', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true]];
});

function expectContract(string $path, TestResponse $response, int $status): void
{
    $response->assertStatus($status);

    expect(ConsumerContract::errors('POST', $path, $response))->toBe([]);
}

test('a code sent', function () {
    expectContract('/members/otp', signInCode('0198765432'), 201);
});

test('a Member signed in, with their tier and points', function () {
    enableLoyalty();
    Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Aina']);
    $challenge = signInCode('0123456789')->json('challenge_id');

    expectContract('/members/verify', verifySignIn($challenge, $this->otp->last(), $this->ticked), 200);
});

test('a new phone signed up, with the loyalty programme off', function () {
    $challenge = signInCode('0198765432')->json('challenge_id');

    expectContract('/members/verify', verifySignIn($challenge, $this->otp->last(), [...$this->ticked, 'first_name' => 'Mei']), 201);
});

test('the refusals a backend must handle', function (Closure $refused, string $path, int $status) {
    expectContract($path, $refused(), $status);
})->with([
    'a wrong code' => [function () {
        $challenge = signInCode('0198765432')->json('challenge_id');

        return verifySignIn($challenge, test()->otp->last() === '000000' ? '111111' : '000000', test()->ticked);
    }, '/members/verify', 422],
    'a used code' => [function () {
        $challenge = signInCode('0198765432')->json('challenge_id');
        verifySignIn($challenge, test()->otp->last(), test()->ticked)->assertCreated();

        return verifySignIn($challenge, test()->otp->last(), test()->ticked);
    }, '/members/verify', 409],
    'a body that breaks the contract' => [function () {
        $challenge = signInCode('0198765432')->json('challenge_id');

        return verifySignIn($challenge, test()->otp->last(), [...test()->ticked, 'outlet_id' => null]);
    }, '/members/verify', 400],
    'not a Malaysian mobile' => [fn () => signInCode('03-1234 5678'), '/members/otp', 422],
    'too many codes for the phone' => [function () {
        foreach (range(1, 3) as $sent) {
            signInCode('0198765432', "device-{$sent}")->assertCreated();
        }

        return signInCode('0198765432', 'device-4');
    }, '/members/otp', 429],
]);

test('the check catches a response that breaks the document', function () {
    $response = fn (int $status, array $body, string $type = 'application/json'): TestResponse => TestResponse::fromBaseResponse(response()->json($body, $status, ['Content-Type' => $type]));

    expect(ConsumerContract::errors('POST', '/members/otp', $response(201, ['challenge_id' => 'c-1', 'sent_to' => '••• 5432'])))
        ->toContain('/: The required properties (expires_at) are missing')
        ->and(ConsumerContract::errors('POST', '/members/otp', $response(202, [])))
        ->toBe(['POST /members/otp answered 202, which the document does not list.'])
        // Through the `$ref` to MemberResource: a ref that failed to resolve would let anything through.
        ->and(ConsumerContract::errors('POST', '/members/verify', $response(200, ['token' => 'j.w.t', 'token_type' => 'Bearer', 'expires_at' => '2026-11-27T04:00:00Z', 'referral' => null, 'member' => ['member_id' => 'm-1', 'points_balance' => '12']])))
        ->toContain('/member/points_balance: The data (string) must match the type: integer')
        ->and(ConsumerContract::errors('POST', '/members/otp', $response(422, ['type' => 'about:blank', 'title' => 'Unprocessable Content', 'status' => 422, 'detail' => 'Wrong.', 'code' => 'otp_invalid', 'request_id' => '0b6f2f5e-8c1d-4b8e-9a51-3f0c1b2d4e6a'], 'application/problem+json')))
        ->toBe(['POST /members/otp answered 422 otp_invalid, which the document does not list for 422.']);
});
