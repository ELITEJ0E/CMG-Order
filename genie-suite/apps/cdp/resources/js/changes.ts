import { AUTOMATION_TRIGGERS, broadcastStatusLabel, messageChannelLabel, offerKindLabel, triggerLabel } from '@/campaigns';
import { contentButtonLabel, contentPlatformLabel } from '@/content';
import { __, formatDate, formatDateTime, formatDecimal, formatMoney, formatNumber } from '@/i18n';
import { channelsText, programmeSettingLabel, tierMoveDownLabel, tierPeriodLabel, tierReviewLabel } from '@/loyalty';
import { orderTypeLabel } from '@/members';
import type { SendChannel } from '@/messaging';
import { channelOrderText } from '@/messaging';
import { referralCheckLabel } from '@/referrals';
import { ruleText } from '@/segments';
import type { BroadcastStatus, ChangeArea, ChangeDetail, ChangeNames, ChangeRow, LoyaltyChannel, LoyaltyTier, MessageChannel, OfferKind, ProgrammeSetting, SegmentRules, VoucherKind, VoucherPromoWho, VoucherTimeWindow, VoucherUsesPeriod } from '@/types/cdp';
import { codePlaceLabel, daysText, LINE_KINDS, multiplierText, promoWhoLabel, usesPeriodLabel, VOUCHER_CODE_PLACES, voucherKindLabel, windowsText } from '@/vouchers';

/**
 * The Change Log's words (CDP hi-fi v1.0 `changelog.html`, HITL 64). The log keeps each field's value as the record
 * holds it (sen, codes, IDs, dates); here each action becomes the list's Change, and each field a label and its values,
 * before and after, for Change Details. A field or an action not listed here still reads, by its own name.
 */

/** The prototype's area chips: "Voucher", "Campaign", "Loyalty rules", "Points adjustment", "Import". */
export function changeAreaLabel(area: ChangeArea): string {
    return {
        vouchers: __('Voucher'),
        rewards: __('Points-to-voucher'),
        segments: __('Segment'),
        campaigns: __('Campaign'),
        messaging: __('Messaging'),
        loyalty: __('Loyalty rules'),
        points: __('Points adjustment'),
        imports: __('Import'),
        referrals: __('Referral rules'),
        content: __('Banners and Pop-ups'),
    }[area];
}

/** How a field's value reads. */
type Kind =
    | 'text'
    | 'number'
    /** A number with its decimals, e.g. 1.5 points for each RM1. */
    | 'decimal'
    | 'points'
    /** Points added (+) or taken away (−). */
    | 'signedPoints'
    /** Sen. */
    | 'money'
    /** Ringgit, as a decimal: a Campaign's Promotion Spend. */
    | 'ringgit'
    | 'percent'
    /** A multiplier in percent, 200 for ×2. */
    | 'multiplier'
    /** A Y-m-d day. */
    | 'date'
    /** A moment, ISO. */
    | 'moment'
    | 'dayCount'
    | 'months'
    /** Days of the week, 1 (Monday) to 7. */
    | 'weekdays'
    | 'bool'
    /** One of a set of codes, worded by `words`. */
    | 'code'
    /** A list of codes, each worded by `words`. */
    | 'codes'
    /** A list of IDs or of plain text, as it is. */
    | 'list'
    | 'voucher'
    | 'segment'
    /** Segments, by ID. */
    | 'segments'
    | 'smsTemplate'
    | 'whatsappTemplate'
    /** A Campaign's channels (ADR-046), in order; the midfi's codes (sms, push, push_or_sms) as they were worded. */
    | 'sendChannels'
    /** A message's blanks and what fills each (K2c). */
    | 'fills'
    /** A Reward's tiers, by code. */
    | 'tierCodes'
    /** The programme's tiers. */
    | 'programmeTiers'
    /** Where Members earn or spend points (HITL 37), by order channel. */
    | 'channels'
    /** A tier, by code. */
    | 'tierCode'
    /** What one side of a referral gets: a Voucher or points (D5). */
    | 'referralReward'
    /** The checks against self referrals (D5), by code. */
    | 'referralChecks'
    /** A Voucher's times in the day, `{starts_at, ends_at}` (v1.1's Add Time). */
    | 'times'
    | 'rules';

type Field = {
    label: () => string;
    kind: Kind;
    words?: Record<string, () => string>;
    /** What an empty value means, when not "nothing", e.g. a Reward's tiers: every Member. */
    none?: () => string;
    /** What 0 means, when not the number, e.g. a minimum first order of 0: no minimum. */
    zero?: () => string;
};

const ON_OFF = { true: () => __('On'), false: () => __('Off') };

