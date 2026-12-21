import { describe, expect, it } from 'vitest';
import type { CardDefinitionData, CardId } from '@/types/generated/Cards';
import { cellsUsed, libraryGroups } from './library';

function card(over: Partial<CardDefinitionData>): CardDefinitionData {
    return {
        id: 'sales.net-sales',
        kind: 'kpi',
        title: 'Net Sales',
        tooltip: null,
        area: 'sales',
        section: null,
        wide: false,
        rows: 1,
        filters: ['period'],
        coverage: 'last-sync',
        available: true,
        ...over,
    } as CardDefinitionData;
}

const LIBRARY = [
    card({
        id: 'today.brief',
        kind: 'today',
        title: "Today's Brief",
        area: 'today',
    }),
    card({ id: 'sales.net-sales', title: 'Net Sales' }),
    card({
        id: 'sales.net-sales.trend',
        kind: 'chart',
        title: 'Net Sales Trend',
        section: 'Net Sales',
        rows: 2,
    }),
    card({
        id: 'sales.net-sales.breakdown',
        kind: 'table',
        title: 'Net Sales Breakdown',
        section: 'Net Sales',
        rows: 2,
    }),
    card({
        id: 'menu.movers',
        kind: 'table',
        title: 'Movers',
        area: 'menu',
        section: 'Popularity',
        rows: 2,
    }),
    card({
        id: 'members.active-members',
        title: 'Active Members',
        area: 'members',
        section: 'Members',
    }),
    card({
        id: 'rewards.reward-cost',
        title: 'Reward Cost',
        area: 'rewards',
        section: 'Rewards',
    }),
];

const title = (c: CardDefinitionData) => c.title;
const ids = (groups: ReturnType<typeof libraryGroups>) =>
    groups.map((g) => [g.id, g.cards.map((c) => c.id)]);

describe('libraryGroups', () => {
    it('groups the library in its order, Members and Rewards under Loyalty', () => {
        expect(
            ids(libraryGroups(LIBRARY, { query: '', tab: 'all', title })),
        ).toEqual([
            ['dashboard', ['today.brief']],
            [
                'sales',
                [
                    'sales.net-sales',
                    'sales.net-sales.trend',
                    'sales.net-sales.breakdown',
                ],
            ],
            ['menu', ['menu.movers']],
            ['loyalty', ['members.active-members', 'rewards.reward-cost']],
        ]);
    });

    it('puts runs of cards under their subheadings, none for a card straight under its group', () => {
        const sections = (query: string) =>
            libraryGroups(LIBRARY, { query, tab: 'all', title }).map((g) => [
                g.id,
                g.sections.map((s) => [s.label, s.cards.map((c) => c.id)]),
            ]);

        expect(sections('')).toEqual([
            ['dashboard', [[null, ['today.brief']]]],
            [
                'sales',
                [
                    [null, ['sales.net-sales']],
                    [
                        'Net Sales',
                        ['sales.net-sales.trend', 'sales.net-sales.breakdown'],
                    ],
                ],
            ],
            ['menu', [['Popularity', ['menu.movers']]]],
            [
                'loyalty',
                [
                    ['Members', ['members.active-members']],
                    ['Rewards', ['rewards.reward-cost']],
                ],
            ],
        ]);
        // A subheading goes with the last of its cards.
        expect(sections('breakdown')).toEqual([
            ['sales', [['Net Sales', ['sales.net-sales.breakdown']]]],
        ]);
    });

    it("folds every group but My Dashboard's", () => {
        const groups = libraryGroups(LIBRARY, { query: '', tab: 'all', title });

        expect(groups.map((g) => g.folds)).toEqual([false, true, true, true]);
    });

    it('keeps one kind on a tab, leaving out the groups with none', () => {
        expect(
            ids(libraryGroups(LIBRARY, { query: '', tab: 'chart', title })),
        ).toEqual([['sales', ['sales.net-sales.trend']]]);
    });

    it('matches every word of the search in the name as read, ignoring case', () => {
        expect(
            ids(
                libraryGroups(LIBRARY, {
                    query: ' sales  TREND ',
                    tab: 'all',
                    title,
                }),
            ),
        ).toEqual([['sales', ['sales.net-sales.trend']]]);
        expect(
            libraryGroups(LIBRARY, {
                query: 'jualan',
                tab: 'all',
                title: (c) =>
                    c.id === 'sales.net-sales' ? 'Jualan Bersih' : c.title,
            })[0].cards.map((c) => c.id),
        ).toEqual(['sales.net-sales']);
        expect(
            libraryGroups(LIBRARY, { query: 'zzz', tab: 'all', title }),
        ).toEqual([]);
    });
});

describe('cellsUsed', () => {
    it("counts the board's cells as the server does, skipping a card the library lacks", () => {
        const library = Object.fromEntries(
            LIBRARY.map((c) => [c.id, c]),
        ) as Partial<Record<CardId, CardDefinitionData>>;

        expect(
            cellsUsed(
                [
                    'today.brief',
                    'sales.net-sales',
                    'sales.net-sales.trend',
                    'menu.movers',
                    'outlets.all',
                ] as CardId[],
                library,
            ),
        ).toBe(2 + 1 + 4 + 4);
    });
});
