import type { BuilderOutlet, CampaignPlan, GoalKey, Reach } from '@/campaignBuilder';
import { DAYPARTS, daypartLabel } from '@/campaignBuilder';
import type { TrendFigure } from '@/components/charts/FigureTrendCard.vue';
import { __, dateFormat, formatMoney, formatMoneyCompact, formatNumber, formatPercent, formatShare } from '@/i18n';
import type { SendChannel } from '@/messaging';
import { countAxis } from '@/trend';
import type { BroadcastStatus, CampaignResult, TestPhone } from '@/types/cdp';
import type { VoucherType } from '@/vouchers';
import type { Blank, TemplateButton } from '@/whatsapp';

/**
 * The Campaign page (CDP prototype v1.1 `campaign.html`, `campaign-page.js`; K6): what the server sends it
 * (App\Campaigns\Http\CampaignPage) and the words its parts share.
 */

export type CampaignStatus = 'draft' | 'scheduled' | 'running' | 'paused' | 'ended';

/** A Campaign's status as its chip reads it. Call during render, like __(). */
export function campaignStatusLabel(status: CampaignStatus): string {
    return { draft: __('Draft'), scheduled: __('Scheduled'), running: __('Running'), paused: __('Paused'), ended: __('Ended') }[status];
}

export function campaignStatusTone(status: CampaignStatus): string {
    return { draft: '', scheduled: 'status-chip--brand', running: 'status-chip--good', paused: 'status-chip--warn', ended: 'status-chip--muted' }[status];
}

/** A Campaign's type as Set-up and All Campaigns name it; null for a draft that has not chosen. */
export function campaignTypeLabel(timing: string | null, repeat: string | null): string | null {
    switch (timing) {
        case 'self_promote':
            return __('Self-promote');
        case 'repeating':
            return __('Repeating (:repeat)', { repeat: repeat === 'monthly' ? __('Monthly') : __('Weekly') });
        case 'once':
            return __('Send once');
        default:
            return null;
    }
}

/** How far a send has gone on every channel, live from the app's Deliveries; cost in sen. */
export type SendCounts = { queued: number; held: number; sent: number; whatsappSent: number; whatsappDelivered: number; failed: number; cost: number };

export type CampaignSend = {
    id: number;
    /** Send 1, 2...; null for the Follow Up. */
    no: number | null;
    followUp: boolean;
    status: BroadcastStatus;
    failure: string | null;
    sendAt: string;
    startedAt: string | null;
    finishedAt: string | null;
    channels: SendChannel[];
    recipients: number | null;
    leftOutRecent: number | null;
    counts: SendCounts | null;
};

/** From Message to Order (App\Campaigns\CampaignFunnel). */
export type Funnel = { messaged: number; orderedAfter: number; usedVoucher: number; optedOut: number; responseRate: number | null };

/** A split's figures, keyed by channel or send ID: its Members' funnel, its sales and its messaging cost, in sen. */
export type FigureSplit = { funnel: Record<string, Funnel>; sales: Record<string, number>; cost: Record<string, number> };

/** Each day as it stood then, from the first message: sales in sen, orders (Vouchers Used), Response Rate and ROI as fractions. */
export type CampaignTrendPoint = { date: string; sales: number; messaged: number; orders: number; responseRate: number | null; roi: number | null };

/** The warehouse's figures, as of the last Closed Day; only `asOf` and `unavailable` when it has none to give. */
export type CampaignPageFigures = {
    asOf: string | null;
    unavailable: boolean;
    result?: CampaignResult | null;
    funnel?: Funnel | null;
    byChannel?: FigureSplit;
    bySend?: FigureSplit;
    /** Failed messages by channel and reason. */
    failures?: Record<string, Record<string, number>>;
    trend?: CampaignTrendPoint[];
    goal?: GoalFigure | null;
};

/**
 * A Goal Result's figures (App\Campaigns\Http\GoalResult): the one its goal is judged on and what it was before, if
 * the goal compares; money in sen. `share`: a sign-up Campaign's share of code uses by new Members.
 */
export type GoalFigure = {
    figure: number | null;
    before: number | null;
    unit: 'members' | 'units' | 'average_order' | 'orders_per_member' | 'orders_a_week' | 'sales_a_week' | 'sales_last_year';
    share?: number | null;
};

