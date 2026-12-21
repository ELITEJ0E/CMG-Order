<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Cdp\CdpClient;
use App\Cdp\PointsTerms;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Genie\Shared\Enums\PaymentChannel;
use Genie\Shared\Enums\PolicyType;
use Genie\Shared\Enums\ServiceType;
use Genie\Shared\Mini\MiniNavTabs;
use Genie\Shared\Mini\MiniThemeTokens;
use Genie\Shared\Rewards\PointsEarnRule;
use Illuminate\Http\JsonResponse;

/**
 * Business (tenant) resource. The mini program resolves a business by its public
 * slug before loading anything else, so the mini URL scheme
 * (mini.<domain>/{business_id}/{version}/...) maps onto these endpoints.
 *
 * Includes the business's PUBLISHED mini theme (never the draft), resolved
 * against the shared token defaults so the mini always gets a complete set.
 */
class BusinessController extends Controller
{
    public function __construct(
        private readonly CdpClient $cdp,
        private readonly PointsTerms $terms,
    ) {
    }

    public function show(string $business): JsonResponse
    {
        $model = Business::query()
            ->where('slug', $business)
            ->with(['miniConfig', 'serviceTypes', 'policies', 'paymentChannels'])
            ->firstOrFail();

        $published = $model->miniConfig?->published_settings ?? [];
        $icons = (array) ($published['service_type_icons'] ?? []);

        return response()->json([
            'data' => [
                'business_id' => $model->slug,
                'name' => $model->name,
                'status' => $model->status,
                // Service types this business supports, for the mini home selector.
                // Same [{value,label}] shape the menu endpoint uses for a store.
                'service_types' => $model->serviceTypes
                    ->pluck('service_type')
                    ->map(fn ($t) => [
                        'value' => $t,
                        'label' => ServiceType::tryFrom($t)?->label()
                            ?? ucfirst(str_replace('_', ' ', (string) $t)),
                        // Published icon URL set in the portal, or null = no icon.
                        'icon' => $this->assetUrl($icons[$t] ?? null),
                    ])
                    ->values(),
                // Policies the owner has set up AND switched on, in a fixed order.
                // Full content is fetched per policy from /policies/{slug}.
                'policies' => collect(PolicyType::cases())
                    ->map(fn (PolicyType $type) => [$type, $model->policies->firstWhere('type', $type->value)])
                    ->filter(fn ($pair) => $pair[1]?->isVisible())
                    ->map(fn ($pair) => [
                        'type' => $pair[0]->value,
                        'slug' => $pair[0]->slug(),
                        'label' => $pair[0]->label(),
                        'mode' => $pair[1]->mode,
                    ])
                    ->values(),
                // Payment channels allowed at checkout (Portal → Settings → Payment
                // Channels), in display order. Unsaved channels use their default.
                'payment_channels' => array_map(
                    fn (PaymentChannel $c) => $c->toArray(),
                    PaymentChannel::enabled(
                        $model->paymentChannels->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all(),
                    ),
                ),
                // Rewards rules (Portal → Settings → Rewards): points per 1 currency
                // unit, and whether points are still earned when paying with points.
                'rewards' => [
                    'earn_rate' => (float) ($model->points_earn_rate ?? 1),
                    'earn_when_redeeming' => (PointsEarnRule::tryFrom((string) $model->points_earn_when_redeeming) ?? PointsEarnRule::DEFAULT)->value,
                ],
                // Customers sign in as Members of the business's CDP Tenant, who earn the
                // CDP's points (`cdp`); the Rewards rules above are then not used. `redeem`:
                // the Tenant's programme lets them spend points as money off a mini program
                // order (PointsTerms: kept per Tenant, so at most one CDP read in 5 minutes;
                // the CDP failing is false). Checkout then asks the order quote for the offer.
                'customers' => [
                    'cdp' => $this->cdp->tenantFor($model) !== null,
                    'redeem' => $this->terms->for($model) !== null,
                ],
                'mini_theme' => $this->theme($published),
            ],
        ]);
    }

    /**
     * Absolute URL for a branding asset uploaded in the portal. The DB holds the
     * portal's public URL path ("/uploads/…"); older values are bare paths
     * ("mini/…") under the same /uploads folder. Absolute URLs pass through.
     */
    private function assetUrl(?string $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $value)) {
            return $value;
        }

        $path = str_starts_with($value, '/') ? $value : '/uploads/'.ltrim($value, '/');

        return rtrim((string) config('services.genie_portal.url'), '/').$path;
    }

    /**
     * Build the mini theme payload the storefront renders: resolved color tokens
     * (+ their CSS variables) and the published branding assets.
     *
     * @param  array<string, mixed>  $published
     * @return array<string, mixed>
     */
    private function theme(array $published): array
    {
        $tokens = MiniThemeTokens::resolve($published);

        return [
            'tokens' => $tokens,
            'css_variables' => MiniThemeTokens::toCssVariables($tokens),
            'logo' => $published['logo'] ?? null,
            'hero_image' => $published['hero_image'] ?? null,
            'images' => $published['images'] ?? [],
            // Bottom nav: fixed tabs with the owner's published labels/icons
            // (icon = absolute URL, or null to use the default icon).
            // Home page: show the service type section (default on).
            'show_service_types' => (bool) ($published['show_service_types'] ?? true),
            'nav_tabs' => MiniNavTabs::resolve(
                (array) ($published['nav_tabs'] ?? []),
                fn (string $v) => $this->assetUrl($v),
            ),
        ];
    }
}
