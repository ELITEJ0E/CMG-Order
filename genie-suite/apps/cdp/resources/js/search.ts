import { IconChartPie, IconReceipt, IconRefresh, IconSpeakerphone, IconTicket } from '@tabler/icons-vue';
import type { Component } from 'vue';
import { campaignStatusLabel } from '@/campaignPage';
import type { CampaignStatus } from '@/campaignPage';
import { triggerLabel } from '@/campaigns';
import type { RailGroup } from '@/components/shell/rail';
import { __, formatDate, formatMoney, formatNumber } from '@/i18n';
import { formatPhone } from '@/members';
import { rememberedLink } from '@/periodScope';
import { familyLabel, stageLabel } from '@/segments';
import type { AutomationTrigger, LifecycleStage, SegmentFamily, VoucherKind, VoucherStatus } from '@/types/cdp';
import { voucherKindLabel, voucherStatusLabel } from '@/vouchers';

/**
 * The top bar's search (prototype v1.1 `searchResults`): the server finds the records (`GET /search`, App\Home\Search),
 * the menu's own pages are found here, and this composes each row's words with the app's labels and formatters.
 */

/** The shortest words the server searches for; a page is found from one letter. */
export const SEARCH_MIN_LENGTH = 2;

export type SearchGroupFound =
    | { group: 'members'; total: number; items: { id: string; name: string | null; phone: string | null; tier: string | null; stage: string }[] }
    | {
          group: 'orders';
          total: number;
          items: { id: number; order: string; date: string; outlet: string | null; total: number; currency: string; member: string | null }[];
      }
    | { group: 'segments'; total: number; items: { id: number; name: string; family: SegmentFamily | 'custom'; archived: boolean }[] }
    | { group: 'vouchers'; total: number; items: { id: number; name: string; kind: VoucherKind; status: VoucherStatus }[] }
    | { group: 'campaigns'; total: number; items: { id: number; name: string; status: CampaignStatus }[] }
    | { group: 'automations'; total: number; items: { id: number; name: string; trigger: AutomationTrigger }[] };

export type SearchGroupKey = SearchGroupFound['group'] | 'pages';

/** A row's mark: a record's tile, a Member's initials on a neutral circle, or a page's own menu icon. */
export type SearchMark = { tile: string; icon: Component } | { initials: string } | { icon: Component };

export type SearchItem = { key: string; href: string; title: string; sub: string; mark: SearchMark };

export type SearchGroup = { key: SearchGroupKey; name: string; total: number; items: SearchItem[] };

/** A page the menu offers: its name, and the menu group it sits in. */
export type SearchPage = { label: string; where: string; href: string; icon: Component };

/**
 * The menu's pages, each under its group's name, then the pages under each that are not in the menu, under that page's
 * name (the prototype's `SUBPAGES`); a page that is its own group is a Page.
 */
export function searchPages(groups: RailGroup[]): SearchPage[] {
    return groups.flatMap((group) =>
        'pages' in group && group.pages
            ? group.pages.flatMap((page) => [
                  { label: page.label, where: group.label, href: page.href, icon: group.icon },
                  ...(page.subpages ?? []).map((sub) => ({ label: sub.label, where: page.label, href: sub.href, icon: group.icon })),
              ])
            : 'href' in group && group.href
              ? [{ label: group.label, where: __('Page'), href: group.href, icon: group.icon }]
              : [],
    );
}

const LIMIT = 5;

function initials(name: string | null, phone: string | null): string {
    const words = (name ?? '').trim().split(/\s+/).filter(Boolean);

    return words.length > 0
        ? words
              .slice(0, 2)
              .map((word) => word.charAt(0))
              .join('')
              .toUpperCase()
        : (phone ?? '').replace(/\D/g, '').slice(-2);
}

function joined(parts: (string | null | undefined)[]): string {
    return parts.filter((part): part is string => typeof part === 'string' && part !== '').join(', ');
}

const STAGES: LifecycleStage[] = ['never_visited', 'active', 'lapsing', 'at_risk', 'dormant'];

