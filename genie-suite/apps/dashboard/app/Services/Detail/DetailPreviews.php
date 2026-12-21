<?php

namespace App\Services\Detail;

use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuItemSummary;
use App\Services\Outlets\OutletSummary;
use Illuminate\Http\Request;

/**
 * The detail slide-in a page's URL names (hi-fi v0.1, Side panels):
 * `?preview=outlet:<id>` or `?preview=item:<code>`, over the page under it and
 * with that page's filters. Each kind is the same summary its detail page
 * reads, so a slide-in and its full page never disagree.
 */
final class DetailPreviews
{
    public function __construct(
        private readonly OutletSummary $outletSummary,
        private readonly MenuItemSummary $menuItemSummary,
    ) {}

    /**
     * The slide-in's content, or null when `preview` names nothing that exists.
     *
     * @return array<string, mixed>|null
     */
    public function resolve(Request $request): ?array
    {
        [$kind, $key] = array_pad(explode(':', $request->string('preview')->toString(), 2), 2, '');

        if ($key === '') {
            return null;
        }

        $filters = DashboardFilters::fromRequest($request);
        $summary = match ($kind) {
            'outlet' => $this->outletSummary->for($filters, $key),
            'item' => $this->menuItemSummary->for($filters, $key),
            default => null,
        };

        return $summary === null ? null : ['kind' => $kind, 'key' => $key, ...$summary];
    }
}