const STATUS: Record<string, () => string> = {
    draft: () => __('Draft'),
    active: () => __('Active'),
    paused: () => __('Paused'),
    running: () => __('Running'),
    ended: () => __('Ended'),
    archived: () => __('Archived'),
    waiting: () => __('Waiting for Meta'),
    approved: () => __('Approved'),
    rejected: () => __('Rejected'),
    done: () => __('Done'),
    refused: () => __('Refused'),
    failed: () => __('Failed'),
    ...Object.fromEntries((['scheduled', 'sending', 'sent', 'cancelled'] as BroadcastStatus[]).map((status) => [status, () => broadcastStatusLabel(status)])),
};

const label = (text: () => string, kind: Kind, extra: Partial<Field> = {}): Field => ({ label: text, kind, ...extra });

/** A banner's and a pop-up's fields (D6), as the editor names them. */
const CONTENT: Record<string, Field> = {
    message: label(() => __('Message'), 'text'),
    platforms: label(() => __('Where it shows'), 'codes', { words: { app: () => contentPlatformLabel('app'), mini: () => contentPlatformLabel('mini') } }),
    colour: label(() => __('Background color'), 'text'),
    image_name: label(() => __('Background image'), 'text', { none: () => __('None') }),
    button: label(() => __('Button opens'), 'code', {
        words: Object.fromEntries((['menu', 'membership', 'app_download', 'voucher'] as const).map((one) => [one, () => contentButtonLabel(one)])),
    }),
    voucher_id: label(() => __('Voucher to link'), 'voucher', { none: () => __('None') }),
    shown: label(() => __('Visibility'), 'bool', { words: { true: () => __('Showing'), false: () => __('Hidden') } }),
    shown_instead: label(() => __('Shown instead'), 'text'),
    position: label(() => __('Place'), 'number'),
};

const loyalty = (setting: ProgrammeSetting, kind: Kind, extra: Partial<Field> = {}): Field => label(() => programmeSettingLabel(setting), kind, extra);

/** Each Campaign's and Automation's offer and message, as both read them. */
const OFFER_AND_MESSAGE: Record<string, Field> = {
    offer: label(() => __('Offer'), 'code', { words: { voucher: () => offerKindLabel('voucher' as OfferKind), profile: () => offerKindLabel('profile' as OfferKind) }, none: () => __('No offer') }),
    voucher_id: label(() => __('Voucher'), 'voucher'),
    offer_points: label(() => __('Points for a complete profile'), 'points'),
    offer_days: label(() => __('Days to complete it'), 'dayCount'),
    channel: label(() => __('Message'), 'sendChannels', { words: Object.fromEntries((['sms', 'push', 'push_or_sms'] as MessageChannel[]).map((one) => [one, () => messageChannelLabel(one)])), none: () => messageChannelLabel(null) }),
    sms_template_id: label(() => __('SMS template'), 'smsTemplate'),
    body: label(() => __('SMS'), 'text'),
    push_title: label(() => __('Push title'), 'text'),
    push_body: label(() => __('Push message'), 'text'),
    whatsapp_template_id: label(() => __('WhatsApp template'), 'whatsappTemplate', { none: () => __('None') }),
    fills: label(() => __('Fields filled with'), 'fills', { none: () => __('None') }),
    no_app_body: label(() => __('SMS without the app'), 'text', { none: () => __('None') }),
    leave_out_recent: label(() => __('Leave out Members messaged in 14 days'), 'bool', { words: { true: () => __('Yes'), false: () => __('No') } }),
    follow_up: label(() => __('Follow Up'), 'bool', { words: { true: () => __('Yes'), false: () => __('No') } }),
};

