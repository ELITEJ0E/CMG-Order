<?php

declare(strict_types=1);

namespace App\Cdp;

use App\Models\Business;
use Genie\Shared\Mini\MiniThemeTokens;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * The pop-up a business's Tenant shows when a customer opens the mini program:
 * the one its staff made on the CDP's Banners and Pop-ups page for the Mini
 * Program (the consumer contract's §3.11, `GET /content`), or null for none.
 *
 * The answer is kept per Tenant for TTL seconds, a "none" and a failure too, so
 * a Tenant's customers ask the CDP about once a minute whatever the traffic,
 * and a CDP that hangs costs one slow request a minute. The CDP gets TIMEOUT
 * seconds, not CDP_TIMEOUT: the menu waits on it.
 *
 * Shaped for the mini program:
 *
 *   { id, message, colour: "#rrggbb"|null, image: { url, width, height }|null,
 *     button: { opens: "menu", label: "Menu" }|null }
 *
 * Only a `menu` button is kept: the mini program has no page yet for the CDP's
 * `membership` and `app_download`, and `voucher` is the app's only.
 */
final class Popups
{
    /** Seconds the CDP gets to answer. */
    public const TIMEOUT = 2;

    /** Seconds an answer (or a failure) is kept per Tenant. */
    public const TTL = 60;

    /** What a button opens => its words on the phone, as the CDP's own preview has them. */
    private const BUTTONS = ['menu' => 'Menu'];

    public function __construct(private readonly CdpClient $cdp)
    {
    }

    /**
     * The business's pop-up now, or null: not on the CDP (no call at all), none
     * shown on the Mini Program, or the CDP failing.
     *
     * @return array{id: int, message: string, colour: ?string, image: ?array{url: string, width: ?int, height: ?int}, button: ?array{opens: string, label: string}}|null
     */
    public function current(Business $business): ?array
    {
        $tenant = $this->cdp->tenantFor($business);
        if ($tenant === null) {
            return null;
        }

        // Wrapped, so a "none" is kept too.
        return Cache::remember("cdp:popup:{$tenant}", self::TTL, fn () => ['popup' => $this->fetch($tenant)])['popup'];
    }

    /** @return array<string, mixed>|null */
    private function fetch(string $tenant): ?array
    {
        $response = $this->cdp->get($tenant, 'content', self::TIMEOUT);
        $data = $response?->status() === 200 ? $response->json('data') : null;

        if (! is_array($data) || ! array_key_exists('popup', $data)) {
            $this->unavailable($tenant, $response);

            return null;
        }

        return is_array($data['popup']) ? self::shape($data['popup']) : null;
    }

    /**
     * The CDP's pop-up as the mini program shows it, or null when it lacks what
     * every pop-up has (an integer id, a message).
     *
     * @param  array<string, mixed>  $popup
     * @return array<string, mixed>|null
     */
    private static function shape(array $popup): ?array
    {
        $id = $popup['id'] ?? null;
        $message = is_string($popup['message'] ?? null) ? trim($popup['message']) : '';
        if (! is_int($id) || $message === '') {
            return null;
        }

        $colour = $popup['colour'] ?? null;
        $url = $popup['image_url'] ?? null;
        $button = $popup['button'] ?? null;

        return [
            'id' => $id,
            'message' => $message,
            // It ends up in a style attribute: a hex colour or nothing.
            'colour' => is_string($colour) && MiniThemeTokens::isValidHex($colour) ? $colour : null,
            'image' => is_string($url) && preg_match('#^https?://\S+$#i', $url) === 1
                ? ['url' => $url, 'width' => self::size($popup['image_width'] ?? null), 'height' => self::size($popup['image_height'] ?? null)]
                : null,
            'button' => is_string($button) && isset(self::BUTTONS[$button])
                ? ['opens' => $button, 'label' => self::BUTTONS[$button]]
                : null,
        ];
    }

    private static function size(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : null;
    }

    private function unavailable(string $tenant, ?Response $response): void
    {
        logger()->warning('CDP popup unavailable', [
            'tenant' => $tenant,
            'status' => $response?->status(),
            'problem' => $response?->json('code'),
        ]);
    }
}
