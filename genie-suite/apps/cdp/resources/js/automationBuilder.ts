import type { ComputedRef, InjectionKey, Ref } from 'vue';
import type { MessageContext, MessagePlan, Reach, ReadinessCheck, SharedBuilderProps } from '@/campaignBuilder';
import { automationTimingText, triggerOnceText } from '@/campaigns';
import { __, formatNumber } from '@/i18n';
import type { SendChannel } from '@/messaging';
import { shortClockText } from '@/messaging';
import type { AutomationTiming, AutomationTrigger, OfferShown } from '@/types/cdp';

/**
 * The builder's automation mode (CDP prototype v1.1 `campaign-builder.html` with `auto`, `campaigns-data.js` TRIGGERS
 * and TRIG_AUD, K8b): the plan as the server keeps it (App\Automations\Builder\AutomationPlan), its steps, what each
 * trigger offers and fills in, and the words its steps and the Flow share.
 */

export type AutomationPlan = MessagePlan & {
    trigger: AutomationTrigger | null;
    timing: AutomationTiming | null;
    timing_value: number | null;
    /** A Set Time rather than the trigger's own time; only for a timing in days. */
    send_set: boolean;
    send_at: string | null;
    step: number;
};

export type AutomationBuilderProps = SharedBuilderProps & {
    plan: AutomationPlan;
    /** The Automation opened by Edit, as it is saved now, and its offer as its page shows it. */
    editing: { id: number; name: string; active: boolean; plan: AutomationPlan; offer: OfferShown } | null;
    /** Make It Automatic: the Win Back Campaign, and its offer and message the builder lays over the Automation's. */
    from: { id: number; name: string; message: Partial<MessagePlan> } | null;
    /** The triggers with no Automation yet, in the prototype's order; none when editing. */
    triggers: AutomationTrigger[];
};

// ---- Steps.

export type AutomationStepKey = 'trigger' | 'who' | 'offer' | 'message' | 'review';

export const AUTOMATION_STEPS: AutomationStepKey[] = ['trigger', 'who', 'offer', 'message', 'review'];

export function automationStepLabel(step: AutomationStepKey): string {
    return { trigger: __('Trigger'), who: __('Who'), offer: __('Offer'), message: __('Message'), review: __('Review') }[step];
}

export function automationStepQuestion(step: AutomationStepKey): string {
    return {
        trigger: __('What Starts It?'),
        who: __('Who Gets It?'),
        offer: __('What Are You Offering?'),
        message: __('What Does the Message Say?'),
        review: __('Is Everything Right?'),
    }[step];
}

/** The step each field the server checks (AutomationPlanCheck) is set on. */
export function automationStepOf(field: string): AutomationStepKey {
    const key = field.split('.')[0];

    if (['trigger', 'name', 'timing', 'timing_value', 'send_set', 'send_at'].includes(key)) {
        return 'trigger';
    }

    if (key === 'outlets') {
        return 'who';
    }

    return key === 'voucher_id' ? 'offer' : key === 'automation' ? 'review' : 'message';
}

// ---- What each trigger offers.

/** A timing as the presets choose it: right away, 3 days after, within 10 %. */
export type TimingChoice = { timing: AutomationTiming; value: number | null };

/**
 * The presets When It Sends offers each trigger (`PRESETS`), each a short label and its timing, and the timing Custom
 * sets with the number typed (`CUSTOM`): days after or before, or a share of the next tier. Profile completed has
 * neither: it goes out right away.
 */
export function timingPresets(trigger: AutomationTrigger): { label: string; choice: TimingChoice }[] {
    const days = (timing: AutomationTiming, value: number, label: string) => ({ label, choice: { timing, value } });
    const right = { label: __('Right Away'), choice: { timing: 'right_away' as const, value: null } };

    switch (trigger) {
        case 'welcome':
            return [right, days('days_after', 1, __('1 Day')), days('days_after', 3, __('3 Days'))];
        case 'first_order':
            return [days('days_after', 1, __('1 Day')), days('days_after', 3, __('3 Days')), days('days_after', 7, __('7 Days'))];
        case 'tier_up':
            return [right, days('days_after', 1, __('1 Day'))];
        case 'birthday':
            return [
                { label: __('1st of the Month'), choice: { timing: 'month_start', value: null } },
                days('days_before', 7, __('7 Days Before')),
                { label: __('On the Day'), choice: { timing: 'on_the_day', value: null } },
            ];
        case 'points_expiring':
            return [days('days_before', 14, __('14 Days')), days('days_before', 7, __('7 Days')), days('days_before', 3, __('3 Days'))];
        case 'near_tier':
            return [days('within', 10, __('10%')), days('within', 20, __('20%'))];
        case 'lapsed':
            return [right];
        default:
            return [];
    }
}