export type CampaignRecord = {
    id: number;
    name: string;
    status: CampaignStatus;
    goal: GoalKey;
    timing: 'once' | 'repeating' | 'self_promote' | null;
    repeat: 'weekly' | 'monthly' | null;
    occasion: string | null;
    dayparts: string[];
    days: string[];
    hours: [string, string] | null;
    /** The outlet goal's outlet. */
    outlet: string | null;
    /** The Preferred Outlet: null for All Outlets. */
    outlets: string[] | null;
    places: string[];
    /** Sen. */
    promotionSpend: number | null;
    voucher: { id: number; name: string; kind: string | null; type: VoucherType | null } | null;
    segment: { id: number; name: string; archived: boolean; members: number | null } | null;
    runs: { from: string; until: string | null } | null;
    /** Edit can change it: a send still to go, or a self-promote Campaign not yet ended (K6c). */
    editable: boolean;
    createdBy: string;
    createdAt: string;
};

export type PreviewTemplate = {
    name: string;
    content: { header_type: 'none' | 'text' | 'image'; header_text: string | null; header_image_url: string | null; body: string; footer: string | null; buttons: TemplateButton[] };
};

/** A template's WhatsApp message as the Preview draws it. */
export function previewWhatsapp(template: PreviewTemplate | null) {
    const content = template?.content;

    return content
        ? {
              headerText: content.header_type === 'text' ? content.header_text : null,
              imageUrl: content.header_type === 'image' ? content.header_image_url : null,
              body: content.body,
              footer: content.footer,
              buttons: content.buttons,
          }
        : null;
}

/** Follow Up's choices: how many each reaches, the day *not ordered since* counts from, and a message's cost at most, in sen. */
export type FollowUpChoice = {
    since: string | null;
    notOrdered: number;
    /** Null when the Campaign gives no Voucher. */
    notUsed: number | null;
    perMember: number;
    /**
     * What it sends on its latest send's channels: the Beely starter Reminder, or No voucher: come by soon, once Meta has
     * approved it (`starter`, CP-41); until then the message its latest send went out with, its WhatsApp the page's
     * `template`.
     */
    message: { channels: SendChannel[]; sms: string | null; push: { title: string; body: string } | null; starter: PreviewTemplate | null };
};

export type CampaignPageProps = {
    campaign: CampaignRecord;
    sends: CampaignSend[];
    plan: CampaignPlan;
    /** A draft's: what a launch still needs, by field. */
    problems: Record<string, string>;
    /** Until the first send goes out: whom the plan would reach and what it would cost. */
    estimate: Reach | null;
    figures: CampaignPageFigures | null;
    /** While it runs and until it has been followed up: whom Follow Up would reach (K6c). */
    followUp: FollowUpChoice | null;
    /** Once it has sent: the Members a WhatsApp failed for, live, and All Members narrowed to them (CP-27). */
    failedMembers: { count: number; href: string } | null;
    /** A Win Back Campaign's Make It Automatic (K8b), with the Lapsed member Automation it updates, once set up. */
    makeAutomatic: { automation: { id: number; name: string; on: boolean } | null } | null;
    /** A scheduled Campaign's Send Test: the Tenant's Test Phones. */
    testPhones: TestPhone[];
    template: PreviewTemplate | null;
    blanks: Blank[];
    /** The name an SMS goes out under. */
    smsFrom: string;
    outlets: BuilderOutlet[];
    rules: { quietFrom: string; quietUntil: string };
    channelOrder: SendChannel[];
    today: string;
    can: { manage: boolean; vouchers: boolean; mobileApp: boolean };
};

const ZONE = 'Asia/Kuala_Lumpur';

function htmlLang(): string {
    return document.documentElement.lang || 'en';
}

/**
 * A moment as the page writes it (`campaign-page.js` R10): the Malaysian date first, then the time, "23 Nov, 10:00am",
 * with the year only when it is not this year's. Call this during render.
 */
export function momentText(iso: string, now: Date = new Date()): string {
    const at = new Date(iso);
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: ZONE, year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(at).map((part) => [part.type, part.value]));
    const year = new Intl.DateTimeFormat('en-GB', { timeZone: ZONE, year: 'numeric' }).format(now);
    const day = dateFormat({ timeZone: ZONE, day: 'numeric', month: 'short', year: parts.year === year ? undefined : 'numeric' }, htmlLang()).format(at);
    const hour = Number(parts.hour);
    const time = `${hour % 12 === 0 ? 12 : hour % 12}:${parts.minute}${hour < 12 ? 'am' : 'pm'}`;

    return __(':day, :time', { day, time });
}

