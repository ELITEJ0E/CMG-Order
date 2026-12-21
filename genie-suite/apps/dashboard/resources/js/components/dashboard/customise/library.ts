import type {
    Area,
    CardDefinitionData,
    CardId,
    CardKind,
} from '@/types/generated/Cards';
import { cellsOf } from './board';

/**
 * Add Cards' library (HITL 48 a): the cards the plan offers, under the
 * prototype's tabs and groups. Pure, so the drawer only draws it.
 */

/** The library's tabs: every card, or one kind. */
export type LibraryTab = 'all' | CardKind;

export const TABS: readonly { id: LibraryTab; label: string }[] = [
    { id: 'all', label: 'All' },
    { id: 'today', label: 'Today' },
    { id: 'kpi', label: 'KPI Cards' },
    { id: 'chart', label: 'Charts' },
    { id: 'table', label: 'Tables' },
];

/**
 * The library's groups. Members and Rewards are one, Loyalty, as the rail
 * has them; Today's cards are My Dashboard's own.
 */
export type GroupId =
    | 'dashboard'
    | 'sales'
    | 'operations'
    | 'outlets'
    | 'menu'
    | 'loyalty';

const GROUP_OF: Record<Area, GroupId> = {
    today: 'dashboard',
    sales: 'sales',
    operations: 'operations',
    outlets: 'outlets',
    menu: 'menu',
    members: 'loyalty',
    rewards: 'loyalty',
};

export const GROUP_LABELS: Record<GroupId, string> = {
    dashboard: 'My Dashboard',
    sales: 'Sales',
    operations: 'Operations',
    outlets: 'Outlets',
    menu: 'Menu',
    loyalty: 'Loyalty',
};

/**
 * A run of a group's cards under one subheading (the prototype's
 * `bz-lib-page`): the card's `section`, in English, or null for the cards
 * straight under the group (Today's, Sales' overview cards).
 */
export interface LibrarySection {
    label: string | null;
    cards: CardDefinitionData[];
}

export interface LibraryGroup {
    id: GroupId;
    label: string;
    /** My Dashboard's group always shows; the others fold. */
    folds: boolean;
    cards: CardDefinitionData[];
    /** The same cards in order, under their subheadings. */
    sections: LibrarySection[];
}

/**
 * The library's cards that match the search and the tab, in library order,
 * under their groups; a group with none is left out. The search matches
 * each word of the query anywhere in the card's name as the person reads
 * it (`title`, translated), ignoring case. A subheading shows over the
 * cards of its section that are left, and goes with the last of them.
 */
export function libraryGroups(
    cards: readonly CardDefinitionData[],
    options: {
        query: string;
        tab: LibraryTab;
        title: (card: CardDefinitionData) => string;
    },
): LibraryGroup[] {
    const words = options.query
        .toLocaleLowerCase()
        .split(/\s+/)
        .filter(Boolean);
    const groups = new Map<GroupId, LibraryGroup>();

    for (const card of cards) {
        if (options.tab !== 'all' && card.kind !== options.tab) {
            continue;
        }

        const name = options.title(card).toLocaleLowerCase();

        if (!words.every((word) => name.includes(word))) {
            continue;
        }

        const id = GROUP_OF[card.area];
        let group = groups.get(id);

        if (!group) {
            group = {
                id,
                label: GROUP_LABELS[id],
                folds: id !== 'dashboard',
                cards: [],
                sections: [],
            };
            groups.set(id, group);
        }

        group.cards.push(card);

        const last = group.sections.at(-1);

        if (last && last.label === card.section) {
            last.cards.push(card);
        } else {
            group.sections.push({ label: card.section, cards: [card] });
        }
    }

    return [...groups.values()];
}

/** The cells a board takes, as the server counts them (HITL 51 a). */
export function cellsUsed(
    board: readonly CardId[],
    library: Partial<Record<CardId, CardDefinitionData>>,
): number {
    return board.reduce((sum, id) => {
        const card = library[id];

        return sum + (card ? cellsOf(card) : 0);
    }, 0);
}
