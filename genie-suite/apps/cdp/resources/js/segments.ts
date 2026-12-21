import { __, formatDate, formatMoney, formatMonth, formatNumber } from '@/i18n';
import { channelLabel, orderTypeLabel } from '@/members';
import { dayPartLabel } from '@/transactions';
import type { Channel, FactKey, LifecycleStage, OperatorKey, SegmentCadence, SegmentChoices, SegmentCondition, SegmentFamily, SegmentLine, SegmentRules } from '@/types/cdp';

// Labels for the Segment catalogue's codes. Call these during render, like __().

/** Genie's families for its Prebuilt Segments, in `all-segments.html`'s order (HITL 21). */
export const FAMILIES: SegmentFamily[] = ['lifecycle', 'value', 'rhythm', 'order_channel', 'location', 'loyalty', 'data_quality'];

/** Whether anything uses a Segment (a Campaign sends to it, an Automation reaches its Members), unless archived. */
export type SegmentStatus = 'in_use' | 'not_used' | 'archived';

export function segmentStatus(archived: boolean, uses: number): SegmentStatus {
    return archived ? 'archived' : uses > 0 ? 'in_use' : 'not_used';
}

/** Its words, the same on All Segments and the Segment's page (`all-segments.html`, `segment.html`). */
export function segmentStatusLabel(status: SegmentStatus): string {
    return { in_use: __('In Use'), not_used: __('Not Used'), archived: __('Archived') }[status];
}

/** A family's name; the Tenant's own Segments are Custom. */
export function familyLabel(family: SegmentFamily | 'custom'): string {
    return {
        lifecycle: __('Lifecycle'),
        value: __('Value'),
        rhythm: __('Rhythm'),
        order_channel: __('Order Channel'),
        location: __('Location'),
        loyalty: __('Loyalty'),
        data_quality: __('Data Quality'),
        custom: __('Custom'),
    }[family];
}

/** The Visit Cadences, most frequent first: each Member is in one (`App\Analytics\Rhythm`). */
export const CADENCES: SegmentCadence['key'][] = ['weekly', 'fortnightly', 'monthly', 'occasional', 'not_known_yet'];

/** A Visit Cadence's name, as its Prebuilt Segment and Segment Performance call it (v1.1 `seg-model.js`). */
export function cadenceLabel(key: SegmentCadence['key']): string {
    return {
        weekly: __('Weekly Regulars'),
        fortnightly: __('Fortnightly Regulars'),
        monthly: __('Monthly Regulars'),
        occasional: __('Occasional Visitors'),
        not_known_yet: __('Rhythm Not Yet Known'),
    }[key];
}

export type FactGroup = 'visits' | 'rhythm' | 'where' | 'loyalty' | 'profile';

export const factGroups: { key: FactGroup; facts: FactKey[] }[] = [
    { key: 'visits', facts: ['last_visit', 'first_visit', 'visits', 'spend', 'average_spend'] },
    { key: 'rhythm', facts: ['visit_cadence', 'usual_gap_days', 'lifecycle_stage'] },
    { key: 'where', facts: ['favourite_outlet', 'visited_outlet', 'top_outlet_share', 'main_channel', 'main_order_type', 'main_day_part'] },
    { key: 'loyalty', facts: ['tier', 'tier_reached', 'points_balance', 'points_earned', 'points_redeemed', 'points_expiring'] },
    { key: 'profile', facts: ['birthday_month', 'joined', 'joined_outlet', 'consent', 'profile_complete'] },
];

export function factGroupLabel(group: FactGroup): string {
    return { visits: __('Visits and spend'), rhythm: __('Rhythm'), where: __('Where and how'), loyalty: __('Loyalty'), profile: __('Profile and consent') }[group];
}

export function factLabel(fact: FactKey): string {
    return {
        last_visit: __('Last Visit'),
        first_visit: __('First Visit'),
        visits: __('Visits'),
        spend: __('Spend'),
        average_spend: __('Average spend per Visit'),
        visit_cadence: __('Visit Cadence'),
        usual_gap_days: __('Usual gap (days)'),
        lifecycle_stage: __('Lifecycle Stage'),
        favourite_outlet: __('Favourite outlet'),
        main_channel: __('Main channel'),
        main_order_type: __('Main order type'),
        main_day_part: __('Usual daypart'),
        visited_outlet: __('Visited outlet'),
        top_outlet_share: __('Share of Visits at their top outlet (%)'),
        tier: __('Tier'),
        tier_reached: __('Tier reached'),
        points_balance: __('Points balance'),
        points_earned: __('Points earned'),
        points_redeemed: __('Points redeemed'),
        points_expiring: __('Points expiring'),
        birthday_month: __('Birthday month'),
        joined: __('Joined'),
        joined_outlet: __('Joined at outlet'),
        consent: __('Consent'),
        profile_complete: __('Profile complete'),
    }[fact];
}