/** A moment's Malaysian clock time, HH:MM, as the quiet hours are set. */
export function clockOf(iso: string): string {
    return new Intl.DateTimeFormat('en-GB', { timeZone: ZONE, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(iso));
}

/** A moment's Malaysian calendar date, YYYY-MM-DD, as the warehouse's days are kept. */
export function dayOf(iso: string): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: ZONE, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(iso));
}

/**
 * A calendar date as the page writes it: "9 Nov", with the year when it is not `today`'s, or always with `withYear` (a
 * range across two years names both). Call this during render.
 */
export function dayText(date: string, today: string, withYear = false): string {
    return dateFormat({ timeZone: 'UTC', day: 'numeric', month: 'short', year: withYear || date.slice(0, 4) !== today.slice(0, 4) ? 'numeric' : undefined }, htmlLang()).format(
        new Date(date),
    );
}

/** Two days as a range's ends, each with its year when they fall in different years: "23 Aug 2026", "23 Aug 2027". */
export function rangeEnds(from: string, until: string, today: string): [string, string] {
    const years = from.slice(0, 4) !== until.slice(0, 4);

    return [dayText(from, today, years), dayText(until, today, years)];
}

function daysBetween(from: string, until: string): number {
    return Math.round((Date.parse(until) - Date.parse(from)) / 86_400_000);
}

/**
 * The days it runs, for the link row (`runsOf`): "9 Nov to 7 Dec", or "9 Nov onwards", with what to know in its tip
 * ("4 weeks, ends in 7 days").
 */
export function runsText(runs: { from: string; until: string | null }, today: string): { text: string; note: string } {
    const { from, until } = runs;
    const [first, last] = until === null ? [dayText(from, today), ''] : rangeEnds(from, until, today);
    const text = until === null ? __(':from onwards', { from: first }) : until === from ? first : __(':from to :until', { from: first, until: last });

    if (until === null) {
        return { text, note: __('No end date') };
    }

    const length = daysBetween(from, until) + 1;
    let note = length === 1 ? __('1 day') : length % 7 === 0 ? (length === 7 ? __('1 week') : __(':count weeks', { count: length / 7 })) : __(':count days', { count: length });

    if (from <= today && until >= today) {
        const left = daysBetween(today, until);
        note = __(':length, ends in :days', { length: note, days: left === 1 ? __('1 day') : __(':count days', { count: left }) });
    } else if (from > today) {
        note = __(':length, starts in :days', { length: note, days: __(':count days', { count: daysBetween(today, from) }) });
    }

    return { text, note };
}

/** A send's name, as By Send and the rail call it. */
export function sendName(send: Pick<CampaignSend, 'no' | 'followUp'>): string {
    return send.followUp ? __('Follow Up') : __('Send :no', { no: send.no ?? 1 });
}

/** The one order the page lists channels in (R14): WhatsApp, Push Notification, SMS. */
export const CHANNEL_ORDER: readonly SendChannel[] = ['whatsapp', 'push', 'sms'];

/** The channels in the page's one order (`CHANNEL_ORDER`). */
export function channelSort(channels: SendChannel[]): SendChannel[] {
    return [...channels].sort((a, b) => CHANNEL_ORDER.indexOf(a) - CHANNEL_ORDER.indexOf(b));
}

/** An ROI as the prototype prints it (`XF.roiH`): what each RM 1 of cost returned, "RM 2.42", and as a share, "242%". */
export function roiText(roi: number): { money: string; percent: string } {
    return { money: formatMoney(Math.round(roi * 100), 'MYR'), percent: formatPercent(roi) };
}

/**
 * The trend's figures (`entityTrend`), each the last day's on its tile: Attributable Sales, Members Messaged, Response
 * Rate and Overall ROI, with the tips the page gives each. A Campaign's page and an Automation's (K8c) pick theirs.
 */
