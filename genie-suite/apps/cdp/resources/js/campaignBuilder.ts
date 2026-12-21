import {
    IconBasket,
    IconBuildingStore,
    IconCalendarPlus,
    IconClock,
    IconConfetti,
    IconCopy,
    IconPencil,
    IconRepeat,
    IconRotate2,
    IconSpeakerphone,
    IconToolsKitchen2,
    IconUserPlus,
} from '@tabler/icons-vue';
import type { Component, ComputedRef, InjectionKey, Ref } from 'vue';
import type { HandoffField, HandoffOpener } from '@/handoff';
import { __, formatLongDate, formatNumber } from '@/i18n';
import type { SendChannel } from '@/messaging';
import { clockText, shortClockText } from '@/messaging';
import type { SmsComposer, TestPhone, VoucherValidityMode } from '@/types/cdp';
import type { VoucherType } from '@/vouchers';
import type { Blank, TemplateButton } from '@/whatsapp';

/**
 * The Campaign builder's model (CDP prototype v1.1 `add-campaign.html`, `campaign-builder.html`, `campaigns-data.js`
 * GOALS, K5): the goals and what each fills in, the plan as the server keeps it (App\Campaigns\Builder\CampaignPlan),
 * the steps each kind of Campaign has, and the words the steps and side cards share.
 */

export type GoalKey =
    | 'win_back'
    | 'first_timers'
    | 'regulars'
    | 'quiet_time'
    | 'average_spend'
    | 'menu_item'
    | 'one_outlet'
    | 'festive'
    | 'sign_ups'
    | 'announcement'
    | 'scratch';

export type GoalGroup = 'back' | 'more' | 'grow' | 'other';

/** What a goal fills in for staff: a Prebuilt Segment, a starter WhatsApp template, channels and timing. */
type GoalDefaults = {
    segment?: string;
    template?: string;
    channels?: SendChannel[];
    when?: 'now' | 'repeat';
    daypart?: string;
};

export type Goal = { key: GoalKey; group: GoalGroup; name: string; blurb: string; judge: string; icon: Component; defaults: GoalDefaults; alt?: boolean };

/**
 * The goals, in the picker's order, with v1.1's Segment and template for each (`campaigns-data.js` GOALS, CP-9, CP-10).
 * Each is filled in only where the Tenant has it: the Prebuilt Segment by its key, the template by its Meta name once
 * Meta has approved it, a Beely starter (StarterTemplate) but for the announcement's Opening hours, which is the
 * Tenant's own. Promote a menu item has no Segment: v1.1's "Buys from Burgers" needs menu category names, which wait on
 * the back office's menu API (deviations.md). Call during render, like __().
 */
