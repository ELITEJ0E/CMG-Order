import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { AutomationPlan } from '@/automationBuilder';
import type { CampaignTrendPoint, FigureSplit, Funnel, PreviewTemplate, SendCounts } from '@/campaignPage';
import { __ } from '@/i18n';
import type { SendChannel } from '@/messaging';
import type { AutomationTiming, AutomationTrigger, CampaignResult, OfferShown } from '@/types/cdp';
import type { Blank } from '@/whatsapp';

/**
 * All Automations and the Automation page (CDP prototype v1.1 `auto-campaigns.html`, `auto.html`; K8c): their props,
 * and turning one off or on as both do it.
 */

/** A row of All Automations (App\Automations\Http\AutomationList). */
export type AutomationListRow = {
    id: number;
    name: string;
    trigger: AutomationTrigger;
    timing: AutomationTiming;
    timingValue: number | null;
    active: boolean;
    voucher: string | null;
    channels: SendChannel[];
};

/** An Automation's figures this month, money in sen. */
export type AutomationListFigures = { sent: number; rate: number | null; sales: number | null; cost: number; roi: number | null };

/** This month: the last Closed Day's, from its 1st to that day. */
export type FigureMonth = { from: string; until: string };

export type AutomationListProps = {
    automations: AutomationListRow[];
    figures: { asOf: string | null; unavailable: boolean; month?: FigureMonth; byAutomation?: Record<number, AutomationListFigures> };
    /** The triggers with no Automation yet, in the prototype's order. */
    notSetUp: AutomationTrigger[];
    can: { manage: boolean; vouchers: boolean; mobileApp: boolean; add: boolean };
};

/** A month of By Trigger Month: Members first messaged in it, and the results of the runs that went out in it. */
export type AutomationMonth = { month: string; messaged: number; ordered: number; rate: number | null; sales: number; cost: number; roi: number | null };

/** The Automation page's figures (App\Campaigns\Http\Results::automationPage), this month. */
export type AutomationPageFigures = {
    asOf: string | null;
    unavailable: boolean;
    month?: FigureMonth;
    result?: CampaignResult | null;
    funnel?: Funnel | null;
    sent?: number;
    byChannel?: FigureSplit;
    failures?: Record<string, Record<string, number>>;
    /** WhatsApp messages delivered this month, live from the app's own Deliveries (v1.1 `month.delivered`). */
    delivered?: number;
    trend?: CampaignTrendPoint[];
    months?: AutomationMonth[];
};

/** One of its latest runs (Recent Sends). */
export type AutomationRunRow = {
    id: number;
    at: string;
    members: number;
    /** Moments skipped: too late, already reached by its once rule, no longer so, of another outlet. */
    skipped: { stale: number; capped: number; changed: number; otherOutlet: number };
    failure: string | null;
    delivered: boolean;
    counts: SendCounts | null;
};

export type AutomationPageProps = {
    automation: {
        id: number;
        name: string;
        trigger: AutomationTrigger;
        active: boolean;
        offer: OfferShown | null;
        /** From its first send, or, before it, the day it was turned on. */
        runs: { from: string; fired: boolean };
    };
    plan: AutomationPlan;
    /** Its WhatsApp template's name. */
    template: string | null;
    /** The template it sends, as the slide-in's Set-up Preview draws it; the placeholders' examples; the SMS sender. */
    preview: PreviewTemplate | null;
    blanks: Blank[];
    smsFrom: string;
    /** A month of the trigger: the Members it would message, and what that costs in sen. */
    schedule: { members: number; cost: number } | null;
    recent: AutomationRunRow[];
    /** Null before its first send. */
    figures: AutomationPageFigures | null;
    outlets: { id: string; name: string }[];
    channelOrder: SendChannel[];
    today: string;
    can: { manage: boolean; vouchers: boolean; mobileApp: boolean };
};

/**
 * Turning an Automation off asks first, in the prototype's words (`askOff`); turning it on does not. The server toasts
 * either with Undo.
 */
export function useAutomationSwitch() {
    const asking = ref<{ id: number; name: string; voucher: boolean } | null>(null);
    const busy = ref(false);
    const visit = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };

    const ask = computed(() =>
        asking.value === null
            ? null
            : {
                  title: __('Turn off :name?', { name: asking.value.name }),
                  description: [
                      __('No new messages will be sent and queued messages will be cancelled.'),
                      asking.value.voucher ? __('Members who already received a voucher keep it until it expires.') : '',
                  ]
                      .filter(Boolean)
                      .join(' '),
              },
    );

    function turnOff(automation: { id: number; name: string; voucher: boolean }): void {
        asking.value = automation;
    }

    function confirm(): void {
        if (asking.value !== null) {
            router.post(`/automations/${asking.value.id}/pause`, {}, { ...visit, onSuccess: () => (asking.value = null) });
        }
    }

    function turnOn(id: number): void {
        router.post(`/automations/${id}/resume`, {}, visit);
    }

    return { asking, ask, busy, turnOff, confirm, turnOn };
}