/** Fields by `<record>.<field>` (the action's first part), then by the field alone where it reads the same everywhere. */
const FIELDS: Record<string, Field> = {
    'campaign.promotion_spend': label(() => __('Promotion Spend'), 'ringgit', { none: () => __('None') }),
    name: label(() => __('Name'), 'text'),
    description: label(() => __('Description'), 'text'),
    status: label(() => __('Status'), 'code', { words: STATUS }),
    reason: label(() => __('Reason'), 'text'),
    note: label(() => __('Note'), 'text'),
    copy_of: label(() => __('Copied from'), 'text'),

    // Vouchers.
    'voucher.distribution': label(() => __('Distribution'), 'code', { words: { catalogue: () => __('Save to catalogue'), wallet: () => __('Direct to wallet'), promo_code: () => __('Promo code') } }),
    // Promo Code (ADR-050), and Add Codes' batch: where it is shared, how many codes and their prefix.
    'voucher.promo_kind': label(() => __('Promo code kind'), 'code', { words: { shared: () => __('Shared code'), unique: () => __('Unique codes') } }),
    'voucher.promo_code': label(() => __('Promo code'), 'text'),
    'voucher.promo_count': label(() => __('Codes'), 'number'),
    'voucher.promo_prefix': label(() => __('Prefix'), 'text', { none: () => __('None') }),
    'voucher.promo_suffix': label(() => __('Suffix'), 'text', { none: () => __('None') }),
    'voucher.promo_who': label(() => __('Who can collect'), 'code', { words: Object.fromEntries((['any', 'new', 'existing'] as VoucherPromoWho[]).map((who) => [who, () => promoWhoLabel(who)])) }),
    'voucher.place': label(() => __('Shared on'), 'code', { words: Object.fromEntries(VOUCHER_CODE_PLACES.map((place) => [place, () => codePlaceLabel(place)])) }),
    'voucher.codes': label(() => __('Codes'), 'number'),
    'voucher.prefix': label(() => __('Prefix'), 'text', { none: () => __('None') }),
    'voucher.kind': label(() => __('Kind'), 'code', {
        words: Object.fromEntries((['discount', 'cash', 'bonus_points', ...LINE_KINDS] as VoucherKind[]).map((kind) => [kind, () => voucherKindLabel(kind)])),
    }),
    // A line-level deal (V13): its items, Buy X Get Y's item got, quantities and percent off, and a price.
    'voucher.deal_item_ids': label(() => __('Deal items'), 'list', { none: () => __('None') }),
    'voucher.get_item_id': label(() => __('Item they get'), 'text', { none: () => __('None') }),
    'voucher.buy_qty': label(() => __('Buy quantity'), 'number', { none: () => __('None') }),
    'voucher.get_qty': label(() => __('Get quantity'), 'number', { none: () => __('None') }),
    'voucher.get_percent': label(() => __('Discount on the items they get'), 'percent', { none: () => __('Free') }),
    'voucher.deal_price': label(() => __('Deal price'), 'money', { none: () => __('None') }),
    'voucher.discount_type': label(() => __('Discount'), 'code', { words: { amount: () => __('Amount off'), percent: () => __('Percentage') } }),
    'voucher.amount': label(() => __('Amount'), 'money'),
    'voucher.percent': label(() => __('Percentage off'), 'percent'),
    'voucher.max_discount': label(() => __('Most off'), 'money', { none: () => __('No limit') }),
    'voucher.points_multiplier': label(() => __('Points multiplier'), 'multiplier'),
    'voucher.min_spend': label(() => __('Minimum spend'), 'money', { none: () => __('None') }),
    'voucher.valid_from': label(() => __('Valid from'), 'date'),
    'voucher.valid_until': label(() => __('Valid until'), 'date', { none: () => __('No end') }),
    'voucher.outlet_ids': label(() => __('Outlets'), 'list', { none: () => __('Every outlet') }),
    'voucher.menu_item_ids': label(() => __('Menu items'), 'list', { none: () => __('The whole bill') }),
    'voucher.order_types': label(() => __('Order types'), 'codes', { none: () => __('Every order type') }),
    'voucher.days': label(() => __('Days'), 'weekdays', { none: () => __('Every day') }),
    'voucher.times': label(() => __('Times'), 'times', { none: () => __('All day') }),
    'voucher.not_on_public_holidays': label(() => __('Public holidays'), 'bool', { words: { true: () => __('Not on public holidays'), false: () => __('Public holidays too') } }),
    // Before V4's times in the day, kept so older entries still read.
    'voucher.starts_at': label(() => __('From'), 'text', { none: () => __('Opening') }),
    'voucher.ends_at': label(() => __('Until'), 'text', { none: () => __('Closing') }),
    'voucher.validity': label(() => __('Each copy lasts'), 'code', {
        words: { fixed: () => __('Until the Voucher ends'), days: () => __('Days from issue'), month_end: () => __('To the end of the birthday month, or the month issued'), until_paused: () => __('Until paused') },
    }),
    'voucher.validity_days': label(() => __('Days from issue'), 'dayCount'),
    'voucher.cap_total': label(() => __('Copies in all'), 'number', { none: () => __('No limit') }),
    'voucher.cap_per_member': label(() => __('Copies per Member'), 'number', { none: () => __('No limit') }),
    'voucher.daily_cap_per_outlet': label(() => __('Daily cap per outlet'), 'number', { none: () => __('No limit') }),
    'voucher.uses_per_member': label(() => __('Uses per member'), 'number', { none: () => __('Unlimited') }),
    'voucher.uses_period': label(() => __('Uses counted'), 'code', { words: Object.fromEntries((['total', 'day', 'week', 'month'] as VoucherUsesPeriod[]).map((period) => [period, () => usesPeriodLabel(period)])) }),
    'voucher.stackable': label(() => __('Stackable'), 'bool', { words: { true: () => __('Stackable'), false: () => __('Not stackable') } }),
    'voucher.accounts': label(() => __('Test Members'), 'number'),
    'voucher.who_can_use': label(() => __('Who can use it'), 'code', { words: { all: () => __('All members'), tiers: () => __('Tiers'), segments: () => __('Segments') } }),
    'voucher.tier_codes': label(() => __('Tiers'), 'tierCodes', { none: () => __('None') }),
    'voucher.segment_ids': label(() => __('Segments'), 'segments', { none: () => __('None') }),
    'voucher_settings.with_promotions': label(() => __('With other promotions'), 'bool', { words: ON_OFF }),
    'voucher_settings.points_on_cash_vouchers': label(() => __('Points on cash vouchers'), 'bool', { words: ON_OFF }),
    'voucher_settings.alert_emails': label(() => __('Alert emails'), 'list', { none: () => __('None') }),

    // Points-to-voucher.
    'reward.voucher_id': label(() => __('Voucher'), 'voucher'),
    'reward.points': label(() => __('Points'), 'points'),
    'reward.active': label(() => __('On sale'), 'bool', { words: { true: () => __('On sale'), false: () => __('Off sale') } }),
    'reward.tiers': label(() => __('Tiers'), 'tierCodes', { none: () => __('Every Member') }),
    'reward.redemptions_per_member': label(() => __('Per Member'), 'number', { none: () => __('No limit') }),
    'reward.redeem_until': label(() => __('Redeem until'), 'date', { none: () => __('The Voucher\'s last day') }),

    // Segments.
    'segment.rules': label(() => __('Rules'), 'rules'),
    'segment.version': label(() => __('Version'), 'number'),

    // Campaigns, their Broadcasts, and Automations.
    ...Object.fromEntries(Object.entries(OFFER_AND_MESSAGE).flatMap(([field, spec]) => [`campaign.${field}`, `broadcast.${field}`, `automation.${field}`].map((key) => [key, spec]))),
    'broadcast.segment_id': label(() => __('Audience'), 'segment'),
    'broadcast.send_at': label(() => __('Sends at'), 'moment', { none: () => __('Now') }),
    'automation.trigger': label(() => __('Trigger'), 'code', {
        words: {
            ...Object.fromEntries(AUTOMATION_TRIGGERS.map((trigger) => [trigger, () => triggerLabel(trigger)])),
            // The midfi triggers, on rows logged before K8a.
            joined: () => __('Joins'),
            first_visit: () => __('First visit'),
            birthday_month: () => __('Birthday month'),
        },
    }),
    // The builder's automation mode (K8b).
    'automation.timing': label(() => __('When it sends'), 'code', {
        words: {
            right_away: () => __('Right away'),
            days_after: () => __('Days after'),
            days_before: () => __('Days before'),
            on_the_day: () => __('On the day'),
            month_start: () => __('1st of the month'),
            within: () => __('Within a share of the next tier'),
        },
    }),
    'automation.timing_value': label(() => __('Days or %'), 'number', { none: () => __('None') }),
    'automation.send_at': label(() => __('Send at'), 'text', { none: () => __('The trigger\'s time') }),
    'automation.outlets': label(() => __('Preferred Outlet'), 'list', { none: () => __('All Outlets') }),
    // Logged by the midfi form before K8a; an Automation's once rule is its trigger's now.
    'automation.cap_days': label(() => __('At most once in'), 'dayCount'),
    'results_settings.food_cost_percent': label(() => __('Food cost'), 'percent'),

    // Messaging.
    'messaging_settings.quiet_from': label(() => __('Quiet hours from'), 'text'),
    'messaging_settings.quiet_until': label(() => __('Quiet hours until'), 'text'),
    'messaging_settings.cap_messages': label(() => __('Messages at most'), 'number'),
    'messaging_settings.cap_days': label(() => __('In any'), 'dayCount'),
    'messaging_settings.channel_order': label(() => __('Channel order'), 'sendChannels'),
    'test_account.test_account': label(() => __('Test account'), 'bool', { words: { true: () => __('Yes'), false: () => __('No') } }),
    'test_phone.test_phone': label(() => __('Test phone'), 'bool', { words: { true: () => __('Yes'), false: () => __('No') } }),
    'test_phone.preselected': label(() => __('Preselected in Send Test'), 'bool', { words: { true: () => __('Yes'), false: () => __('No') } }),
    'sms_template.body': label(() => __('Text'), 'text'),
    'whatsapp_template.language': label(() => __('Language'), 'code', {
        words: { en: () => __('English'), ms: () => __('Bahasa Melayu'), zh_CN: () => __('Chinese (Simplified)') },
    }),
    'whatsapp_template.category': label(() => __('Category'), 'code', { words: { marketing: () => __('Marketing'), utility: () => __('Utility') } }),
    'whatsapp_template.header_type': label(() => __('Header'), 'code', { words: { none: () => __('None'), text: () => __('Text'), image: () => __('Image') } }),
    'whatsapp_template.header_text': label(() => __('Header text'), 'text', { none: () => __('None') }),
    'whatsapp_template.header_image': label(() => __('Header image'), 'text', { none: () => __('None') }),
    'whatsapp_template.body': label(() => __('Message'), 'text'),
    'whatsapp_template.footer': label(() => __('Footer'), 'text', { none: () => __('None') }),
    'whatsapp_template.buttons': label(() => __('Buttons'), 'list', { none: () => __('None') }),

    // Loyalty rules: the settings as Loyalty Rules names them.
    'loyalty.enabled': label(() => __('Loyalty programme'), 'bool', { words: ON_OFF }),
    'loyalty.points_to_cash': loyalty('points_to_cash', 'bool', { words: ON_OFF }),
    'loyalty.points_per_ringgit': loyalty('points_per_ringgit', 'decimal'),
    'loyalty.tiers': loyalty('tiers', 'programmeTiers'),
    'loyalty.tier_period': loyalty('tier_period', 'code', { words: { rolling_12: () => tierPeriodLabel('rolling_12'), calendar_year: () => tierPeriodLabel('calendar_year') } }),
    'loyalty.tier_review': loyalty('tier_review', 'code', { words: { monthly: () => tierReviewLabel('monthly'), quarterly: () => tierReviewLabel('quarterly'), yearly: () => tierReviewLabel('yearly') } }),
    'loyalty.tier_move_down': loyalty('tier_move_down', 'code', { words: { one_tier: () => tierMoveDownLabel('one_tier'), qualified: () => tierMoveDownLabel('qualified') } }),
    'loyalty.points_name_one': loyalty('points_name_one', 'text'),
    'loyalty.points_name_many': loyalty('points_name_many', 'text'),
    'loyalty.expiry_months': loyalty('expiry_months', 'months', { none: () => __('Never') }),
    'loyalty.redemption_points': loyalty('redemption_points', 'points'),
    'loyalty.redemption_unit': loyalty('redemption_unit', 'money'),
    'loyalty.minimum_units': loyalty('minimum_units', 'number'),
    'loyalty.earn_on': loyalty('earn_on', 'bool', { words: ON_OFF }),
    'loyalty.earn_channels': loyalty('earn_channels', 'channels', { none: () => __('Nowhere') }),
    'loyalty.spend_max_share': loyalty('spend_max_share', 'percent'),
    'loyalty.spend_channels': loyalty('spend_channels', 'channels', { none: () => __('Nowhere') }),
    'loyalty.points_to_voucher': loyalty('points_to_voucher', 'bool', { words: ON_OFF }),
    'loyalty.starts_on': label(() => __('Starts on'), 'date', { none: () => __('Never') }),

    // Points adjustments.
    'points.points': label(() => __('Points'), 'signedPoints'),
    'points.balance': label(() => __('Balance'), 'points'),

    // Import Members (HITL 60).
    'import.file': label(() => __('File'), 'text'),
    'import.result': label(() => __('Result'), 'code', { words: STATUS }),
    'import.rows': label(() => __('Rows'), 'number'),
    'import.imported': label(() => __('Imported'), 'number'),
    'import.held_back': label(() => __('Held back'), 'number'),
    'import.points': label(() => __('Points credited'), 'points'),
    'import.expected_points': label(() => __('Points in the file'), 'points'),

    // Banners and Pop-ups (D6).
    ...Object.fromEntries(Object.entries(CONTENT).flatMap(([field, one]) => [[`banner.${field}`, one], [`popup.${field}`, one]])),

    // Referral rules (D5), as Referral Rules names them.
    'referrals.enabled': label(() => __('Referral programme'), 'bool', { words: ON_OFF }),
    'referrals.min_tier': label(() => __('Who can refer'), 'tierCode', { none: () => __('Any Mobile App member') }),
    'referrals.min_order': label(() => __('Minimum first order'), 'money', { zero: () => __('No minimum') }),
    'referrals.within_days': label(() => __('Within days of joining'), 'dayCount', { none: () => __('Unlimited') }),
    'referrals.referrer_reward': label(() => __('Referrer reward'), 'referralReward', { none: () => __('No reward') }),
    'referrals.member_reward': label(() => __('New member reward'), 'referralReward', { none: () => __('No reward') }),
    'referrals.yearly_cap': label(() => __('Successful referrals per member, per year'), 'number'),
    'referrals.checks': label(() => __('Block duplicate referrals with'), 'referralChecks', { none: () => __('None') }),
};