export function goals(): Goal[] {
    return [
        {
            key: 'win_back',
            group: 'back',
            name: __('Win back lapsing members'),
            blurb: __('Reach members who have gone longer than usual without ordering.'),
            judge: __('Members won back'),
            icon: IconRotate2,
            defaults: { segment: 'lapsing', template: 'we_miss_you', channels: ['whatsapp', 'sms'], when: 'now' },
        },
        {
            key: 'first_timers',
            group: 'back',
            name: __('Turn first-timers into regulars'),
            blurb: __('Give new members a reason for a second order.'),
            judge: __('Second order rate'),
            icon: IconRepeat,
            defaults: { segment: 'new_members_one_order', template: 'come_back_soon', channels: ['whatsapp', 'push'], when: 'repeat' },
        },
        {
            key: 'regulars',
            group: 'back',
            name: __('Bring regulars in more often'),
            blurb: __('Encourage regular members to visit more frequently.'),
            judge: __('Orders per member, before and after'),
            icon: IconCalendarPlus,
            defaults: { segment: 'weekly_regulars', template: 'reminder', channels: ['push', 'whatsapp'], when: 'now' },
        },
        {
            key: 'quiet_time',
            group: 'more',
            name: __('Fill a quiet time'),
            blurb: __('Bring orders into a slow daypart or day of the week.'),
            judge: __('Orders in those hours'),
            icon: IconClock,
            defaults: { segment: 'orders_at_tea', template: 'tea_time_offer', channels: ['whatsapp', 'push'], when: 'repeat', daypart: 'tea' },
        },
        {
            key: 'average_spend',
            group: 'more',
            name: __('Increase average spend'),
            blurb: __('Encourage a bigger basket with a minimum spend or bundle.'),
            judge: __('Average order, before and after'),
            icon: IconBasket,
            defaults: { segment: 'active_members', template: 'reminder', channels: ['push', 'whatsapp'], when: 'now' },
        },
        {
            key: 'menu_item',
            group: 'more',
            name: __('Promote a menu item'),
            blurb: __('Launch a new item or boost a slower seller.'),
            judge: __('Units of the item sold to messaged members'),
            icon: IconToolsKitchen2,
            defaults: { template: 'new_on_the_menu', channels: ['whatsapp', 'push'], when: 'now' },
        },
        {
            key: 'one_outlet',
            group: 'more',
            name: __('Boost a single outlet'),
            blurb: __('Reach members whose preferred outlet is this location.'),
            judge: __("That outlet's member sales, before and after"),
            icon: IconBuildingStore,
            // v1.1's "Preferred outlet: {outlet}" is the goal's own outlet narrowing All consented members (deviations.md).
            defaults: { segment: 'all_consented_members', template: 'we_miss_you', channels: ['whatsapp', 'sms'], when: 'now' },
        },
        {
            key: 'festive',
            group: 'more',
            name: __('Run a festive promotion'),
            blurb: __('A Hari Raya, Chinese New Year, Deepavali or Christmas offer for members.'),
            judge: __('Member sales over the festive weeks, compared with last year'),
            icon: IconConfetti,
            defaults: { segment: 'active_members', template: 'festive_greetings', channels: ['whatsapp', 'push'], when: 'now' },
        },
        {
            key: 'sign_ups',
            group: 'grow',
            name: __('Grow new sign-ups'),
            blurb: __('Share a voucher on social media, with influencers or on posters. No messages are sent.'),
            judge: __('New members'),
            icon: IconUserPlus,
            defaults: {},
        },
        {
            key: 'announcement',
            group: 'other',
            name: __('Send an announcement'),
            blurb: __('An announcement with no offer: opening hours, a new outlet, a closure.'),
            judge: __('Members reached'),
            icon: IconSpeakerphone,
            defaults: { segment: 'all_consented_members', template: 'opening_hours', channels: ['push'], when: 'now' },
            alt: true,
        },
        {
            key: 'scratch',
            group: 'other',
            name: __('Start from scratch'),
            blurb: __('Choose every step yourself.'),
            judge: __('Attributable Sales and Overall ROI'),
            icon: IconPencil,
            defaults: {},
            alt: true,
        },
    ];
}

/** Duplicate a Past Campaign: a tile in the picker beside the goals, under Other. */
export const DUPLICATE = { key: 'duplicate' as const, group: 'other' as GoalGroup, icon: IconCopy };

export function goalGroupLabel(group: GoalGroup | 'all'): string {
    return { all: __('All Goals'), back: __('Bring People Back'), more: __('Sell More'), grow: __('Grow'), other: __('Other') }[group];
}

export function goalOf(key: GoalKey): Goal {
    return goals().find((goal) => goal.key === key) ?? goals()[goals().length - 1];
}

/** What a goal is judged on, inside a sentence: "Tracks second order rate." */
export function judgedOn(judge: string): string {
    return /^(Attributable Sales|Overall ROI)/.test(judge) ? judge : judge.charAt(0).toLowerCase() + judge.slice(1);
}

// ---- The plan, as the server keeps it.

export type FillSourceKey = 'first_name' | 'points_balance' | 'last_outlet' | 'voucher_name' | 'voucher_expiry' | 'text';
export type PlanFill = { source: FillSourceKey; fallback: string; text?: string | null };
export type When = 'now' | 'later' | 'repeat';