export function trendFigures(
    days: CampaignTrendPoint[],
    tips: { sales: string; messaged: string; rate: string; roi: string },
): Record<'sales' | 'messaged' | 'rate' | 'roi', TrendFigure> {
    const last = days.at(-1);
    const roiMoney = (value: number): string => roiText(value).money;
    const money = { format: (v: number) => formatMoney(v, 'MYR'), axisLabel: (v: number) => formatMoneyCompact(v, 'MYR'), unit: 'money' };
    const count = { format: (v: number) => formatNumber(v), axisLabel: countAxis, unit: 'count' };
    const dash = '—';

    return {
        sales: { key: 'sales', label: __('Attributable Sales'), tip: tips.sales, value: last ? formatMoney(last.sales, 'MYR') : dash, change: null, series: days.map((d) => d.sales), ...money },
        messaged: { key: 'messaged', label: __('Members Messaged'), tip: tips.messaged, value: last ? formatNumber(last.messaged) : dash, change: null, series: days.map((d) => d.messaged), ...count },
        rate: {
            key: 'rate',
            label: __('Response Rate'),
            tip: tips.rate,
            value: last?.responseRate === null || last === undefined ? dash : formatShare(last.responseRate),
            change: null,
            series: days.map((d) => d.responseRate),
            format: formatShare,
            axisLabel: formatPercent,
            unit: 'rate',
        },
        roi: {
            key: 'roi',
            label: __('Overall ROI'),
            tip: tips.roi,
            value: last?.roi === null || last === undefined ? dash : roiMoney(last.roi),
            change: null,
            series: days.map((d) => d.roi),
            format: roiMoney,
            axisLabel: roiMoney,
            unit: 'roi',
        },
    };
}

/** Why a WhatsApp message failed, in staff's words. */
export function failureReasonLabel(reason: string): string {
    return (
        {
            marketing_limit: __('Held back by Meta\'s marketing limit'),
            not_on_whatsapp: __('Number not on WhatsApp'),
            wrong_number: __('Wrong or inactive number'),
            template_paused: __('Template paused by Meta'),
            rate_limited: __('Sent too fast for Meta'),
        }[reason] ?? __('Other reason')
    );
}

/** A time of day as the page writes it, "3pm", "11:30am". */
function hourText(time: string): string {
    const [hour, minute] = time.split(':').map(Number);

    return `${hour % 12 === 0 ? 12 : hour % 12}${minute ? `:${String(minute).padStart(2, '0')}` : ''}${hour < 12 ? 'am' : 'pm'}`;
}

/**
 * What a goal is judged on, the Goal Result's line (`campaigns-data.js` SCOPE); null for a goal with no measure of its
 * own (an announcement, from scratch).
 */
export function goalDefinition(campaign: Pick<CampaignRecord, 'goal' | 'dayparts' | 'hours' | 'outlet'>, outletName: (id: string) => string): string | null {
    switch (campaign.goal) {
        case 'quiet_time': {
            const when = campaign.hours
                ? __(':from to :until', { from: hourText(campaign.hours[0]), until: hourText(campaign.hours[1]) })
                : campaign.dayparts
                      .map((key) => {
                          const part = DAYPARTS.find((one) => one.key === key);

                          return part ? __(':daypart (:from to :until)', { daypart: daypartLabel(key), from: hourText(part.from), until: hourText(part.to) }) : key;
                      })
                      .join(', ');

            return __('Member orders at :when on the chosen days, messaged or not. Weekly average since it started, compared with before.', { when });
        }
        case 'one_outlet':
            return __('Member sales at :outlet, messaged or not. Weekly average since it started, compared with before.', { outlet: campaign.outlet ? outletName(campaign.outlet) : __('the outlet') });
        case 'first_timers':
            return __('New members who placed a second order within 30 days of joining.');
        case 'average_spend':
            return __('Average order of the members messaged, the 4 weeks before compared with the 14 days after.');
        case 'regulars':
            return __('How many orders each messaged member placed in a month, on average: the month before the campaign compared with the month after the message.');
        case 'win_back':
            return __('Lapsing members messaged who ordered again within 14 days.');
        case 'menu_item':
            return __('Units bought by the members messaged.');
        case 'sign_ups':
            return __('People who joined and then used the code.');
        case 'festive':
            return __('Member sales over the campaign\'s days, messaged or not, compared with the same days last year.');
        default:
            return null;
    }
}
