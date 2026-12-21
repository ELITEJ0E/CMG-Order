<?php

namespace App\Campaigns\Http;

use App\Campaigns\Campaign;
use App\Messaging\FakePhone;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * All Campaigns and a Campaign's page (prototype v1.1, K6 and K7), open to everyone with `cdp.view`, read-only (slice
 * 11, D10); staff with `campaigns.manage` build and run them through CampaignBuilderController and
 * CampaignStateController.
 */
final class CampaignsController
{
    /**
     * All Campaigns (K7).
     */
    public function index(CampaignList $list): Response
    {
        return Inertia::render('Campaigns/Index', $list->props());
    }

    public function show(Campaign $campaign, CampaignPage $page): Response
    {
        return Inertia::render('Campaigns/Show', $page->props($campaign));
    }

    /**
     * A toast for the next page (slice 9, D14). With `$undo`, the address its Undo posts to (K8c); with `$view`, a page
     * it links to (v1.1 `toast(…, {view, viewLabel})`, W12); else, while the fake gateway stands in, it offers the Fake
     * phone.
     *
     * @param  array{href: string, label: string}|null  $view
     * @return array{id: string, message: string, description: string|null, fakePhone: bool, undo: string|null, view: array{href: string, label: string}|null}
     */
    public static function toast(string $message, ?string $description = null, ?string $undo = null, ?array $view = null): array
    {
        return ['id' => (string) Str::uuid(), 'message' => $message, 'description' => $description, 'fakePhone' => FakePhone::available(), 'undo' => $undo, 'view' => $view];
    }

    /**
     * What the page offers besides reading it (slice 11, D10), and whether the Tenant has the Mobile App: without it there
     * are no Vouchers, so v1.1 drops every voucher part of a Campaign or Automation, and its push channel (W12).
     *
     * @return array{manage: bool, vouchers: bool, mobileApp: bool}
     */
    public static function can(): array
    {
        return [
            'manage' => Gate::allows(Permission::ManageCampaigns->value),
            'mobileApp' => Gate::allows(Entitlement::MobileApp->value),
            'vouchers' => Gate::allows(Entitlement::MobileApp->value) && Gate::allows(Permission::ManageVouchersAndRewards->value),
        ];
    }
}