/** The timing Custom sets, and its unit after the number; null for profile completed. */
export function customTiming(trigger: AutomationTrigger): { timing: AutomationTiming; unit: string; prefix?: string; range: [number, number]; start: number } | null {
    const days: [number, number] = [1, 60];

    switch (trigger) {
        case 'welcome':
            return { timing: 'days_after', unit: __('days after joining'), range: days, start: 5 };
        case 'first_order':
            return { timing: 'days_after', unit: __('days after their first order'), range: days, start: 5 };
        case 'tier_up':
            return { timing: 'days_after', unit: __('days after'), range: days, start: 5 };
        case 'lapsed':
            return { timing: 'days_after', unit: __('days after they become Lapsing'), range: days, start: 5 };
        case 'birthday':
            return { timing: 'days_before', unit: __('days before the birthday'), range: days, start: 5 };
        case 'points_expiring':
            return { timing: 'days_before', unit: __('days before they expire'), range: days, start: 5 };
        case 'near_tier':
            return { timing: 'within', unit: __('% of the next tier'), prefix: __('When within'), range: [5, 50], start: 15 };
        default:
            return null;
    }
}

/**
 * What picking a trigger fills in (TRIGGERS, `startTrigger`), as a goal fills a Campaign: its timing, its Beely starter
 * WhatsApp template (CP-19) where the Tenant has it approved (by its Meta name), its channels, its name, and a push text
 * of its own. v1.1's Profile completed starts from Come back soon, as its TRIGGERS has it.
 */
export function triggerDefaults(trigger: AutomationTrigger, brand: string): { choice: TimingChoice; template?: string; channels: SendChannel[]; name: string; push?: string } {
    switch (trigger) {
        case 'welcome':
            return { choice: { timing: 'days_after', value: 1 }, template: 'welcome', channels: ['whatsapp', 'sms', 'push'], name: __('Welcome to :brand', { brand }) };
        case 'birthday':
            return { choice: { timing: 'month_start', value: null }, template: 'birthday_treat', channels: ['whatsapp', 'push'], name: __('Birthday Month Treat') };
        case 'lapsed':
            return { choice: { timing: 'right_away', value: null }, template: 'we_miss_you', channels: ['whatsapp', 'sms'], name: __('We Miss You') };
        case 'first_order':
            return { choice: { timing: 'days_after', value: 3 }, template: 'come_back_soon', channels: ['whatsapp', 'push'], name: __('Come Back for Seconds') };
        case 'points_expiring':
            return { choice: { timing: 'days_before', value: 14 }, template: 'points_expiring', channels: ['push', 'whatsapp'], name: __('Use Your Points'), push: __('Your points expire soon. Use them on your next order.') };
        case 'near_tier':
            return { choice: { timing: 'within', value: 10 }, template: 'almost_at_the_next_tier', channels: ['push', 'whatsapp'], name: __('Almost There'), push: __('You are close to your next tier.') };
        case 'tier_up':
            return { choice: { timing: 'right_away', value: null }, template: 'new_tier', channels: ['push', 'whatsapp'], name: __('Welcome to Your New Tier'), push: __('Congratulations on your new tier!') };
        case 'profile_completed':
            return { choice: { timing: 'right_away', value: null }, template: 'come_back_soon', channels: ['push', 'whatsapp'], name: __('Profile Complete Thank-You') };
    }
}

/** Whom the trigger reaches (TRIG_AUD), as Who and the Flow name them. */
export function triggerAudience(trigger: AutomationTrigger): string {
    return {
        welcome: __('Everyone who joins'),
        profile_completed: __('Members who complete their profile'),
        first_order: __('Members after their first order'),
        birthday: __('Members with a birthday that month'),
        points_expiring: __('Members with points expiring'),
        near_tier: __('Members close to the next tier'),
        tier_up: __('Members who reach a new tier'),
        lapsed: __('Members who just became Lapsing'),
    }[trigger];
}

