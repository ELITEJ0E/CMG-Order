import type { FigureCard } from '@/analytics';
import { changeOf } from '@/change';
import { __, formatMoney, formatMoneyWhole, formatNumber, formatShare } from '@/i18n';
import { comparisonLine, periodSearch } from '@/periodScope';
import type { AnalyticsPeriod, CampaignFigure, CampaignMeasure, CampaignOverview } from '@/types/cdp';

/**
 * Campaign Performance's figure cards (CDP prototype v1.1 `cards-campaigns.js` `kpi`), its own and Home's Overall ROI
 * (`home.html` `campaigns.overall-roi`: one card, one definition). Each opens its figure's page over the same dates.
 */
export type CampaignCardKey = Extract<CampaignFigure, 'roi' | 'sales' | 'messaged' | 'rate'>;

/** What a card reads: the figures against the period before, and each one's running total. */
export type CampaignHeadline = Pick<CampaignOverview, 'now' | 'before' | 'spark'>;

const dash = '—';

/** Overall ROI as the prototype prints it: what each RM 1 of cost brought back after the cost, "RM 4.78". */
export function formatRoi(ratio: number | null): string {
    return ratio === null ? dash : formatMoney(Math.round(ratio * 100), 'MYR');
}

type Definition = { measure: CampaignMeasure; label: string; tooltip: string; show: (value: number) => string; rate?: boolean };

/** Call during render, like __(). */
function definitions(): Record<CampaignCardKey, Definition> {
    return {
        roi: {
            measure: 'overall-roi',
            label: __('Overall ROI'),
            tooltip: __('What came back for each unit of total cost, after taking the cost off. Total cost is messaging, voucher discounts and bonus points.'),
            show: formatRoi,
        },
        sales: {
            measure: 'attributable-sales',
            label: __('Attributable Sales'),
            tooltip: __('Order value, before any voucher discount, of members who ordered within 14 days of a message. Some would have ordered anyway.'),
            show: (sen) => formatMoneyWhole(sen, 'MYR'),
        },
        messaged: {
            measure: 'members-messaged',
            label: __('Members Messaged'),
            tooltip: __('Consented members messaged in the chosen dates, on any channel. Each campaign counts a member once, however many sends reached them.'),
            show: formatNumber,
        },
        rate: {
            measure: 'response-rate',
            label: __('Response Rate'),
            tooltip: __('Share of members sent the message who ordered within 14 days of it. Announcements and profile completions are left out.'),
            show: formatShare,
            rate: true,
        },
    };
}

/** Anything went out in the period: else every card shows a dash and no line. */
export function campaignsSent(headline: CampaignHeadline): boolean {
    return headline.now.sends > 0 || headline.now.messaged > 0;
}

/**
 * One card. With no change to show it stays blank under the figure, as v1.1 draws it; with outlets picked (Home), it
 * says the figure is the brand's, since a Campaign is not an outlet's.
 */
export function campaignCard(key: CampaignCardKey, headline: CampaignHeadline, period: AnalyticsPeriod, outlets?: string[] | null): FigureCard & { measure: CampaignMeasure } {
    const definition = definitions()[key];
    const sent = campaignsSent(headline);
    const value = sent ? (headline.now[key] as number | null) : null;
    const was = (headline.before?.[key] as number | null | undefined) ?? null;
    const brand = (words: string): string => (outlets ? __(':against, all outlets', { against: words }) : words);

    return {
        key,
        measure: definition.measure,
        label: definition.label,
        tooltip: definition.tooltip,
        value: value === null ? dash : definition.show(value),
        // A previous figure of nothing gives no change to show (`cards-campaigns.js` `can`).
        change: was === 0 ? null : changeOf(value, was, { better: 'higher', rate: definition.rate }),
        against: brand(comparisonLine(period)),
        note: outlets ? brand(__('in the chosen dates')) : undefined,
        spark: sent ? headline.spark[key] : undefined,
        href: `/campaigns/performance/${definition.measure}${periodSearch(period.query)}`,
    };
}
