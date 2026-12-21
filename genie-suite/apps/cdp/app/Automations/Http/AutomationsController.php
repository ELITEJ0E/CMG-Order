<?php

namespace App\Automations\Http;

use App\Automations\Automation;
use App\Automations\AutomationSwitch;
use App\Campaigns\Http\CampaignsController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * All Automations and each Automation's page (CDP prototype v1.1 `auto-campaigns.html`, `auto.html`; K8c), open to
 * everyone with `cdp.view`, read-only (D10); staff with `campaigns.manage` turn one off, which cancels its queued
 * messages, and on, from when it sends what falls due (D14). Each switch toasts with Undo, the other switch. Setting
 * one up and changing it is the builder's automation mode (K8b).
 */
final class AutomationsController
{
    public function index(AutomationList $list): Response
    {
        return Inertia::render('Automations/Index', $list->props());
    }

    public function show(Automation $automation, AutomationPage $page): Response
    {
        return Inertia::render('Automations/Show', $page->props($automation));
    }

    /**
     * Turn Off, once its confirmation is accepted.
     */
    public function pause(Request $request, Automation $automation, AutomationSwitch $switch): RedirectResponse
    {
        $switch->turnOff($this->user($request)->id, $automation);

        return back()->with('toast', CampaignsController::toast(
            __(':name is off. Queued messages were cancelled.', ['name' => $automation->name]),
            undo: route('automations.resume', $automation, false),
        ));
    }

    /**
     * Turn On: it asks nothing first.
     */
    public function resume(Request $request, Automation $automation, AutomationSwitch $switch): RedirectResponse
    {
        $switch->turnOn($this->user($request)->id, $automation);

        return back()->with('toast', CampaignsController::toast(
            __(':name turned on. Eligible members will receive it on their next trigger.', ['name' => $automation->name]),
            undo: route('automations.pause', $automation, false),
        ));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