export type PlanDetails = {
    dayparts: string[];
    days: string[];
    hours_from: string | null;
    hours_to: string | null;
    outlet: string | null;
    festival: string | null;
    festival_other: boolean;
    festival_date: string | null;
    festival_last: string | null;
    occasion: string | null;
};

/**
 * The offer and message a plan sends, with its name and Preferred Outlet (App\Campaigns\Builder\PlanMessage): a
 * Campaign's plan and an Automation's share them, as their Who outlets, Offer and Message steps are the same.
 */
export type MessagePlan = {
    name: string;
    /** The Preferred Outlet: null for All Outlets; an empty list is Choose Outlets with none picked yet. */
    outlets: string[] | null;
    voucher_id: number | null;
    channels: SendChannel[];
    whatsapp_template_id: number | null;
    fills: Record<string, PlanFill>;
    sms_body: string | null;
    sms_own: boolean;
    no_app_body: string | null;
    push_title: string | null;
    push_body: string | null;
    push_own: boolean;
};

export type CampaignPlan = MessagePlan & {
    goal: GoalKey;
    details: PlanDetails;
    segment_id: number | null;
    when: When | null;
    send_on: string | null;
    send_time: string | null;
    repeat: 'weekly' | 'monthly' | null;
    starts_on: string | null;
    ends_on: string | null;
    leave_out_recent: boolean;
    places: string[];
    promotion_spend: string | null;
    step: number;
};

// ---- What the builder's page is given.

/** `members`: how many it matched on its latest run, as All Segments shows it; null before its first run. */
export type BuilderSegment = { id: number; name: string; prebuilt: string | null; members?: number | null };
/**
 * `type`: its kind as staff name it (`voucherTypeOf`); `validity`: how a copy's days are counted; `validDays`: how many
 * days a copy given today lasts.
 */
export type BuilderVoucher = { id: number; name: string; type?: VoucherType | null; validity?: VoucherValidityMode | null; validDays?: number | null };
export type BuilderOutlet = { id: string; name: string };
export type BuilderTemplate = {
    id: number;
    name: string;
    metaName: string;
    from: 'starter' | 'tenant';
    sendable: boolean;
    status: string;
    content: { header_type: 'none' | 'text' | 'image'; header_text: string | null; header_image_url: string | null; body: string; footer: string | null; buttons: TemplateButton[] };
};

/** What every builder page is given for its Who outlets, Offer and Message steps (App\Campaigns\Http\BuilderChoices). */
export type SharedBuilderProps = {
    vouchers: BuilderVoucher[] | null;
    templates: BuilderTemplate[];
    blanks: Blank[];
    outlets: BuilderOutlet[];
    channelOrder: SendChannel[];
    rules: { quietFrom: string; quietUntil: string; capMessages: number; capDays: number };
    composer: SmsComposer;
    /** Sen: WhatsApp a delivered message, SMS a part; null where the gateway has none. */
    rates: { whatsapp: number | null; sms: number | null };
    push: { available: boolean; titleLimit: number; bodyLimit: number };
    testPhones: TestPhone[];
    today: string;
    can: { manage: boolean };
};

export type BuilderProps = SharedBuilderProps & {
    plan: CampaignPlan;
    fresh: boolean;
    draft: { id: number; name: string } | null;
    /**
     * A launched Campaign opened by Edit (K6c): its next send's time, whether a send has given its voucher (which then
     * stays), and whether it has started (a self-promote Campaign then keeps its first day).
     */
    editing: { id: number; name: string; nextAt: string | null; offerFixed: boolean; started: boolean } | null;
    segments: BuilderSegment[];
    /** The Automation that already messages this goal's members while on (v1.1 `cover()`), for the Goal step's notice. */
    cover: { id: number; name: string; trigger: string } | null;
};

/** When an Automation's trigger messages members, as Add Campaign's bar and the Goal step's notice say it. */
export function coverWhenText(trigger: string): string {
    return trigger === 'lapsed' ? __('when they become Lapsing') : __('after their first order');
}