export function operatorLabel(operator: OperatorKey): string {
    return {
        within: __('in the last'),
        not_within: __('not in the last'),
        never: __('never'),
        gte: __('at least'),
        lte: __('at most'),
        eq: __('exactly'),
        between: __('between'),
        // v1.1's "is" and "is not"; a condition may name several values, any of which matches.
        in: __('is'),
        not_in: __('is not'),
        unknown: __('not known yet'),
        current_month: __('is this month'),
        granted: __('given for'),
        not_granted: __('not given for'),
        yes: __('yes'),
        no: __('no'),
    }[operator];
}

export function stageLabel(stage: LifecycleStage): string {
    return { never_visited: __('Never visited'), active: __('Active'), lapsing: __('Lapsing'), at_risk: __('At risk'), dormant: __('Dormant') }[stage];
}

/** An order's channel. QR orders are BYOD, as on the Dashboard; a delivery platform's name is its own in every language. */
export function salesChannelLabel(channel: string): string {
    const labels: Record<string, string> = {
        pos: __('POS'),
        mini_program: __('Mini program'),
        app: __('App'),
        qr: __('BYOD'),
        kiosk: __('Kiosk'),
        grabfood: 'GrabFood',
        shopeefood: 'ShopeeFood',
        foodpanda: 'FoodPanda',
    };

    return labels[channel] ?? channel;
}

/** What a condition's value is, so the builder shows the right input. */
export type ValueKind = 'count' | 'money' | 'percent' | 'gapDays' | 'points' | 'options' | 'consent' | 'none';

export function valueKind(condition: SegmentCondition): ValueKind {
    if (['within', 'not_within', 'never', 'unknown', 'current_month', 'yes', 'no'].includes(condition.operator)) {
        return 'none';
    }

    if (condition.operator === 'in' || condition.operator === 'not_in') {
        return 'options';
    }

    if (condition.operator === 'granted' || condition.operator === 'not_granted') {
        return 'consent';
    }

    const kinds: Partial<Record<FactKey, ValueKind>> = {
        spend: 'money',
        average_spend: 'money',
        top_outlet_share: 'percent',
        usual_gap_days: 'gapDays',
        points_balance: 'points',
        points_earned: 'points',
        points_redeemed: 'points',
        points_expiring: 'points',
    };

    return kinds[condition.fact] ?? 'count';
}

/** The values an "is" or "is not" condition offers, with their labels. */
export function options(fact: FactKey, choices: SegmentChoices): { value: string | number; label: string }[] {
    switch (fact) {
        case 'lifecycle_stage':
            return choices.stages.map((stage) => ({ value: stage, label: stageLabel(stage) }));
        case 'visit_cadence':
            return CADENCES.map((cadence) => ({ value: cadence, label: cadenceLabel(cadence) }));
        case 'favourite_outlet':
        case 'visited_outlet':
        case 'joined_outlet':
            return choices.outlets.map((outlet) => ({ value: outlet, label: outlet }));
        case 'main_channel':
            return choices.channels.map((channel) => ({ value: channel, label: salesChannelLabel(channel) }));
        case 'main_order_type':
            return choices.orderTypes.map((type) => ({ value: type, label: orderTypeLabel(type) }));
        case 'main_day_part':
            return choices.dayParts.map((part) => ({ value: part, label: dayPartLabel(part) }));
        case 'tier':
            return choices.tiers.map((tier) => ({ value: tier.code, label: tier.name }));
        case 'birthday_month':
            return Array.from({ length: 12 }, (_, index) => ({ value: index + 1, label: formatMonth(index + 1) }));
        default:
            return [];
    }
}

/** Words after the number of days: "days" for a window back from the as-of date, or ahead of it for points expiring. */
export function windowLabel(fact: FactKey): string {
    return fact === 'points_expiring' ? __('days ahead') : __('days');
}

/** A fact's name in a sentence: the builder's label without the unit it puts in brackets. */
function factName(fact: FactKey): string {
    const names: Partial<Record<FactKey, string>> = { usual_gap_days: __('Usual gap'), top_outlet_share: __('Share of Visits at their top outlet') };

    return names[fact] ?? factLabel(fact);
}