/** Fields a row carries to say which record, not what changed: a Broadcast's ID, on its Campaign's row. */
const NOT_CHANGES = new Set(['broadcast']);

/**
 * Actions that make a record (a Broadcast is made when it is scheduled or sent): the values before them are nothing,
 * not what an empty value means.
 */
const MAKES = new Set(['create', 'duplicate', 'copy', 'schedule', 'send']);

function recordOf(action: string): string {
    return action.split('.')[0];
}

function verbOf(action: string): string {
    return action.split('.').slice(1).join('.');
}

function fieldOf(action: string, field: string): Field {
    return FIELDS[`${recordOf(action)}.${field}`] ?? FIELDS[field] ?? label(() => sentence(field), 'text');
}

/** `held_back` → "Held back". */
function sentence(code: string): string {
    const words = code.replace(/[_.]/g, ' ').trim();

    return words.charAt(0).toUpperCase() + words.slice(1);
}

const dash = '—';

function empty(value: unknown): boolean {
    return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
}

function named(names: Record<string, string>, id: unknown, missing: string): string {
    return names[String(id)] ?? __(':kind :id', { kind: missing, id: String(id) });
}

function word(value: unknown, field: Field, names: ChangeNames, made = false): string {
    if (empty(value)) {
        return made ? dash : (field.none?.() ?? dash);
    }

    const number = Number(value);
    const numeric = typeof value !== 'boolean' && value !== '' && Number.isFinite(number);

    if (numeric && number === 0 && field.zero) {
        return field.zero();
    }

    switch (field.kind) {
        case 'number':
            return numeric ? formatNumber(number) : String(value);
        case 'decimal':
            return numeric ? formatDecimal(number, Number.isInteger(number) ? 0 : 2) : String(value);
        case 'points':
            return numeric ? __(':points points', { points: formatNumber(number) }) : String(value);
        case 'signedPoints':
            return numeric ? __(':points points', { points: `${number > 0 ? '+' : '−'}${formatNumber(Math.abs(number))}` }) : String(value);
        case 'money':
            return numeric ? formatMoney(number, 'MYR') : String(value);
        case 'ringgit':
            return numeric ? formatMoney(Math.round(number * 100), 'MYR') : String(value);
        case 'percent':
            return numeric ? `${formatDecimal(number, Number.isInteger(number) ? 0 : 2)}%` : String(value);
        case 'multiplier':
            return numeric ? multiplierText(number) : String(value);
        case 'dayCount':
            return numeric ? (number === 1 ? __('1 day') : __(':days days', { days: formatNumber(number) })) : String(value);
        case 'months':
            return numeric ? __(':months months', { months: formatNumber(number) }) : String(value);
        case 'date':
            return formatDate(String(value).slice(0, 10));
        case 'moment':
            return formatDateTime(String(value));
        case 'weekdays':
            return Array.isArray(value) ? daysText(value.map(Number)) : String(value);
        case 'times':
            return Array.isArray(value) ? windowsText(value as VoucherTimeWindow[]) : String(value);
        case 'bool':
            return field.words?.[String(value === true || value === 1 || value === 'true')]?.() ?? String(value);
        case 'code':
            return field.words?.[String(value)]?.() ?? sentence(String(value));
        case 'codes':
            return Array.isArray(value) ? value.map((one) => field.words?.[String(one)]?.() ?? orderTypeLabel(String(one))).join(', ') : String(value);
        case 'list':
            return Array.isArray(value) ? value.map(String).join(', ') : String(value);
        case 'channels':
            return Array.isArray(value) ? channelsText(value.map((one) => String(one) as LoyaltyChannel)) : String(value);
        case 'voucher':
            return named(names.vouchers, value, __('Voucher'));
        case 'segment':
            return named(names.segments, value, __('Segment'));
        case 'segments':
            return Array.isArray(value) ? value.map((id) => named(names.segments, id, __('Segment'))).join(', ') : String(value);
        case 'smsTemplate':
            return named(names.smsTemplates, value, __('SMS template'));
        case 'whatsappTemplate':
            return named(names.whatsappTemplates ?? {}, value, __('WhatsApp template'));
        case 'sendChannels': {
            const words = field.words?.[String(value)];

            if (words) {
                return words();
            }

            // A set, logged as `whatsapp,sms`, or a list.
            const channels = Array.isArray(value) ? value.map(String) : String(value).split(',');

            return channelOrderText(channels.filter((one): one is SendChannel => ['whatsapp', 'sms', 'push'].includes(one)));
        }
        case 'fills':
            return typeof value === 'object' && value !== null
                ? Object.entries(value as Record<string, { source?: string; fallback?: string | null; text?: string | null }>)
                      .map(([blank, fill]) => `{{${blank}}}: ${fill.text ?? fill.source ?? ''}${fill.fallback ? ` (${fill.fallback})` : ''}`)
                      .join(', ')
                : String(value);
        case 'tierCodes':
            return Array.isArray(value) ? value.map((code) => names.tiers[String(code)] ?? String(code)).join(', ') : String(value);
        case 'programmeTiers':
            return Array.isArray(value)
                ? value
                      // Logged before HITL 35, a tier started at an amount spent; since, at qualifying points. Since HITL
                      // 40 a tier may give Vouchers, named as they are now, and have a perk.
                      .map((tier: Partial<LoyaltyTier> & { name: string; multiplier_bp: number; from_collected?: number }) =>
                          __(':tier from :amount (:terms)', {
                              tier: tier.name,
                              amount: tier.from_points !== undefined ? __(':points points', { points: formatNumber(tier.from_points) }) : formatMoney(tier.from_collected ?? 0, 'MYR'),
                              terms: [
                                  __(':times× earn', { times: formatDecimal(tier.multiplier_bp / 10000, 2).replace(/\.?0+$/, '') }),
                                  tier.reward_up ? __('on reaching it: :voucher', { voucher: named(names.vouchers, tier.reward_up, __('Voucher')) }) : null,
                                  tier.reward_birthday ? __('in the birthday month: :voucher', { voucher: named(names.vouchers, tier.reward_birthday, __('Voucher')) }) : null,
                                  tier.reward_monthly ? __('each month: :voucher', { voucher: named(names.vouchers, tier.reward_monthly, __('Voucher')) }) : null,
                                  tier.perk ? __('perk: “:perk”', { perk: tier.perk }) : null,
                              ]
                                  .filter(Boolean)
                                  .join('; '),
                          }),
                      )
                      .join(', ')
                : String(value);
        case 'tierCode':
            return names.tiers[String(value)] ?? String(value);
        case 'referralReward': {
            const reward = value as { kind?: string; voucher_id?: number | null; points?: number | null };

            return reward.kind === 'points' ? __(':points points', { points: formatNumber(Number(reward.points ?? 0)) }) : named(names.vouchers, reward.voucher_id, __('Voucher'));
        }
        case 'referralChecks':
            return Array.isArray(value) ? value.map((check) => referralCheckLabel(String(check))).join(', ') : String(value);
        case 'rules':
            return typeof value === 'object' && value !== null && 'all' in value ? ruleText(value as SegmentRules, names.tiers) : String(value);
        default:
            return typeof value === 'object' ? JSON.stringify(value) : String(value);
    }
}