/** The server's groups as rows. Call during render, like __(). */
function recordGroup(found: SearchGroupFound): SearchGroup {
    switch (found.group) {
        case 'members':
            return {
                key: 'members',
                name: __('Members'),
                total: found.total,
                items: found.items.map((member) => {
                    const phone = member.phone ? formatPhone(member.phone) : null;
                    const stage = STAGES.includes(member.stage as LifecycleStage) ? stageLabel(member.stage as LifecycleStage) : null;

                    return {
                        key: `member-${member.id}`,
                        href: `/members/${member.id}`,
                        title: member.name ?? phone ?? '',
                        sub: joined([member.name ? phone : null, member.tier, stage]),
                        mark: { initials: initials(member.name, member.phone) },
                    };
                }),
            };
        case 'orders':
            return {
                key: 'orders',
                name: __('Orders'),
                total: found.total,
                items: found.items.map((order) => ({
                    key: `order-${order.id}`,
                    href: `/transactions/${order.id}`,
                    title: order.order,
                    sub: joined([formatDate(order.date), order.outlet, formatMoney(order.total, order.currency), order.member ?? __('Guest')]),
                    mark: { icon: IconReceipt },
                })),
            };
        case 'segments':
            return {
                key: 'segments',
                name: __('Segments'),
                total: found.total,
                items: found.items.map((segment) => ({
                    key: `segment-${segment.id}`,
                    href: rememberedLink(`/segments/${segment.id}`),
                    title: segment.name,
                    sub: joined([familyLabel(segment.family), segment.archived ? __('Archived') : null]),
                    mark: { tile: 'seg', icon: IconChartPie },
                })),
            };
        case 'vouchers':
            return {
                key: 'vouchers',
                name: __('Vouchers'),
                total: found.total,
                items: found.items.map((voucher) => ({
                    key: `voucher-${voucher.id}`,
                    href: rememberedLink(`/vouchers/${voucher.id}`),
                    title: voucher.name,
                    sub: joined([voucherKindLabel(voucher.kind), voucherStatusLabel(voucher.status)]),
                    mark: { tile: 'vch', icon: IconTicket },
                })),
            };
        case 'campaigns':
            return {
                key: 'campaigns',
                name: __('Campaigns'),
                total: found.total,
                items: found.items.map((campaign) => ({
                    key: `campaign-${campaign.id}`,
                    href: `/campaigns/${campaign.id}`,
                    title: campaign.name,
                    sub: campaignStatusLabel(campaign.status),
                    mark: { tile: 'camp', icon: IconSpeakerphone },
                })),
            };
        case 'automations':
            return {
                key: 'automations',
                name: __('Automations'),
                total: found.total,
                items: found.items.map((automation) => ({
                    key: `automation-${automation.id}`,
                    href: `/automations/${automation.id}`,
                    title: automation.name,
                    sub: triggerLabel(automation.trigger),
                    mark: { tile: 'auto', icon: IconRefresh },
                })),
            };
    }
}

/**
 * Every group, in the prototype's order: Orders (an order number is the most exact thing to type), Pages, Members,
 * Segments, Vouchers, Campaigns, Automations. Empty groups are left out. Call during render, like __().
 */
export function searchGroups(words: string, pages: SearchPage[], found: SearchGroupFound[]): SearchGroup[] {
    const query = words.trim().toLowerCase();

    if (query === '') {
        return [];
    }

    const matching = pages.filter((page) => page.label.toLowerCase().includes(query) || page.where.toLowerCase().includes(query));
    const pageGroup: SearchGroup = {
        key: 'pages',
        name: __('Pages'),
        total: matching.length,
        items: matching.slice(0, LIMIT).map((page) => ({ key: `page-${page.href}`, href: page.href, title: page.label, sub: page.where, mark: { icon: page.icon } })),
    };
    const records = found.map(recordGroup);
    const order: SearchGroupKey[] = ['orders', 'pages', 'members', 'segments', 'vouchers', 'campaigns', 'automations'];

    return [pageGroup, ...records].filter((group) => group.items.length > 0).sort((a, b) => order.indexOf(a.key) - order.indexOf(b.key));
}

/** A group's heading: "Members", or "Members (5 of 1,204)" when it found more than it shows. */
export function groupHeading(group: SearchGroup): string {
    return group.total > group.items.length
        ? __(':group (:shown of :total)', { group: group.name, shown: formatNumber(group.items.length), total: formatNumber(group.total) })
        : group.name;
}

/** The words split around the first place they contain the query, for its highlight (prototype `hl`). */
export function highlight(text: string, words: string): { before: string; match: string; after: string } {
    const query = words.trim().toLowerCase();
    const at = query === '' ? -1 : text.toLowerCase().indexOf(query);

    return at < 0 ? { before: text, match: '', after: '' } : { before: text.slice(0, at), match: text.slice(at, at + query.length), after: text.slice(at + query.length) };
}