/** One value of a condition, with its unit. Money is in sen. */
function valueText(condition: SegmentCondition, value: number | string, tiers: Record<string, string>): string {
    if (typeof value === 'string') {
        switch (condition.fact) {
            case 'lifecycle_stage':
                return stageLabel(value as LifecycleStage);
            case 'visit_cadence':
                return CADENCES.includes(value as SegmentCadence['key']) ? cadenceLabel(value as SegmentCadence['key']) : value;
            case 'main_channel':
                return salesChannelLabel(value);
            case 'main_order_type':
                return orderTypeLabel(value);
            case 'main_day_part':
                return dayPartLabel(value);
            case 'tier':
                return tiers[value] ?? value;
            default:
                return value;
        }
    }

    switch (valueKind(condition)) {
        case 'money':
            return formatMoney(value, 'MYR');
        case 'percent':
            return __(':value%', { value: formatNumber(value) });
        case 'gapDays':
            return value === 1 ? __('1 day') : __(':value days', { value: formatNumber(value) });
        case 'points':
            return value === 1 ? __('1 point') : __(':value points', { value: formatNumber(value) });
        default:
            return condition.fact === 'birthday_month' ? formatMonth(value) : formatNumber(value);
    }
}

/** A window of days: "in the last 28 days" reads "28 days", points expiring "28 days ahead". */
function windowText(fact: FactKey, days: number): string {
    if (fact === 'points_expiring') {
        return days === 1 ? __('1 day ahead') : __(':days days ahead', { days: formatNumber(days) });
    }

    return days === 1 ? __('1 day') : __(':days days', { days: formatNumber(days) });
}

/** A condition's values, each as words with its unit. */
function valuesText(condition: SegmentCondition, tiers: Record<string, string>): string[] {
    return (Array.isArray(condition.value) ? condition.value : condition.value === undefined ? [] : [condition.value]).map((value) => valueText(condition, value, tiers));
}

/** "8 and 14 days": the unit once, after the second number; money and shares keep theirs. */
function rangeText(condition: SegmentCondition, values: string[]): { from: string; to: string } {
    const kind = valueKind(condition);
    const from = Array.isArray(condition.value) && typeof condition.value[0] === 'number' && (kind === 'gapDays' || kind === 'points') ? formatNumber(condition.value[0]) : (values[0] ?? '');

    return { from, to: values[1] ?? '' };
}

/**
 * One condition as words: "Lifecycle Stage is Lapsing or At risk", "Visits is at least 3 in the last 90 days". Inside a
 * rule, every condition after the first reads on in lower case (`lower`, v1.1 `SEG.ruleText`): "… and visits is at
 * least 3"; only the fact's name is lowered, never a value.
 */
export function conditionText(condition: SegmentCondition, tiers: Record<string, string>, lower = false): string {
    const fact = lower ? factName(condition.fact).toLocaleLowerCase() : factName(condition.fact);
    const operator = operatorLabel(condition.operator);
    const values = valuesText(condition, tiers);
    const window = condition.days === undefined ? '' : windowText(condition.fact, condition.days);

    switch (condition.operator) {
        case 'within':
        case 'not_within':
            return __(':fact :operator :window', { fact, operator, window });
        case 'never':
        case 'yes':
        case 'no':
            return __(':fact: :operator', { fact, operator });
        case 'unknown':
        case 'current_month':
            return __(':fact :operator', { fact, operator });
        case 'granted':
        case 'not_granted':
            return __(':fact :operator :channel', { fact, operator, channel: channelLabel(condition.value as Channel) });
        case 'in':
            return __(':fact is :values', { fact, values: values.join(__(' or ')) });
        case 'not_in':
            return __(':fact is not :values', { fact, values: values.join(__(' or ')) });
        case 'between': {
            const text = __(':fact is between :from and :to', { fact, ...rangeText(condition, values) });

            return window ? __(':condition over :window', { condition: text, window }) : text;
        }
        default: {
            const text = __(':fact is :operator :value', { fact, operator, value: values[0] ?? '' });

            return window ? __(':condition over :window', { condition: text, window }) : text;
        }
    }
}

/**
 * One condition as the Segment page's chips (CDP hi-fi v1.0 `SEG.ruleTokens`): the fact, the comparison and the value,
 * then the window of days when it has one ("over 90 days"). A condition with nothing to compare against has no value.
 */
export function conditionTokens(condition: SegmentCondition, tiers: Record<string, string>): { fact: string; operator: string; value: string | null; window: string | null } {
    const fact = factName(condition.fact);
    const operator = operatorLabel(condition.operator);
    const values = valuesText(condition, tiers);
    const window = condition.days === undefined ? null : windowText(condition.fact, condition.days);

    switch (condition.operator) {
        case 'within':
        case 'not_within':
            return { fact, operator, value: window, window: null };
        case 'never':
        case 'yes':
        case 'no':
        case 'unknown':
        case 'current_month':
            return { fact, operator, value: null, window: null };
        case 'granted':
        case 'not_granted':
            return { fact, operator, value: channelLabel(condition.value as Channel), window: null };
        case 'in':
            return { fact, operator, value: values.join(__(' or ')), window: null };
        case 'not_in':
            return { fact, operator, value: values.join(__(' or ')), window: null };
        case 'between':
            return { fact, operator, value: __(':from and :to', rangeText(condition, values)), window: window && __('over :window', { window }) };
        default:
            return { fact, operator, value: values[0] ?? '', window: window && __('over :window', { window }) };
    }
}

