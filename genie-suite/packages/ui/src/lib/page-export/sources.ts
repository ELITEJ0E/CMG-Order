import { computed, getCurrentInstance, onBeforeUnmount, onMounted, ref } from 'vue';
import type { AboutLine, CardSheet, SheetSection } from './workbook';

/**
 * The Excel export's sources (the Dashboard's step 13, HITL 2 a; CDP prototype v1.1 `wireExport`): what each card
 * shows, as sections. A drawing that shows figures (a table, a KPI card, a chart) registers its section while it is
 * mounted. A card marks itself with `data-export-card` (its title, as shown). At export every outermost marked card's
 * sections are gathered in the order they stand on the page, so a card's sheet is what the card shows, tab and sort as
 * chosen, and a card shows nothing it doesn't register: a graph's data points, not the rows behind them (the user,
 * 18 Nov). The app's server writes the workbook (`configureWorkbookExport`).
 *
 * A page that has something to export offers Export, PDF and Excel (`useExportPage`); the top bar shows Export only
 * while one does (`offersExport`).
 */

interface Source {
    node: () => Node | null;
    section: () => SheetSection | SheetSection[] | null;
}

const sources = new Set<Source>();
/** The components offering Export, in the order they mounted: their About lines, in turn. */
const pages = ref<(() => AboutLine[])[]>([]);

/** The attribute that names a card's sheet. */
export const EXPORT_CARD_ATTRIBUTE = 'data-export-card';

/** The attributes that make an element an export card, `title` naming its sheet. No title, no card. */
export function exportCardAttributes(title: string | null | undefined): Record<string, string> {
    return title ? { [EXPORT_CARD_ATTRIBUTE]: title } : {};
}

/**
 * Register what this component shows for the Excel export while it is mounted. `section` is read at export, so it is
 * the figures shown then; a drawing may give several (a figure, then its points); null leaves nothing (a card with no
 * figures yet). The section belongs to the card around the component's first node, or around `node` when given (a
 * component of several roots, whose first node is the empty one before them).
 */
export function useExportSection(section: () => SheetSection | SheetSection[] | null, node?: () => Node | null | undefined): void {
    const instance = getCurrentInstance();
    const source: Source = {
        node: () => (node ? node() : (instance?.vnode.el as Node | null | undefined)) ?? null,
        section,
    };

    onMounted(() => sources.add(source));
    onBeforeUnmount(() => sources.delete(source));
}

/**
 * Offer Export, PDF and Excel, while this component is mounted. `about` gives lines for Excel's About sheet, the last:
 * the period, the comparison, the filters. Where several components offer it (a period bar and a list), their lines
 * follow one another in the order they mounted, each line once.
 */
export function useExportPage(about: () => AboutLine[] = () => []): void {
    onMounted(() => {
        pages.value = [...pages.value, about];
    });
    onBeforeUnmount(() => {
        pages.value = pages.value.filter((offered) => offered !== about);
    });
}

/** True while the page shown offers Export. */
export const offersExport = computed(() => pages.value.length > 0);

/** The About sheet's lines from every component offering Export, a line repeated only once. */
export function aboutLines(): AboutLine[] {
    const seen = new Set<string>();

    return pages.value
        .flatMap((about) => about())
        .filter((line) => {
            const key = `${line.label}\u0000${line.value}`;

            if (seen.has(key)) {
                return false;
            }

            seen.add(key);

            return true;
        });
}

function byPosition(a: Node, b: Node): number {
    if (a === b) {
        return 0;
    }

    return a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
}

/**
 * Each card under `root`, in the page's order, with the sections it shows in their order. A card inside another is
 * part of it (the Dashboard's My Dashboard tile around its Panel); a card that shows no figures is left out.
 */
export function cardSheets(root: Element): CardSheet[] {
    const marked = `[${EXPORT_CARD_ATTRIBUTE}]`;
    const tiles = [...root.querySelectorAll<HTMLElement>(marked)].filter((card) => !card.parentElement?.closest(marked));
    const placed = [...sources].flatMap((source) => {
        const node = source.node();

        return node && root.contains(node) ? [{ node, source }] : [];
    });

    return tiles.flatMap((tile) => {
        const sections = placed
            .filter(({ node }) => tile.contains(node))
            .sort((a, b) => byPosition(a.node, b.node))
            .flatMap(({ source }) => source.section() ?? []);

        return sections.length > 0 ? [{ title: tile.getAttribute(EXPORT_CARD_ATTRIBUTE) ?? '', sections }] : [];
    });
}