/**
 * Reach and Cost (App\Campaigns\Builder\ReachEstimate), each cost in sen: of a Campaign's Segment, or of a month of an
 * Automation's trigger (AutomationReach).
 */
export type Reach = {
    asOf: string | null;
    members: number;
    will: number;
    by: Partial<Record<SendChannel, number>>;
    /** Whom each channel could reach on its own, chosen or not. */
    reachable: Record<SendChannel, number>;
    noConsent: number;
    /** In the Segment, but their preferred outlet is not one chosen. */
    outletOut: number;
    noChannel: number;
    smsNoApp: number;
    /** Members a Campaign or Automation with the same goal messaged in the last 14 days, and the latest to. */
    overlap: { members: number; sender: { kind: 'campaign' | 'automation'; id: number; name: string } | null; leftOut: boolean } | null;
    cost: number;
    costBy: Partial<Record<SendChannel, number>>;
    whatsappDailyLimit: number | null;
};

// ---- Steps.

export type StepKey = 'goal' | 'who' | 'offer' | 'message' | 'when' | 'where' | 'review';

export function isSelfPromote(goal: GoalKey): boolean {
    return goal === 'sign_ups';
}

/** The steps by kind (`steps()`): a campaign, an announcement (no offer) or a self-promote Campaign (no message). */
export function stepsFor(goal: GoalKey): StepKey[] {
    if (isSelfPromote(goal)) {
        return ['goal', 'offer', 'where', 'review'];
    }

    return goal === 'announcement' ? ['goal', 'who', 'message', 'when', 'review'] : ['goal', 'who', 'offer', 'message', 'when', 'review'];
}

export function stepLabel(step: StepKey): string {
    return { goal: __('Goal'), who: __('Who'), offer: __('Offer'), message: __('Message'), when: __('When'), where: __('Where'), review: __('Review') }[step];
}

export function stepQuestion(step: StepKey): string {
    return {
        goal: __('What Is This Campaign For?'),
        who: __('Who Should Get It?'),
        offer: __('What Are You Offering?'),
        message: __('What Does the Message Say?'),
        when: __('When Does It Go Out?'),
        where: __('Where Will You Promote It?'),
        review: __('Is Everything Right?'),
    }[step];
}

/** The step each field the server checks (PlanCheck) is set on. */
export const STEP_OF_FIELD: Record<string, StepKey> = {
    name: 'goal',
    goal: 'goal',
    details: 'goal',
    segment_id: 'who',
    outlets: 'who',
    voucher_id: 'offer',
    channels: 'message',
    whatsapp_template_id: 'message',
    fills: 'message',
    sms_body: 'message',
    no_app_body: 'message',
    push_title: 'message',
    push_body: 'message',
    when: 'when',
    send_on: 'when',
    send_time: 'when',
    repeat: 'when',
    ends_on: 'when',
    starts_on: 'where',
    places: 'where',
    promotion_spend: 'where',
};

export function stepOfField(field: string, goal: GoalKey): StepKey {
    const step = STEP_OF_FIELD[field.split('.')[0]] ?? 'goal';

    // A self-promote Campaign's end date is on Where, beside its start.
    return step === 'when' && isSelfPromote(goal) ? 'where' : step;
}

// ---- The words the steps share.

export const DAYPARTS: { key: string; from: string; to: string }[] = [
    { key: 'breakfast', from: '07:00', to: '11:00' },
    { key: 'lunch', from: '11:30', to: '15:00' },
    { key: 'tea', from: '15:00', to: '17:00' },
    { key: 'dinner', from: '17:00', to: '21:00' },
    { key: 'late', from: '21:00', to: '22:00' },
];

export const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
export const FESTIVALS = ['Hari Raya', 'Chinese New Year', 'Deepavali', 'Christmas'];
export const OCCASIONS = ['Christmas', 'Chinese New Year', 'Hari Raya', 'Deepavali', 'School holidays'];
export const PLACES = ['instagram', 'facebook', 'tiktok', 'influencers', 'paid_ads', 'posters', 'other'];

