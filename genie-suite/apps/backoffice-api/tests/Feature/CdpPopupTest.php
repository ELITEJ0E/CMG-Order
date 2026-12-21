<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The mini program's pop-up, from the Tenant's `GET /content` on the CDP
 * (contract §3.11): shaped, kept a minute per Tenant, and none on any failure.
 */
class CdpPopupTest extends TestCase
{
    use RefreshDatabase;

    private const CDP = 'http://cdp.test';

    private const TOKEN_URL = 'http://keycloak.test/token';

    private const URL = '/api/v1/businesses/hungry-house/popup';

    /** The CDP's pop-up on `GET /content`; a test may change it. */
    private ?array $popup = null;

    /** The CDP's status on `GET /content`, or 'down', 'html', 'no-data'; a test may change it. */
    private int|string $content = 200;

    /** Keycloak's: 'up' or 'down'. */
    private string $keycloak = 'up';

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

        $this->popup = $this->cdpPopup();

        Http::fake([
            self::TOKEN_URL => fn (Request $r) => $this->keycloak === 'up'
                ? Http::response(['access_token' => 'svc-token', 'expires_in' => 300])
                : (Http::failedConnection())($r),
            self::CDP.'/api/v1/consumer/content' => fn (Request $r) => match ($this->content) {
                'down' => (Http::failedConnection())($r),
                'html' => Http::response('<html>Bad gateway</html>', 200, ['Content-Type' => 'text/html']),
                'no-data' => Http::response(['banners' => [], 'popup' => $this->popup]),
                200 => Http::response(['data' => ['banners' => [], 'popup' => $this->popup]]),
                403 => Http::response(['code' => 'cdp_not_entitled'], 403),
                default => Http::response(['code' => 'internal'], $this->content),
            },
        ]);
    }

    /** @param  array<string, mixed>  $changes */
    private function cdpPopup(array $changes = []): array
    {
        return $changes + [
            'id' => 12, 'message' => 'Free upsize on all drinks this week', 'colour' => '#4f46e5',
            'image_url' => null, 'image_width' => null, 'image_height' => null,
            'button' => 'menu', 'voucher' => null,
        ];
    }

    private function contentCalls(): int
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/consumer/content'))->count();
    }

    public function test_the_tenants_pop_up_comes_back_shaped_for_the_mini_program(): void
    {
        $this->popup = $this->cdpPopup(['image_url' => 'https://cdp.example/storage/content/abc.jpg', 'image_width' => 1200, 'image_height' => 600]);

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => [
            'id' => 12,
            'message' => 'Free upsize on all drinks this week',
            'colour' => '#4f46e5',
            'image' => ['url' => 'https://cdp.example/storage/content/abc.jpg', 'width' => 1200, 'height' => 600],
            'button' => ['opens' => 'menu', 'label' => 'Menu'],
        ]]]);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->url() === self::CDP.'/api/v1/consumer/content'
            && $r->hasHeader('Genie-Tenant-Id', '3')
            && $r->hasHeader('Authorization', 'Bearer svc-token')
            && ! $r->hasHeader('Idempotency-Key')
            && ! $r->hasHeader('Genie-Device-Id'));
    }

    public function test_the_answer_is_kept_for_a_minute_per_tenant(): void
    {
        $this->getJson(self::URL)->assertJsonPath('data.popup.id', 12);
        $this->popup = $this->cdpPopup(['id' => 13]);

        $this->getJson(self::URL)->assertJsonPath('data.popup.id', 12);
        $this->assertSame(1, $this->contentCalls());

        $this->travel(61)->seconds();
        $this->getJson(self::URL)->assertJsonPath('data.popup.id', 13);
        $this->assertSame(2, $this->contentCalls());
    }

    public function test_no_pop_up_on_the_cdp_is_none_and_kept_too(): void
    {
        $this->popup = null;

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => null]]);
        $this->getJson(self::URL)->assertExactJson(['data' => ['popup' => null]]);

        $this->assertSame(1, $this->contentCalls());
    }

    /** @return array<string, array{int|string, string}> */
    public static function failures(): array
    {
        return [
            'the CDP failing' => [500, 'up'],
            'not entitled' => [403, 'up'],
            'the CDP unreachable' => ['down', 'up'],
            'Keycloak down' => [200, 'down'],
        ];
    }

    #[DataProvider('failures')]
    public function test_a_failure_is_no_pop_up_kept_for_a_minute_and_logged(int|string $content, string $keycloak): void
    {
        $this->content = $content;
        $this->keycloak = $keycloak;
        Log::spy();

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => null]]);
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => null]]);

        // Asked once (none when Keycloak is down), whatever the traffic.
        $this->assertSame($keycloak === 'up' ? 1 : 0, $this->contentCalls());
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'CDP popup unavailable'
            && $context['tenant'] === '3'
            && $context['status'] === (is_int($content) && $keycloak === 'up' ? $content : null)
            && $context['problem'] === ($content === 403 ? 'cdp_not_entitled' : ($content === 500 ? 'internal' : null)));

        // A minute later the CDP is asked again.
        $this->content = 200;
        $this->keycloak = 'up';
        $this->travel(61)->seconds();
        $this->getJson(self::URL)->assertJsonPath('data.popup.id', 12);
    }

    #[DataProvider('malformed')]
    public function test_a_malformed_answer_is_no_pop_up_and_logged(string $content): void
    {
        $this->content = $content;
        Log::spy();

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => null]]);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => $message === 'CDP popup unavailable');
    }

    /** @return array<string, array{string}> */
    public static function malformed(): array
    {
        return ['not JSON' => ['html'], 'not wrapped in data' => ['no-data']];
    }

    public function test_a_business_not_on_the_cdp_asks_nothing(): void
    {
        Business::query()->update(['tenant_id' => null]);
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => null]]);

        Business::query()->update(['tenant_id' => 3]);
        config(['cdp.url' => '']);
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => null]]);

        Http::assertNothingSent();
    }

    public function test_an_unknown_business_is_404(): void
    {
        $this->getJson('/api/v1/businesses/nobody/popup')->assertNotFound();

        Http::assertNothingSent();
    }

    /** @return array<string, array{mixed, array<string, string>|null}> */
    public static function buttons(): array
    {
        return [
            'menu' => ['menu', ['opens' => 'menu', 'label' => 'Menu']],
            // The mini program has no page for these yet.
            'membership' => ['membership', null],
            'app download' => ['app_download', null],
            // The app's only.
            'voucher' => ['voucher', null],
            'another' => ['other', null],
            'none' => [null, null],
        ];
    }

    #[DataProvider('buttons')]
    public function test_only_a_menu_button_is_kept(mixed $button, ?array $expected): void
    {
        $this->popup = $this->cdpPopup(['button' => $button]);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.popup.id', 12)
            ->assertJsonPath('data.popup.button', $expected);
    }

    public function test_a_colour_that_is_not_hex_is_dropped(): void
    {
        $this->popup = $this->cdpPopup(['colour' => 'red;background:url(x)']);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.popup.colour', null)->assertJsonPath('data.popup.id', 12);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>|null}> */
    public static function images(): array
    {
        return [
            'http' => [['image_url' => 'http://localhost:8002/storage/content/a.png', 'image_width' => 800, 'image_height' => 400],
                ['url' => 'http://localhost:8002/storage/content/a.png', 'width' => 800, 'height' => 400]],
            'no size' => [['image_url' => 'https://cdp.example/a.png', 'image_width' => 0, 'image_height' => '400'],
                ['url' => 'https://cdp.example/a.png', 'width' => null, 'height' => null]],
            'javascript' => [['image_url' => 'javascript:alert(1)', 'image_width' => 800, 'image_height' => 400], null],
            'data' => [['image_url' => 'data:image/png;base64,AAAA'], null],
            'relative' => [['image_url' => '/storage/content/a.png'], null],
            'not a string' => [['image_url' => ['x']], null],
        ];
    }

    #[DataProvider('images')]
    public function test_only_an_http_image_is_kept(array $changes, ?array $expected): void
    {
        $this->popup = $this->cdpPopup($changes);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.popup.image', $expected);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function incomplete(): array
    {
        return [
            'no message' => [['message' => null]],
            'a blank message' => [['message' => '  ']],
            'no id' => [['id' => null]],
            'an id that is not an integer' => [['id' => '12']],
        ];
    }

    #[DataProvider('incomplete')]
    public function test_a_pop_up_without_an_id_or_a_message_is_none(array $changes): void
    {
        $this->popup = $this->cdpPopup($changes);

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['popup' => null]]);
    }
}
