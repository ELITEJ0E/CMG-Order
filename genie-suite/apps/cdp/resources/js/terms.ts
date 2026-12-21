import { STAGE_RULE } from '@/analytics';
import { __, formatDecimal } from '@/i18n';
import type { MemberStatus } from '@/types/cdp';

/**
 * The member and order terms (CDP prototype v1.1 `member-kpis.js`): one label and one tip per term, so All Members, All
 * Orders, a Member's page and an Order's page say the same wherever the term shows. A tip is a sentence, operator words
 * ("minus"), no formula. Where the CDP's data differs from the prototype's (App Account is a phone the app can reach;
 * Joined is the day they signed up, not a first order), the tip says what the CDP counts.
 */

/** What a tip that names a record's own facts reads. A term without an entry here has one sentence for every record. */
interface TermContexts {
    orders: undefined;
    sales: undefined;
    aov: undefined;
    /** Months before points expire; the day the balance is as at, and the next expiry, on a Member's page. */
    pointsHeld: { months?: number; asAt?: string; nextExpiry?: string };
    /** One Member's stage, and the rhythm it was judged on; none gives the sentence for every stage. */
    status: { stage?: MemberStatus; basis?: string };
    /** The tier's earn rate, a multiple of the base rate (1.5 for ×1.5). */
    tier: { rate?: number };
    marketing: undefined;
    /** Whether the Tenant has the mobile app, so app push is a broadcast channel. */
    canMessage: { app?: boolean };
    mobile: undefined;
    cadence: undefined;
    app: undefined;
    prefOutlet: undefined;
    prefChannel: undefined;
    joined: undefined;
    acqSource: undefined;
    acqOutlet: undefined;
    referredBy: undefined;
    grandTotal: undefined;
    /** The Member's tier and its rate, or a Guest's order. */
    pointsEarned: { tier?: string; rate?: number; guest?: boolean };
    dayPart: undefined;
    serviceType: undefined;
    orderStatus: undefined;
}

export type Term = keyof TermContexts;

type Entry<K extends Term> = { label: () => string; tip: (context: TermContexts[K] | undefined) => string };

/** A visited stage's rule, for one Member: "Quiet for more than 2× and up to 3× their own usual gap between orders." */
function stageSentence(stage: MemberStatus): string {
    const [lapsing, atRisk, dormant] = STAGE_RULE.multiples;

    switch (stage) {
        case 'active':
            return __('Quiet for no more than :k× their own usual gap between orders.', { k: lapsing });
        case 'lapsing':
            return __('Quiet for more than :from× and up to :to× their own usual gap between orders.', { from: lapsing, to: atRisk });
        case 'at_risk':
            return __('Quiet for more than :from× and up to :to× their own usual gap between orders.', { from: atRisk, to: dormant });
        case 'dormant':
            return __('Quiet for more than :k× their own usual gap between orders.', { k: dormant });
        case 'never_visited':
            return __('Joined, with no order yet.');
        case 'anonymised':
            return __('Personal data was removed at the member\'s request. Only the member ID is kept; signing up again makes a new account.');
    }
}

const rate = (value: number): string => formatDecimal(value, 2);