export function daypartLabel(key: string): string {
    return { breakfast: __('Breakfast'), lunch: __('Lunch'), tea: __('Tea'), dinner: __('Dinner'), late: __('Late') }[key] ?? key;
}

/** A quiet time's hours as the builder says them (`dpLabel`): its own hours, or each daypart with its hours. Call during render. */
export function quietHoursText(details: Pick<PlanDetails, 'dayparts' | 'hours_from' | 'hours_to'>): string {
    return details.hours_from && details.hours_to
        ? __(':from to :to', { from: clockText(details.hours_from), to: clockText(details.hours_to) })
        : DAYPARTS.filter((one) => details.dayparts.includes(one.key))
              .map((one) => __(':daypart (:from to :to)', { daypart: daypartLabel(one.key), from: clockText(one.from), to: clockText(one.to) }))
              .join(__(' and '));
}

export function dayLabel(key: string): string {
    return { mon: __('Mon'), tue: __('Tue'), wed: __('Wed'), thu: __('Thu'), fri: __('Fri'), sat: __('Sat'), sun: __('Sun') }[key] ?? key;
}

export function placeLabel(key: string): string {
    return {
        instagram: __('Instagram'),
        facebook: __('Facebook'),
        tiktok: __('TikTok'),
        influencers: __('Influencers'),
        paid_ads: __('Paid Ads'),
        posters: __('Posters in Outlet'),
        other: __('Other'),
    }[key] ?? key;
}

/** Days as the prototype says them (`daysLabel`): every day, Mon to Fri, weekends, or the days. */
/**
 * Whom the Preferred Outlet keeps, as Review and the Summary say it (`outLabel`): the outlet goal's own outlet, all of
 * them, or how many of them. The CDP knows no regions, so it never names one.
 */
export function outletsText(plan: Pick<CampaignPlan, 'outlets'> & Partial<Pick<CampaignPlan, 'goal' | 'details'>>, outlets: BuilderOutlet[]): string {
    const name = (id: string): string => outlets.find((one) => one.id === id)?.name ?? id;

    if (plan.goal === 'one_outlet' && plan.details) {
        return plan.details.outlet ? name(plan.details.outlet) : __('Not set');
    }

    if (plan.outlets === null || (outlets.length > 0 && plan.outlets.length === outlets.length)) {
        return __('all :count outlets', { count: formatNumber(outlets.length) });
    }

    if (plan.outlets.length === 0) {
        return __('no outlets chosen');
    }

    return plan.outlets.length === 1 ? name(plan.outlets[0]) : __(':count of :total outlets', { count: formatNumber(plan.outlets.length), total: formatNumber(outlets.length) });
}

export function daysText(days: string[]): string {
    const sorted = DAYS.filter((day) => days.includes(day));

    if (sorted.length === 7) {
        return __('every day');
    }

    if (sorted.join() === 'mon,tue,wed,thu,fri') {
        return __('Mon to Fri');
    }

    return sorted.join() === 'sat,sun' ? __('weekends') : sorted.map(dayLabel).join(', ');
}

/** The default name a goal gives a new Campaign (`startGoal`). */
export function defaultName(goal: GoalKey, details: Pick<PlanDetails, 'dayparts' | 'outlet' | 'festival'>): string {
    switch (goal) {
        case 'win_back':
            return __('Win Back Lapsing');
        case 'first_timers':
            return __('Second Visit Weekly');
        case 'regulars':
            return __('Regulars Double Points');
        case 'quiet_time':
            return __(':daypart-Time Boost', { daypart: daypartLabel(details.dayparts[0] ?? 'tea') });
        case 'average_spend':
            return __('Bigger Basket Week');
        case 'menu_item':
            return __('New Item Launch');
        case 'one_outlet':
            return __(':outlet Comeback', { outlet: details.outlet ?? __('Outlet') });
        case 'festive':
            return __(':festival Feast', { festival: details.festival ?? __('Christmas') });
        case 'sign_ups':
            return __('Sign-up Code Drop');
        case 'announcement':
            return __('Announcement');
        default:
            return '';
    }
}

