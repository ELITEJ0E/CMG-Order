import { __ } from '@/i18n';
import { formatNumber } from '@/lib/format';
import type { MenuLedgerRowData } from '@/types/generated/Menu';

type Row = MenuLedgerRowData;

/** All Items' views (hi-fi v1.2), the first the default; the page's `view` query. */
export const ALL_ITEMS_VIEWS = ['category', 'sub-category', 'item'] as const;
export type AllItemsView = (typeof ALL_ITEMS_VIEWS)[number];

export interface AllItemsLedger {
    items: Row[];
    categories: Row[];
    subcategories: Row[];
}

export interface AllItemsList {
    /** The table's rows: groups in the grouped views, else items. */
    rows: Row[];
    /** Each group's items that match, by the group's key; null By Item. */
    children: Map<string, Row[]> | null;
    /** The items that match, in every group. */
    itemCount: number;
}

/**
 * Whether an item matches the search: its name or its category's name
 * holds the words, whatever their case (hi-fi v1.2; a sub-category's name
 * is not searched).
 */
export function matchesSearch(item: Row, search: string): boolean {
    const words = search.trim().toLocaleLowerCase();

    return (
        words === '' ||
        item.name.toLocaleLowerCase().includes(words) ||
        (item.category ?? '').toLocaleLowerCase().includes(words)
    );
}

/**
 * The rows of a view: By Category and By Sub-category list the groups with
 * an item that matches, each with those items under it; a group keeps its
 * whole figures. By Item lists the items that match.
 */
export function allItemsList(
    view: AllItemsView,
    ledger: AllItemsLedger,
    search: string,
): AllItemsList {
    const items = ledger.items.filter((item) => matchesSearch(item, search));

    if (view === 'item') {
        return { rows: items, children: null, itemCount: items.length };
    }

    const groups =
        view === 'category' ? ledger.categories : ledger.subcategories;
    const children = new Map<string, Row[]>(
        groups.map((group) => [
            group.key,
            items.filter((item) =>
                view === 'category'
                    ? item.category === group.name
                    : item.category === group.category &&
                      item.subcategory === group.subcategory,
            ),
        ]),
    );

    return {
        rows: groups.filter((group) => children.get(group.key)!.length > 0),
        children,
        itemCount: items.length,
    };
}

function nouns(view: AllItemsView, count: number): string {
    const n = formatNumber(count);

    switch (view) {
        case 'category':
            return count === 1
                ? __(':n category', { n })
                : __(':n categories', { n });
        case 'sub-category':
            return count === 1
                ? __(':n sub-category', { n })
                : __(':n sub-categories', { n });
        case 'item':
            return count === 1 ? __(':n item', { n }) : __(':n items', { n });
    }
}

/**
 * The line beside the view switch: "Showing 15 categories, 30 items",
 * "Showing 20 of 26 sub-categories" while Show All is closed, "Showing all
 * 30 items" By Item.
 */
export function allItemsCount(
    view: AllItemsView,
    list: AllItemsList,
    shown: number,
): string {
    const total = list.rows.length;

    if (shown < total) {
        return __('Showing :shown of :total', {
            shown: formatNumber(shown),
            total: nouns(view, total),
        });
    }

    if (view === 'item') {
        return total === 1
            ? __('Showing 1 item')
            : __('Showing all :items', { items: nouns('item', total) });
    }

    return __('Showing :groups, :items', {
        groups: nouns(view, total),
        items: nouns('item', list.itemCount),
    });
}
