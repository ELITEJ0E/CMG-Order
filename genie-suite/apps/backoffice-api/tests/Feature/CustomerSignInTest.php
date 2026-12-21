<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerSignInTest extends TestCase
{
    use RefreshDatabase;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cdp.url' => self::CDP,
            'cdp.token_url' => self::TOKEN_URL,
            'cdp.client_id' => 'genie-mini-program',
            'cdp.client_secret' => 'secret',
        ]);

        $business = Business::query()->forceCreate([
            'owner_id' => User::factory()->create()->id,
            'name' => 'Hungry House',
            'slug' => 'hungry-house',
            'tenant_id' => 3,
        ]);
        foreach (['OUT-1', 'OUT-12'] as $id) {
            Store::query()->forceCreate(['business_id' => $business->id, 'store_id' => $id, 'code' => $id, 'name' => $id]);
        }
    }

    private function fakeCdp(array $responses): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300])] + $responses);
    }

    public function test_it_sends_a_code_through_the_cdp_for_the_business_tenant(): void
    {
        $this->fakeCdp([self::CDP.'/api/v1/consumer/members/otp' => Http::response([
            'challenge_id' => 'ch-1', 'sent_to' => '+6012•••6789', 'expires_at' => '2026-11-30T10:05:00+08:00',
        ], 201)]);

        $this->postJson('/api/v1/businesses/hungry-house/customer/code', ['phone' => '+60123456789', 'device_id' => 'dev-1'])
            ->assertCreated()
            ->assertExactJson(['challenge_id' => 'ch-1', 'expires_at' => '2026-11-30T10:05:00+08:00']);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/members/otp')
            && $r->hasHeader('Authorization', 'Bearer svc-token')
            && $r->hasHeader('Genie-Tenant-Id', '3')
            && $r->hasHeader('Genie-Device-Id', 'dev-1')
            && $r->hasHeader('Idempotency-Key')
            && $r['phone'] === '+60123456789');
    }

    public function test_verify_signs_the_member_in_at_the_chosen_store_with_consent_on_every_channel(): void
    {
        $this->fakeCdp([self::CDP.'/api/v1/consumer/members/verify' => Http::response([
            'token' => 'member-jwt', 'token_type' => 'Bearer', 'expires_at' => '2026-12-30T10:00:00+08:00',
            'member' => [
                'member_id' => 'm-1', 'first_name' => 'Aina', 'tier' => ['code' => 'gold', 'name' => 'Gold'],
                'points_balance' => 2500, 'points_held' => 100, 'points_available' => 2400,
                'points_name' => ['one' => 'Bee', 'many' => 'Bees'],
            ],
        ], 200)]);

        $this->postJson('/api/v1/businesses/hungry-house/customer/verify', [
            'challenge_id' => 'ch-1', 'code' => '123456', 'device_id' => 'dev-1', 'store' => 'OUT-12',
        ])->assertOk()->assertJson([
            'token' => 'member-jwt',
            'signed_up' => false,
            'member' => ['member_id' => 'm-1', 'first_name' => 'Aina', 'points_available' => 2400, 'tier' => 'Gold'],
        ]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/members/verify')
            && $r['outlet_id'] === 'OUT-12'
            && $r['consent'] === ['sms' => true, 'email' => true, 'whatsapp' => true]);
    }

    public function test_an_unknown_store_joins_at_the_business_first_store(): void
    {
        $this->fakeCdp([self::CDP.'/api/v1/consumer/members/verify' => Http::response(['token' => 't', 'expires_at' => 'x', 'member' => []], 201)]);

        $this->postJson('/api/v1/businesses/hungry-house/customer/verify', [
            'challenge_id' => 'ch-1', 'code' => '123456', 'device_id' => 'dev-1', 'store' => 'NOPE',
        ])->assertOk()->assertJson(['signed_up' => true]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/members/verify') && $r['outlet_id'] === 'OUT-1');
    }

    public function test_cdp_refusals_become_the_apis_own(): void
    {
        $this->fakeCdp([
            self::CDP.'/api/v1/consumer/members/otp' => Http::response(['code' => 'invalid_phone', 'status' => 422], 422),
            self::CDP.'/api/v1/consumer/members/verify' => Http::sequence()
                ->push(['code' => 'otp_invalid', 'status' => 422, 'attempts_left' => 2], 422)
                ->push(['code' => 'otp_expired', 'status' => 409], 409)
                ->push(['code' => 'cdp_not_entitled', 'status' => 403], 403),
        ]);
        $verify = ['challenge_id' => 'ch-1', 'code' => '123456', 'device_id' => 'dev-1'];

        $this->postJson('/api/v1/businesses/hungry-house/customer/code', ['phone' => '+6512345678', 'device_id' => 'dev-1'])
            ->assertStatus(422)->assertJson(['problem' => 'invalid_phone']);
        $this->postJson('/api/v1/businesses/hungry-house/customer/verify', $verify)
            ->assertStatus(422)->assertJson(['problem' => 'otp_invalid', 'attempts_left' => 2]);
        $this->postJson('/api/v1/businesses/hungry-house/customer/verify', $verify)
            ->assertStatus(409)->assertJson(['problem' => 'otp_expired']);
        $this->postJson('/api/v1/businesses/hungry-house/customer/verify', $verify)
            ->assertStatus(503)->assertJson(['problem' => 'unavailable']);
    }

    public function test_an_expired_service_token_is_renewed_once(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::sequence()
                ->push(['access_token' => 'old', 'expires_in' => 300])
                ->push(['access_token' => 'new', 'expires_in' => 300]),
            self::CDP.'/api/v1/consumer/members/otp' => Http::sequence()
                ->push(['code' => 'unauthenticated', 'status' => 401], 401)
                ->push(['challenge_id' => 'ch-2', 'expires_at' => 'x'], 201),
        ]);

        $this->postJson('/api/v1/businesses/hungry-house/customer/code', ['phone' => '+60123456789', 'device_id' => 'dev-1'])
            ->assertCreated()->assertJson(['challenge_id' => 'ch-2']);
    }

    public function test_a_business_not_on_the_cdp_has_no_sign_in(): void
    {
        Business::query()->update(['tenant_id' => null]);
        Http::fake();

        $this->postJson('/api/v1/businesses/hungry-house/customer/code', ['phone' => '+60123456789', 'device_id' => 'dev-1'])
            ->assertStatus(409)->assertJson(['problem' => 'customers_unavailable']);
        Http::assertNothingSent();
    }

    public function test_the_cdp_being_down_answers_503(): void
    {
        $this->fakeCdp([self::CDP.'/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);

        $this->postJson('/api/v1/businesses/hungry-house/customer/code', ['phone' => '+60123456789', 'device_id' => 'dev-1'])
            ->assertStatus(503)->assertJson(['problem' => 'unavailable']);
    }
}