/** Whether the timing is counted in days, so it may go out at A Set Time (`dayBased`). */
export function inDays(timing: AutomationTiming | null): boolean {
    return timing === 'days_after' || timing === 'days_before' || timing === 'on_the_day' || timing === 'month_start';
}

/**
 * Whether Send At names its own time "When Quiet Hours End": a birthday or the day points expire, days with no time
 * of their own (the prototype's `dateBased`). Lapsed member reads "Same Time as the Trigger", as in the prototype
 * (HITL 96), though the engine dates it too (App\Automations\AutomationTrigger::isDated): Lapsing lands overnight,
 * inside quiet hours, so its hint, "or 9am if during quiet hours", says when it goes out.
 */
export function isDated(trigger: AutomationTrigger | null): boolean {
    return trigger === 'birthday' || trigger === 'points_expiring';
}

/** A Set Time's half-hours, 09:00 to 20:30, inside the hours messages may go out (`SEND_TIMES`). */
export const SEND_TIMES: string[] = Array.from({ length: 24 }, (_, index) => {
    const minutes = 9 * 60 + index * 30;

    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
});

/** When it sends, as the Flow and the Now table say it (`timingLabel`): "3 days after their first order, at 10am". */
export function timingLabel(plan: Pick<AutomationPlan, 'trigger' | 'timing' | 'timing_value' | 'send_set' | 'send_at'>): string | null {
    if (plan.trigger === null || plan.timing === null) {
        return null;
    }

    const text = automationTimingText(plan.trigger, plan.timing, plan.timing_value);

    return plan.send_set && plan.send_at && inDays(plan.timing) ? __(':timing, at :time', { timing: text, time: shortClockText(plan.send_at) }) : text;
}

/** A sentence's first letter in lower case, for "Sends 3 days after joining." */
export function lowerFirst(text: string): string {
    return text.charAt(0).toLowerCase() + text.slice(1);
}

/**
 * Pre-Send Readiness for an Automation (`checks` with `auto`, frame 7): whether a month's WhatsApp, at a 30th of it a
 * day, fits Meta's daily limit; then, only to know, its once per Member rule and that opted-out Members are left out.
 * Credits are not checked (HITL 3).
 */
export function automationChecks(plan: Pick<AutomationPlan, 'trigger' | 'channels'>, figures: Reach | null, brand: string): ReadinessCheck[] {
    const rows: ReadinessCheck[] = [];
    const limit = figures?.whatsappDailyLimit ?? null;

    if (figures && limit !== null && plan.channels.includes('whatsapp')) {
        const day = Math.ceil((figures.by.whatsapp ?? 0) / 30);

        rows.push(
            day <= limit
                ? { kind: 'pos', key: 'meta', lead: __("Within Meta's daily limit:"), text: __('about :count members a day.', { count: formatNumber(day) }), counted: true }
                : {
                      kind: 'warn',
                      key: 'meta',
                      lead: __("Over Meta's daily limit:"),
                      text: __("about :count WhatsApp members a day, above :brand's :limit daily cap.", { count: formatNumber(day), brand, limit: formatNumber(limit) }),
                      counted: true,
                  },
        );
    }

    if (plan.trigger) {
        rows.push({ kind: 'info', key: 'once', lead: __('Once per member.'), text: triggerOnceText(plan.trigger), counted: false });
    }

    if (figures) {
        rows.push({
            kind: 'info',
            key: 'optout',
            lead: __('Opted-out members excluded.'),
            text: __('Members who opted out via STOP or WhatsApp do not receive marketing on any channel.'),
            counted: false,
            link: { href: '/messaging/rules', label: __('Messaging Rules') },
        });
    }

    return rows;
}

// ---- What the page shares with its steps and the Flow.

export type AutomationContext = MessageContext & {
    plan: AutomationPlan;
    page: AutomationBuilderProps;
    steps: ComputedRef<AutomationStepKey[]>;
    stepKey: ComputedRef<AutomationStepKey>;
    go: (step: AutomationStepKey) => void;
    /** Staff typed the name: a trigger picked after it keeps it. */
    nameEdited: Ref<boolean>;
    /** Picks a trigger and fills in what it calls for. */
    startTrigger: (trigger: AutomationTrigger) => void;
};

export const AUTOMATION_BUILDER: InjectionKey<AutomationContext> = Symbol('automation-builder');