const TERMS: { [K in Term]: Entry<K> } = {
    // Members
    orders: { label: () => __('Orders'), tip: () => __('Orders this member has placed, all time.') },
    sales: { label: () => __('Sales'), tip: () => __('Everything this member has spent, all time.') },
    aov: { label: () => __('Average Order Value'), tip: () => __('What this member spends on a typical order, all time.') },
    pointsHeld: {
        label: () => __('Points Held'),
        tip: (context) => {
            const used = context?.months
                ? __('Points earned across this member\'s orders, minus those used and those expired after :months months', { months: context.months })
                : __('Points earned across this member\'s orders, minus those used and those expired');

            if (!context?.asAt) {
                return `${used}.`;
            }

            const spent = context.nextExpiry
                ? __('The oldest points are spent first and the next ones expire on :date.', { date: context.nextExpiry })
                : __('The oldest points are spent first.');

            return `${used}${__(', as at :date', { date: context.asAt })}. ${spent}`;
        },
    },
    status: {
        label: () => __('Status'),
        tip: (context) => {
            if (!context?.stage) {
                return __(
                    'Active, Lapsing, At risk and Dormant say how far a member is past their own usual gap between orders. Never visited: joined, with no order yet. Anonymised: personal data removed on request.',
                );
            }

            const sentence = stageSentence(context.stage);

            return context.basis ? `${sentence} ${context.basis}.` : sentence;
        },
    },
    tier: {
        label: () => __('Tier'),
        tip: (context) =>
            context?.rate !== undefined ? __('Earns ×:rate points per RM 1 spent.', { rate: rate(context.rate) }) : __('The loyalty tier, which sets how many points each RM 1 spent earns.'),
    },
    marketing: {
        label: () => __('Marketing'),
        tip: () => __('Consent is asked for whenever a mobile number or email is given. Do Not Direct Market stops every campaign, but not order messages or the account.'),
    },
    canMessage: {
        label: () => __('Can Be Messaged On'),
        tip: (context) =>
            context?.app === false
                ? __('The broadcast channels a campaign can use for this member. Each needs marketing consent; WhatsApp also needs the number on WhatsApp.')
                : __('The broadcast channels a campaign can use for this member. Each needs marketing consent; WhatsApp also needs the number on WhatsApp, app push a phone with the app.'),
    },
    mobile: { label: () => __('Mobile'), tip: () => __('The identity. Every other field is optional.') },
    cadence: {
        label: () => __('Visit Cadence'),
        tip: () =>
            __(
                'How often this member usually orders: the median number of days between their own orders. Weekly is 7 days or less, Fortnightly 8 to 14, Monthly 15 to 30, Occasional 31 or more. With too few orders there is nothing to measure.',
            ),
    },
    app: { label: () => __('App Account'), tip: () => __('Whether this member uses the app on a phone that can still be sent push messages.') },
    prefOutlet: { label: () => __('Preferred Outlet'), tip: () => __('Where most of this member\'s orders are placed.') },
    prefChannel: { label: () => __('Preferred Order Channel'), tip: () => __('The order channel most of this member\'s orders come through.') },
    joined: { label: () => __('Joined'), tip: () => __('The day this member signed up.') },
    acqSource: { label: () => __('Acquisition Source'), tip: () => __('How this member first signed up: at the till, in the mini program or the app, added by staff, or imported.') },
    acqOutlet: { label: () => __('Acquisition Outlet'), tip: () => __('Where an in-store sign-up happened. Online sign-ups have no outlet.') },
    referredBy: { label: () => __('Referred By'), tip: () => __('The member whose invite this member joined with.') },
    // Orders
    grandTotal: { label: () => __('Grand Total'), tip: () => __('What was paid for the order: the subtotal plus service charge and tax.') },
    pointsEarned: {
        label: () => __('Points Earned'),
        tip: (context) => {
            if (context?.guest) {
                return __('Guest orders earn nothing: there is nobody to credit.');
            }

            return context?.tier && context.rate !== undefined
                ? __('Points from the order\'s grand total at the :tier rate of ×:rate per RM 1.', { tier: context.tier, rate: rate(context.rate) })
                : __('Points from the order\'s grand total at the member\'s tier rate per RM 1.');
        },
    },
    dayPart: { label: () => __('Day Part'), tip: () => __('The part of the day the order was placed in.') },
    serviceType: { label: () => __('Service Type'), tip: () => __('How the order was served, such as dine-in, takeaway or delivery.') },
    orderStatus: { label: () => __('Order Status'), tip: () => __('Whether the order went through to the end and was completed.') },
};

/** A term's label, as every page shows it. Call this during render. */
export function termLabel(term: Term): string {
    return TERMS[term].label();
}

/** A term's one tip, with the record's own facts where the sentence names them. Call this during render. */
export function termTip<K extends Term>(term: K, context?: TermContexts[K]): string {
    return (TERMS[term] as Entry<K>).tip(context);
}

/** A visited stage's rule, for the Members in it (All Members' views): "Members quiet for no more than 2× …". */
export function stageMembersTip(stage: 'active' | 'lapsing' | 'at_risk' | 'dormant'): string {
    const [lapsing, atRisk, dormant] = STAGE_RULE.multiples;

    switch (stage) {
        case 'active':
            return __('Members quiet for no more than :k× their own usual gap between orders.', { k: lapsing });
        case 'lapsing':
            return __('Members quiet for more than :from× and up to :to× their own usual gap between orders.', { from: lapsing, to: atRisk });
        case 'at_risk':
            return __('Members quiet for more than :from× and up to :to× their own usual gap between orders.', { from: atRisk, to: dormant });
        case 'dormant':
            return __('Members quiet for more than :k× their own usual gap between orders.', { k: dormant });
    }
}

/** A day count as people say it, with its unit: "1 day", "12 days", "4.5 days". */
function daysText(days: number): string {
    return days === 1 ? __('1 day') : __(':count days', { count: formatDecimal(days) });
}

/**
 * The rhythm a Member's stage is judged on (v1.1 `member.html` `BASIS`), for Status's tip on their page: their own usual
 * gap and, when the rule held it to its limits, the gap it judged them on; or the stand-in gap until they have one.
 */
export function rhythmBasis(usualGap: number | null): string {
    if (usualGap === null) {
        return __('Too few orders for a rhythm of their own, so judged against a :days gap', { days: daysText(STAGE_RULE.standIn) });
    }

    const judged = Math.min(Math.max(usualGap, STAGE_RULE.minGap), STAGE_RULE.maxGap);
    const usually = __('Usually orders every :days', { days: daysText(usualGap) });

    return judged === usualGap ? usually : `${usually}${__(', judged as :days (the limit)', { days: daysText(judged) })}`;
}

/**
 * How long a Member has been quiet against their usual gap (v1.1 `transaction.html`), for Status's tip on an order's
 * page: "Last ordered 12 days ago, usually every 9 days".
 */
export function quietBasis(quietDays: number, usualGap: number | null): string {
    const last =
        quietDays <= 0
            ? __('Last ordered today')
            : quietDays === 1
              ? __('Last ordered yesterday')
              : __('Last ordered :count days ago', { count: formatDecimal(quietDays) });

    return usualGap === null
        ? `${last}${__(', too few orders for a rhythm of their own yet')}`
        : `${last}${__(', usually every :days', { days: daysText(usualGap) })}`;
}