/** Change Details' rows: each field the change set, worded, before and after. */
export function changeFields(row: ChangeRow, names: ChangeNames): { field: string; label: string; before: string; after: string }[] {
    const made = MAKES.has(verbOf(row.action));

    return row.details
        .filter((detail) => !NOT_CHANGES.has(detail.field))
        .map((detail: ChangeDetail) => {
            const field = fieldOf(row.action, detail.field);

            return { field: detail.field, label: field.label(), before: word(detail.before, field, names, made), after: word(detail.after, field, names) };
        });
}

function after(row: ChangeRow, field: string): unknown {
    return row.details.find((detail) => detail.field === field)?.after;
}

/** Values longer than this say only which field changed in the list; Change Details has them whole. */
const INLINE = 40;

/** One field's change, as the prototype's "Weekly limit 3 messages (was 4)", or "Tiers changed" when its values are long. */
function fieldChange(row: ChangeRow, detail: ChangeDetail, names: ChangeNames): string {
    const field = fieldOf(row.action, detail.field);
    const now = word(detail.after, field, names);
    const was = word(detail.before, field, names);

    if (now.length > INLINE || was.length > INLINE) {
        return __(':field changed', { field: field.label() });
    }

    // Something set for the first time says only what it is now.
    return empty(detail.before) && (MAKES.has(verbOf(row.action)) || !field.none) ? __(':field :after', { field: field.label(), after: now }) : __(':field :after (was :before)', { field: field.label(), after: now, before: was });
}

