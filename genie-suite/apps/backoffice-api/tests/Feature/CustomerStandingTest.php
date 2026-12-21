<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\SignsMemberTokens;
use Tests\TestCase;

class CustomerStandingTest extends TestCase
{
    use RefreshDatabase;
    use SignsMemberTokens;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const MEMBER = '0b6f3c1e-2d4a-4e8b-9c7d-1a2b3c4d5e6f';

    private const URL = '/api/v1/businesses/hungry-house/customer/standing';

    /** The CDP's answer to the Member's standing; a test may change it. */
    private int $standingStatus = 200;

    /** The CDP's answer to the Tenant's programme; a test may change it. */
    private int $programmeStatus = 200;

    /** The programme's `points_to_cash`; a test may change it. */
    private ?array $pointsToCash = ['points_per_unit' => 100, 'unit_value' => 100, 'min_units' => 1, 'max_share' => 100];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cdp.url' => self::CDP,
            'cdp.token_url' => self::TOKEN_URL,
            'cdp.client_id' => 'genie-mini-program',
            'cdp.client_secret' => 'secret',
        ]);

        Business::query()->forceCreate(['owner_id' => User::factory()->create()->id, 'name' => 'Hungry House', 'slug' => 'hungry-house', 'tenant_id' => 3]);

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            self::CDP.'/.well-known/jwks.json' => fn () => $this->jwks(),
            self::CDP.'/api/v1/consumer/loyalty/programme' => fn () => $this->programmeStatus === 200
                ? Http::response(['status' => 'active', 'version' => 1, 'points_to_cash' => $this->pointsToCash])
                : Http::response(['code' => 'internal'], $this->programmeStatus),
            self::CDP.'/api/v1/consumer/members/*' => fn () => $this->standingStatus === 200
                ? Http::response([
                    'member_id' => self::MEMBER, 'first_name' => 'Aina',
                    'tier' => ['code' => 'gold', 'name' => 'Gold', 'multiplier_bp' => 15000, 'perk' => 'Free upsize on drinks'],
                    'points_balance' => 2500, 'points_held' => 100, 'points_available' => 2400, 'points_expiring' => [],
                    'points_name' => ['one' => 'Bee', 'many' => 'Bees'], 'next_tier' => null,
                ])
                : Http::response(['code' => $this->standingStatus === 404 ? 'member_not_found' : 'internal'], $this->standingStatus),
        ]);
    }

    public function test_a_signed_in_customer_reads_their_points_and_tier_from_the_cdp(): void
    {
        $this->withToken($this->memberToken())->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['member' => [
                'member_id' => self::MEMBER, 'first_name' => 'Aina', 'points_available' => 2400, 'points_balance' => 2500,
                'points_name' => ['one' => 'Bee', 'many' => 'Bees'], 'tier' => 'Gold', 'tier_perk' => 'Free upsize on drinks',
            ]]);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->url() === self::CDP.'/api/v1/consumer/members/'.self::MEMBER.'/standing'
            && $r->hasHeader('Genie-Tenant-Id', '3')
            && ! $r->hasHeader('Idempotency-Key'));
    }

    public function test_a_token_that_is_not_this_tenants_member_token_is_signed_out(): void
    {
        $this->getJson(self::URL)->assertUnauthorized()->assertJsonPath('problem', 'signed_out');
        $this->withToken($this->memberToken(['tenant_id' => 4]))->getJson(self::URL)->assertUnauthorized();

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/members/'));
    }

    public function test_a_member_the_cdp_no_longer_has_is_signed_out(): void
    {
        $this->standingStatus = 404;

        $this->withToken($this->memberToken())->getJson(self::URL)->assertUnauthorized()->assertJsonPath('problem', 'signed_out');
    }

    public function test_the_cdp_failing_answers_503(): void
    {
        $this->standingStatus = 500;

        $this->withToken($this->memberToken())->getJson(self::URL)->assertStatus(503)->assertJsonPath('problem', 'unavailable');
    }

    public function test_the_business_payload_says_whether_customers_are_on_the_cdp(): void
    {
        $this->getJson('/api/v1/businesses/hungry-house')->assertOk()
            ->assertJsonPath('data.customers', ['cdp' => true, 'redeem' => true]);
        Http::assertSent(fn (Request $r) => $r->url() === self::CDP.'/api/v1/consumer/loyalty/programme'
            && $r->hasHeader('Genie-Tenant-Id', '3'));

        Business::query()->update(['tenant_id' => null]);
        $this->getJson('/api/v1/businesses/hungry-house')->assertJsonPath('data.customers', ['cdp' => false, 'redeem' => false]);
    }

    public function test_customers_redeem_only_where_the_tenants_programme_spends_points_here(): void
    {
        $this->pointsToCash = null;

        $this->getJson('/api/v1/businesses/hungry-house')->assertOk()
            ->assertJsonPath('data.customers', ['cdp' => true, 'redeem' => false]);
    }

    public function test_the_cdp_failing_turns_redeem_off_and_the_payload_still_answers(): void
    {
        $this->programmeStatus = 500;

        $this->getJson('/api/v1/businesses/hungry-house')->assertOk()
            ->assertJsonPath('data.customers', ['cdp' => true, 'redeem' => false]);
    }

    public function test_the_programme_is_read_once_per_tenant_in_five_minutes(): void
    {
        $this->getJson('/api/v1/businesses/hungry-house')->assertJsonPath('data.customers.redeem', true);
        $this->getJson('/api/v1/businesses/hungry-house')->assertJsonPath('data.customers.redeem', true);

        Http::assertSentCount(2); // the service token, then the programme
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/loyalty/programme')));
    }
}
