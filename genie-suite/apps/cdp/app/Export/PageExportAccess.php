<?php

namespace App\Export;

use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Who may export a page (HITL 110): a page that lists Members' personal details (their names or mobile numbers) is
 * exported only by staff with Export Members (`members.export`), as All Members' own export and a Member's data export
 * are; every other page by anyone who may open the CDP. Someone who may not see Members' personal details
 * (`members.view_personal`) gets those pages without them (counts, Member IDs), so may export what they see.
 *
 * Decided from the page's route, resolved on the server: the top bar's Export is shown from it (`mayExport`, shared
 * with every page) and the workbook's request names the page's path, which the router resolves to its route here.
 */
final class PageExportAccess
{
    /**
     * The pages that list Members' personal details to staff who may see them: All Members, a Member's profile (their
     * orders, the friends they referred), a Segment's Members, All Referrals, and Referral Performance's Top Referrers.
     * A new page that lists them goes here.
     */
    public const PERSONAL_PAGES = [
        'members.index',
        'members.show',
        'segments.show',
        'referrals.index',
        'referrals.performance',
    ];

    public function __construct(private readonly Router $router) {}

    /** Whether the signed-in person may export the page served by `route` (null: no page, so nothing personal). */
    public function allows(?Route $route): bool
    {
        if (! in_array($route?->getName(), self::PERSONAL_PAGES, true)) {
            return true;
        }

        return Gate::denies(Permission::ViewMemberPersonalData->value) || Gate::allows(Permission::ExportMembers->value);
    }

    /** The page the router serves at `path` (a path on this app, without its host), or null when none is there. */
    public function pageAt(string $path): ?Route
    {
        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        try {
            $route = $this->router->getRoutes()->match(Request::create($path, 'GET'));
        } catch (HttpException) {
            return null;
        }

        return $route->isFallback ? null : $route;
    }
}