/** A Tenant's settings have no name of their own: the page they are on. */
function subjectName(row: ChangeRow): string {
    const name = row.subject?.name;

    if (name) {
        return name;
    }

    switch (row.subject?.type) {
        case 'voucher_settings':
            return __('Voucher Settings');
        case 'messaging_settings':
            return __('Messaging Rules');
        case 'results_settings':
            return __('Results settings');
        case 'loyalty_programme':
            return __('Loyalty Rules');
        case 'referral_rules':
            return __('Referral Rules');
        default:
            return row.subject?.id ?? '';
    }
}

const count = (row: ChangeRow, field: string): string => formatNumber(Number(after(row, field) ?? 0));

/** What was done, by action, given the record's name. */
const ACTIONS: Record<string, (name: string, row: ChangeRow, names: ChangeNames) => string> = {
    'voucher.copy': (name, row) => __('Copied :source as :name', { source: String(after(row, 'copy_of') ?? ''), name }),
    'segment.duplicate': (name, row) => __('Duplicated :source as :name', { source: String(after(row, 'copy_of') ?? ''), name }),
    'voucher.codes_add': (name, row, names) => __('Added :count codes to :name (:place)', { count: count(row, 'codes'), name, place: word(after(row, 'place'), FIELDS['voucher.place'], names) }),
    'voucher.test': (name, row) =>
        Number(after(row, 'accounts')) === 1 ? __('Sent :name to 1 test Member', { name }) : __('Sent :name to :count test Members', { name, count: count(row, 'accounts') }),
    'broadcast.schedule': (name, row, names) => __('Scheduled a Broadcast in :name for :when', { name, when: word(after(row, 'send_at'), FIELDS['broadcast.send_at'], names) }),
    'broadcast.send': (name) => __('Sent a Broadcast in :name', { name }),
    'broadcast.update': (name) => __('Edited a scheduled Broadcast in :name', { name }),
    'broadcast.cancel': (name) => __('Cancelled a Broadcast in :name', { name }),
    'campaign.cancel': (name) => __('Cancelled the send of :name, a draft again', { name }),
    'campaign.delete': (name) => __('Deleted the draft :name', { name }),
    'voucher.delete': (name) => __('Deleted the draft Voucher :name', { name }),
    'campaign.follow_up': (name) => __('Followed up :name', { name }),
    'whatsapp_template.submit': (name) => __('Submitted :name to Meta for review', { name }),
    'test_account.add': (name) => __('Made :name a test account', { name }),
    'test_account.remove': (name) => __('Removed :name as a test account', { name }),
    'test_phone.add': (name) => __('Added :name as a test phone', { name }),
    'test_phone.remove': (name) => __('Removed the test phone :name', { name }),
    'test_phone.preselect': (name, row) =>
        after(row, 'preselected') === true ? __('Preselected :name in Send Test', { name }) : __('Stopped preselecting :name in Send Test', { name }),
    'points.adjust': (name, row, names) => __(':points to :member', { points: word(after(row, 'points'), FIELDS['points.points'], names), member: name }),
    'import.profiles': (name, row) => __('Imported :count members from :file (:held rows held)', { count: count(row, 'imported'), file: name, held: count(row, 'held_back') }),
    'import.balances': (name, row) => __('Imported opening balances for :count members from :file', { count: count(row, 'imported'), file: name }),
    // Banners and Pop-ups (D6), as the prototype's "Banner New: 3 Pieces Chicken meal hidden".
    'banner.create': (name) => __('Banner :name added', { name }),
    'popup.create': (name) => __('Pop-up :name added', { name }),
    'banner.show': (name) => __('Banner :name shown', { name }),
    'popup.show': (name) => __('Pop-up :name shown', { name }),
    'banner.hide': (name) => __('Banner :name hidden', { name }),
    'popup.hide': (name, row) => (after(row, 'shown_instead') ? __('Pop-up :name hidden, as :other shows instead', { name, other: String(after(row, 'shown_instead')) }) : __('Pop-up :name hidden', { name })),
    'banner.move': (name, row) => __('Banner :name moved to place :place', { name, place: count(row, 'position') }),
    'banner.delete': (name) => __('Banner :name deleted', { name }),
    'popup.delete': (name) => __('Pop-up :name deleted', { name }),
    'loyalty.cancel': (name, row) => __('Cancelled the change to :name that was to start on :day', { name, day: formatDate(String(row.details.find((detail) => detail.field === 'starts_on')?.before ?? '').slice(0, 10)) }),
};