/**
 * A Segment's rules as one line (CDP prototype v1.1 `SEG.ruleText`): its lines joined with "and", a group's with "or",
 * every condition after the first in lower case: "Lifecycle Stage is Lapsing and visits is at least 3".
 */
export function ruleText(rules: SegmentRules, tiers: Record<string, string>): string {
    if (rules.all.length === 0) {
        return __('Every Member');
    }

    return rules.all.map((line, index) => ('any' in line ? `(${lineText(line, tiers, index > 0)})` : lineText(line, tiers, index > 0))).join(__(' and '));
}

/** One line of the rules in words: a condition, or a group's conditions joined with "or", after the first lowered. */
export function lineText(line: SegmentLine, tiers: Record<string, string>, lower = false): string {
    return 'any' in line ? line.any.map((condition, index) => conditionText(condition, tiers, lower || index > 0)).join(__(' or ')) : conditionText(line, tiers, lower);
}

/** A Member's own value of a condition's fact, as the preview gives it (`SegmentFacts::values()`). */
export type OutsideValue = boolean | number | string | string[] | null;

const DATE_FACTS: FactKey[] = ['last_visit', 'first_visit', 'joined', 'tier_reached'];

/** A Member's own value as words (CDP prototype v1.1 `builder.html` `theirs`): a date as days before the facts' date. */
function theirText(condition: SegmentCondition, value: OutsideValue, tiers: Record<string, string>, asOf: string | null): string {
    if (DATE_FACTS.includes(condition.fact)) {
        if (typeof value !== 'string') {
            return __('never');
        }

        const days = asOf === null ? null : Math.max(0, Math.round((Date.parse(asOf) - Date.parse(value)) / 86_400_000));

        return days === null ? formatDate(value) : days === 0 ? __('today') : days === 1 ? __('1 day ago') : __(':days days ago', { days: formatNumber(days) });
    }

    if (value === null) {
        return __('not known');
    }

    if (Array.isArray(value)) {
        return value.length === 0 ? __('none') : value.join(', ');
    }

    if (typeof value === 'boolean') {
        return condition.fact === 'consent' ? __(':given :channel', { given: operatorLabel(value ? 'granted' : 'not_granted'), channel: channelLabel(condition.value as Channel) }) : operatorLabel(value ? 'yes' : 'no');
    }

    if (typeof value === 'string') {
        return valueText(condition, value, tiers);
    }

    switch (condition.fact) {
        case 'visits':
            return value === 1 ? __('1 visit') : __(':value visits', { value: formatNumber(value) });
        case 'spend':
        case 'average_spend':
            return formatMoney(Math.round(value), 'MYR');
        case 'top_outlet_share':
            return __(':value%', { value: formatNumber(Math.round(value)) });
        case 'usual_gap_days': {
            const days = Math.round(value * 10) / 10;

            return days === 1 ? __('1 day') : __(':value days', { value: formatNumber(days) });
        }
        default:
            return valueText({ ...condition, operator: 'gte' }, value, tiers);
    }
}

/** What a condition asks for, without its fact (v1.1 `reqText`): "at least 3 over 90 days", "not Lapsing". */
function requiresText(condition: SegmentCondition, tiers: Record<string, string>): string {
    const tokens = conditionTokens(condition, tiers);

    switch (condition.operator) {
        case 'in':
            return tokens.value ?? '';
        case 'not_in':
            return __('not :values', { values: tokens.value ?? '' });
        case 'current_month':
            return __('this month');
        default:
            return [tokens.operator, tokens.value, tokens.window].filter((part) => part).join(' ');
    }
}

/**
 * Why a Member a search found is outside the Segment (CDP prototype v1.1 `builder.html` `notIn`): the condition that
 * keeps them out, with their own value of it. "Visits is 1 visit (rule requires at least 3 over 90 days)."
 */
export function outsideText(condition: SegmentCondition, value: OutsideValue, tiers: Record<string, string>, asOf: string | null): string {
    return __(':fact is :theirs (rule requires :rule).', { fact: factName(condition.fact), theirs: theirText(condition, value, tiers, asOf), rule: requiresText(condition, tiers) });
}