/**
 * A push from a message (`pushFrom`): its first sentence is the title, the sentences after it up to 110 characters
 * the text; a message of one sentence is the text alone.
 */
export function pushFrom(body: string): { title: string; body: string } | null {
    const parts = unstyled(body).replace(/\s+/g, ' ').trim().match(/[^.!?]+[.!?]?/g) ?? [];

    const [first, ...rest] = parts;

    if (first === undefined) {
        return null;
    }

    if (rest.length === 0) {
        return { title: '', body: first.trim() };
    }

    let text = '';

    for (const part of rest) {
        const next = text ? `${text} ${part.trim()}` : part.trim();

        if (part.trim() && next.length <= 110) {
            text = next;
        }
    }

    return { title: first.trim(), body: text };
}

/**
 * The SMS a WhatsApp template becomes (`smsFrom`): its text without WhatsApp's styles. The head and the opt-out link
 * are added as it is sent.
 */
export function smsFrom(body: string): string {
    return unstyled(body).replace(/\s+\n/g, '\n').trim();
}

/** WhatsApp text without its *bold*, _italic_ and ~strike~ marks; a blank keeps its own underscores ({{first_name}}). */
function unstyled(text: string): string {
    return text
        .split(/(\{\{\s*[a-z0-9_]+\s*\}\})/i)
        .map((part, index) => (index % 2 === 1 ? part : part.replace(/[*_~]/g, '')))
        .join('');
}

/** The fill a blank gets to begin with: the Member's own value where there is one, else text staff write. */
export function defaultFill(blank: string, brand: string): PlanFill {
    switch (blank) {
        case 'first_name':
            return { source: 'first_name', fallback: __('there') };
        case 'last_outlet':
            return { source: 'last_outlet', fallback: brand };
        case 'points_balance':
            return { source: 'points_balance', fallback: __('your') };
        case 'voucher_name':
            return { source: 'voucher_name', fallback: __('your treat') };
        case 'voucher_expiry':
            return { source: 'voucher_expiry', fallback: __('soon') };
        default:
            return { source: 'text', fallback: '', text: '' };
    }
}

/** The blanks a Member can be missing, which staff give a fallback for (the signed wireframe's Personalisation Fallbacks). */
export const MEMBER_BLANKS = ['first_name', 'last_outlet', 'points_balance'];

/** The main button's words (`mainLabel`). */
export function mainLabel(plan: Pick<CampaignPlan, 'goal' | 'when' | 'send_on'>, today: string): string {
    if (isSelfPromote(plan.goal)) {
        return __('Start Campaign');
    }

    if (plan.when === 'repeat') {
        return __('Schedule Campaign');
    }

    return plan.when === 'later' && plan.send_on !== today ? __('Schedule Send') : __('Send Now');
}

/** When it goes out, as Review reads it (`whenLabel`). */
export function whenText(plan: Pick<CampaignPlan, 'when' | 'send_on' | 'send_time' | 'repeat' | 'ends_on'>): string {
    const at = plan.send_on && plan.send_time ? __(':date, :time', { date: formatLongDate(plan.send_on), time: clockText(plan.send_time) }) : __('date not set');

    switch (plan.when) {
        case 'now':
            return __('Now, as soon as you launch');
        case 'later':
            return __('Once, :at', { at });
        case 'repeat':
            return plan.ends_on
                ? __(':repeat from :at, until :end', { repeat: plan.repeat === 'monthly' ? __('Monthly') : __('Weekly'), at, end: formatLongDate(plan.ends_on) })
                : __(':repeat from :at', { repeat: plan.repeat === 'monthly' ? __('Monthly') : __('Weekly'), at });
        default:
            return __('Not set');
    }
}

