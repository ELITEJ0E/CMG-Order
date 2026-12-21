<?php

namespace App\Http\Middleware;

use App\Analytics\Period;
use App\Export\PageExportAccess;
use App\Home\SetupGuide;
use App\Messaging\FakePhone;
use App\Models\User;
use App\Warehouse\WarehouseSync;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $user ? ['name' => $user->name, 'email' => $user->email] : null,
                'tenantName' => $user?->tenant?->name,
                'accountUrl' => rtrim((string) config('genie-auth.issuer'), '/').'/account',
            ],
            // What the sidebar offers. Not `can`: a page's own `can` prop would replace it.
            'nav' => [
                // Import Members (HITL 60), as its routes.
                'import' => $user !== null && Gate::allows('importMembers'),
                'loyalty' => $user !== null && Gate::allows(Permission::ConfigureLoyalty->value),
                // Settings ▸ Products (HITL 3 group D, D1): what the Tenant has, for all staff.
                'products' => $user !== null && Gate::allows(Permission::ViewCdp->value),
                // The Change Log (HITL 64): Admins and Marketers, who configure loyalty.
                'changeLog' => $user !== null && Gate::allows(Permission::ConfigureLoyalty->value),
                // Compare is for everyone with cdp.view; the Library and the builder need segments.build (slice 12, D11).
                'segments' => $user !== null && Gate::allows(Permission::ViewCdp->value),
                'segmentLibrary' => $user !== null && Gate::allows(Permission::BuildSegments->value),
                'vouchers' => $user !== null && Gate::allows(Entitlement::MobileApp->value) && Gate::allows(Permission::ManageVouchersAndRewards->value),
                // Read-only without campaigns.manage (slice 11, D10).
                'campaigns' => $user !== null && Gate::allows(Permission::ViewCdp->value),
                // Customer analytics (slice 12, D11).
                'analytics' => $user !== null && Gate::allows(Permission::ViewCdp->value),
                // Voucher Performance: analytics, for Tenants with Vouchers (the Mobile App).
                'voucherAnalytics' => $user !== null && Gate::allows(Entitlement::MobileApp->value) && Gate::allows(Permission::ViewCdp->value),
                // Referrals (D5), a Mobile App product: Referral Performance and Referral Rules for everyone; All
                // Referrals names Members, so it needs their personal data.
                'referrals' => $user !== null && Gate::allows(Entitlement::MobileApp->value) && Gate::allows(Permission::ViewCdp->value),
                'allReferrals' => $user !== null && Gate::allows(Entitlement::MobileApp->value) && Gate::allows(Permission::ViewMemberPersonalData->value),
                // Banners and Pop-ups (D6): the Mobile App's, and the Mini Program's pop-ups, which every Tenant has.
                'content' => $user !== null && Gate::allows(Permission::ManageCampaigns->value),
                'fakePhone' => $user !== null && Gate::allows(Permission::SendBroadcasts->value) && FakePhone::available(),
            ],
            // The Setup Guide's steps, for the top bar's Setup icon (HITL 3 group A, A5): for staff who may take them all.
            'setup' => fn (): ?array => $user !== null && Gate::allows(Permission::ConfigureLoyalty->value) ? app(SetupGuide::class)->steps() : null,
            // The top bar's data status: when the marts were last built, the day they are as of, and the build in progress.
            'sync' => fn (): ?array => $user !== null && Gate::allows(Permission::ViewCdp->value) ? app(WarehouseSync::class)->state() : null,
            // Whether the top bar offers Export on this page (HITL 110): a page that lists Members' personal details needs
            // Export Members; the workbook's request is refused the same way (WorkbookExportController).
            // The days a page with a period opens at: what the Export popover's Default View exports (HITL 111).
            'defaultPeriodDays' => Period::DEFAULT_DAYS,
            'mayExport' => fn (): bool => $user !== null && app(PageExportAccess::class)->allows($request->route() instanceof Route ? $request->route() : null),
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
                // {id, message, description, fakePhone}: shown once as a toast (slice 9).
                'toast' => fn () => $request->session()->get('toast'),
            ],
        ];
    }
}
