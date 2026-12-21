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

/**
 * Where a signed-in customer's browser posts their Member Token to stop the
 * Tenant's marketing (the CDP's opt-out page, contract §3.8). The token is
 * checked here; nothing goes to the CDP's consumer API.
 */
class CustomerOptOutTest extends TestCase
{
    use RefreshDatabase;
    use SignsMemberTokens;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const MEMBER = '0b6f3c1e-2d4a-4e8b-9c7d-1a2b3c4d5e6f';

    private const URL = '/api/v1/businesses/hungry-house/customer/opt-out';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cdp.url' => self::CDP,
            // As config/cdp.php resolves an empty CDP_PUBLIC_URL.
            'cdp.public_url' => self::CDP,
            'cdp.token_url' => self::TOKEN_URL,
            'cdp.client_id' => 'genie-mini-program',
            'cdp.client_secret' => 'secret',
        ]);

        Business::query()->forceCreate(['owner_id' => User::factory()->create()->id, 'name' => 'Hungry House', 'slug' => 'hungry-house', 'tenant_id' => 3]);

        Http::preventStrayRequests();
        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            self::CDP.'/.well-known/jwks.json' => fn () => $this->jwks(),
        ]);
    }

    public function test_a_signed_in_customer_is_told_where_the_cdps_opt_out_page_is(): void
    {
        $this->withToken($this->memberToken())->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['action' => self::CDP.'/o', 'field' => 'member_token']);

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/api/v1/consumer/'));
    }

    public function test_the_action_is_the_cdp_as_phones_reach_it(): void
    {
        config(['cdp.public_url' => 'https://cdp.example.com']);

        $this->withToken($this->memberToken())->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('action', 'https://cdp.example.com/o');
    }

    public function test_cdp_public_url_defaults_to_cdp_url(): void
    {
        $config = fn (array $env) => $this->withServerEnv($env, fn () => require config_path('cdp.php'));

        $this->assertSame('http://cdp.internal', $config(['CDP_URL' => 'http://cdp.internal/', 'CDP_PUBLIC_URL' => ''])['public_url']);
        $this->assertSame('http://cdp.internal', $config(['CDP_URL' => 'http://cdp.internal', 'CDP_PUBLIC_URL' => null])['public_url']);
        $this->assertSame('https://cdp.example.com', $config(['CDP_URL' => 'http://cdp.internal', 'CDP_PUBLIC_URL' => 'https://cdp.example.com/'])['public_url']);
    }

    public function test_a_token_that_is_not_this_tenants_valid_member_token_is_signed_out(): void
    {
        $this->getJson(self::URL)->assertUnauthorized()->assertJsonPath('problem', 'signed_out');

        foreach ([
            'another Tenant' => $this->memberToken(['tenant_id' => 4]),
            'another client' => $this->memberToken(['aud' => 'genie-mobile-app']),
            'expired' => $this->memberToken(['iat' => time() - 7200, 'exp' => time() - 3600]),
            'not a token' => 'not-a-token',
        ] as $case => $token) {
            $this->withToken($token)->getJson(self::URL)
                ->assertUnauthorized()
                ->assertJson(['problem' => 'signed_out', 'message' => 'Please sign in again.'], $case);
        }
    }

    public function test_a_business_not_on_the_cdp_refuses(): void
    {
        Business::query()->update(['tenant_id' => null]);

        $this->withToken($this->memberToken())->getJson(self::URL)
            ->assertStatus(409)
            ->assertJsonPath('problem', 'customers_unavailable');

        Http::assertNothingSent();
    }

    public function test_an_unknown_business_is_not_found(): void
    {
        $this->withToken($this->memberToken())->getJson('/api/v1/businesses/nobody/customer/opt-out')->assertNotFound();
    }

    /**
     * Run $fn with these variables in the environment (null: unset), as config files read them.
     *
     * @param  array<string, string|null>  $env
     */
    private function withServerEnv(array $env, callable $fn): mixed
    {
        $saved = [];
        foreach ($env as $key => $value) {
            $saved[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
            if ($value === null) {
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);
            } else {
                $_SERVER[$key] = $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        try {
            return $fn();
        } finally {
            foreach ($saved as $key => [$server, $envValue, $put]) {
                if ($server === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $server;
                }
                if ($envValue === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $envValue;
                }
                putenv($put === false ? $key : "{$key}={$put}");
            }
        }
    }
}