/** Whether a time of day falls in the quiet hours, which run over midnight. */
export function inQuietHours(time: string, from: string, until: string): boolean {
    return from > until ? time >= from || time < until : time >= from && time < until;
}

/** Adds days to a Y-m-d date. */
export function addDays(date: string, days: number): string {
    const day = new Date(`${date}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
}

/** The Malaysian time now, HH:MM. */
export function malaysianTime(): string {
    return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Kuala_Lumpur', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date());
}

/**
 * What a builder page shares with the steps a Campaign and an Automation both have (the Preferred Outlet, Offer and
 * Message): the plan as staff have it (reactive, the steps write to it), the page's choices, Reach and Cost, each
 * field's error, and the WhatsApp template's texts that SMS and push mirror.
 */
export type MessageContext = {
    plan: MessagePlan;
    page: SharedBuilderProps;
    brand: ComputedRef<string>;
    template: ComputedRef<BuilderTemplate | null>;
    /** The blanks the plan's texts hold, each once, in the order they first appear. */
    blanks: ComputedRef<string[]>;
    reach: Ref<Reach | null>;
    reachState: Ref<'idle' | 'loading' | 'error'>;
    /** What the plan still needs (PlanCheck, AutomationPlanCheck), by field, as the server last said. */
    problems: ComputedRef<Record<string, string>>;
    error: (field: string) => string | undefined;
    /** The WhatsApp template's texts (`syncMsg`): SMS and push mirror them until staff edit their own. */
    mirror: () => void;
    /** Picks the voucher, or none, and swaps the message-only starter in or out (`pickV`, CP-11). */
    pickVoucher: (id: number | null) => void;
    /** Until there is someone to count, what is missing ("Choose a segment first"); null once there is. */
    audienceMissing: ComputedRef<string | null>;
    /** An Automation's figures are a month of its trigger. */
    monthly: boolean;
    /** The Vouchers to choose from: the page's, and one made in a tab this builder opened (W8); null with no Mobile App. */
    vouchers: ComputedRef<BuilderVoucher[] | null>;
    /** The query for a Segment or Voucher builder this one opens in a new tab, which hands what it makes back (W8). */
    handoff: (field: HandoffField) => HandoffOpener;
};

export const BUILDER_MESSAGE: InjectionKey<MessageContext> = Symbol('builder-message');

/** What the Campaign builder's page shares with its own steps and side cards, beyond the message's. */
export type BuilderContext = MessageContext & {
    plan: CampaignPlan;
    page: BuilderProps;
    steps: ComputedRef<StepKey[]>;
    go: (step: StepKey) => void;
    /** Staff changed it by hand: the name, or a text that no longer mirrors the WhatsApp one. */
    nameEdited: Ref<boolean>;
    /** The Segments to choose from: the page's, and one made in a tab this builder opened (W8). */
    segments: ComputedRef<BuilderSegment[]>;
    /** What Change goal kept from the goal before (v1.1 `B.kept`): its words, for the Goal step's notice. */
    kept: Ref<string[]>;
    /** Start fresh: the goal's own choices, nothing kept (v1.1 `freshGoal`). */
    freshGoal: () => void;
    /** Staff chose a one-off over the Automation that covers the goal (`&oneoff=1`, or the notice's button). */
    oneOff: Ref<boolean>;
};

export const BUILDER: InjectionKey<BuilderContext> = Symbol('campaign-builder');

/** One row of Pre-Send Readiness: passed, worth a look, failed, or to know; `counted` rows make up "All N checks passed". */
export type ReadinessCheck = {
    kind: 'pos' | 'warn' | 'bad' | 'info';
    key: string;
    lead: string;
    text: string;
    counted: boolean;
    /** The overlap row's: staff can leave recently messaged Members out from it. */
    tick?: boolean;
    link?: { href: string; label: string };
};

/**
 * Pre-Send Readiness (`checks`), the checks a send makes, for the builder's Review and a scheduled Campaign's page:
 * whether it overlaps a Campaign or Automation with the same goal in the last 14 days, whether WhatsApp's share fits Meta's daily
 * limit, and, given the send's Malaysian time, whether it falls in the quiet hours; then that opted-out Members are
 * left out. None for a self-promote Campaign, which messages nobody.
 */
export function readinessChecks(
    plan: Pick<CampaignPlan, 'goal' | 'channels' | 'leave_out_recent' | 'when' | 'send_on'>,
    figures: Reach | null,
    today: string,
    quiet?: { time: string; from: string; until: string },
): ReadinessCheck[] {
    if (isSelfPromote(plan.goal) || figures === null) {
        return [];
    }

    const rows: ReadinessCheck[] = [];

    if (figures.overlap !== null && figures.overlap.members > 0) {
        const sender = figures.overlap.sender;
        const name = sender?.name ?? __('another campaign');
        const link = sender ? { href: `/${sender.kind === 'automation' ? 'automations' : 'campaigns'}/${sender.id}`, label: __('Open :name', { name }) } : undefined;
        const count = formatNumber(figures.overlap.members);
        rows.push(
            plan.leave_out_recent
                ? { kind: 'pos', key: 'overlap', lead: __('Excluded.'), text: __(':count of these members received :name in the last 14 days and are excluded by default.', { count, name }), counted: true, tick: true, link }
                : { kind: 'warn', key: 'overlap', lead: __('Included.'), text: __(':count of these members received :name in the last 14 days and will also receive this campaign.', { count, name }), counted: true, tick: true, link },
        );
    } else {
        rows.push({ kind: 'pos', key: 'overlap', lead: __('No overlap.'), text: __('No campaign with this goal messaged these members in the last 14 days.'), counted: true });
    }

    const limit = figures.whatsappDailyLimit;

    if (plan.channels.includes('whatsapp') && limit !== null) {
        const members = figures.by.whatsapp ?? 0;
        const day = plan.when === 'repeat' ? __('per send') : plan.when === 'later' && plan.send_on !== today ? __('that day') : __('today');

        rows.push(
            members <= limit
                ? { kind: 'pos', key: 'meta', lead: __('Within Meta\'s daily limit:'), text: __(':count of :limit members :day.', { count: formatNumber(members), limit: formatNumber(limit), day }), counted: true }
                : { kind: 'warn', key: 'meta', lead: __('Over Meta\'s daily limit:'), text: __('about :count WhatsApp members, above your :limit daily cap. Sends across :days days.', { count: formatNumber(members), limit: formatNumber(limit), days: Math.ceil(members / limit) }), counted: true },
        );
    }

    if (quiet) {
        rows.push(
            inQuietHours(quiet.time, quiet.from, quiet.until)
                ? { kind: 'warn', key: 'quiet', lead: __('In quiet hours.'), text: __(':time is in quiet hours. It will go out at :until.', { time: clockText(quiet.time), until: shortClockText(quiet.until) }), counted: true }
                : { kind: 'pos', key: 'quiet', lead: __('Outside quiet hours.'), text: __(':from to :until.', { from: shortClockText(quiet.from), until: shortClockText(quiet.until) }), counted: true },
        );
    }

    rows.push({
        kind: 'info',
        key: 'optout',
        lead: __('Opted-out members excluded.'),
        text: __('Members who opted out via STOP or WhatsApp do not receive marketing on any channel.'),
        counted: false,
        link: { href: '/messaging/rules', label: __('Messaging Rules') },
    });

    return rows;
}

/** Pre-Send Readiness's line: "All 3 checks passed." or "2 of 3 checks passed.", of the rows that count; one is "The check passed." */
export function readinessSummary(checks: ReadinessCheck[]): string {
    const counted = checks.filter((check) => check.counted);
    const passed = counted.filter((check) => check.kind === 'pos').length;

    if (counted.length === 1) {
        return passed === 1 ? __('The check passed.') : __('The check did not pass.');
    }

    return passed === counted.length ? __('All :count checks passed.', { count: counted.length }) : __(':passed of :count checks passed.', { passed, count: counted.length });
}