/** What was done, by its verb, when the action has no words of its own. */
const VERBS: Record<string, (name: string) => string> = {
    create: (name) => __('Created :name', { name }),
    activate: (name) => __('Activated :name', { name }),
    pause: (name) => __('Paused :name', { name }),
    resume: (name) => __('Resumed :name', { name }),
    end: (name) => __('Ended :name', { name }),
    archive: (name) => __('Archived :name', { name }),
    restore: (name) => __('Restored :name', { name }),
};

/**
 * The list's Change: the action's own words; or its verb's, "Paused Tea-Time 50% Off"; or, for an edit, what changed:
 * one field, its value and what it was, as the prototype's "Weekly limit 3 messages (was 4)", more, how many.
 */
export function changeSummary(row: ChangeRow, names: ChangeNames): string {
    const name = subjectName(row);
    const own = ACTIONS[row.action] ?? VERBS[verbOf(row.action)];

    if (own) {
        return own(name, row, names);
    }

    const changes = row.details.filter((detail) => !NOT_CHANGES.has(detail.field));

    if (changes.length === 1) {
        return __(':name: :change', { name, change: fieldChange(row, changes[0], names) });
    }

    return changes.length === 0 ? __('Saved :name', { name }) : __('Edited :name (:count changes)', { name, count: formatNumber(changes.length) });
}
