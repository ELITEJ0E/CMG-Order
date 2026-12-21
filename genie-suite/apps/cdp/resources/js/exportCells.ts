import { changeCell, printedCell, textCell } from '@genie/ui/lib/page-export';
import type { SheetCell } from '@genie/ui/lib/page-export';
import type { Change } from '@/change';

/**
 * Cells for the page's Excel export (`@genie/ui/lib/page-export`), read from what a card prints: a card's sheet holds
 * what it shows, a figure as the number it prints (`printedCell`), so "RM 1.2k" is 1,200 printed "RM 1.2k".
 */

/** A printed figure as a number printed as shown; text that holds no single figure stays text, nothing is empty. */
export function figureCell(printed: string | null | undefined): SheetCell {
    return printedCell(printed ?? '');
}

/** A change pill as a signed number ("▼ 3.1%" is -3.1%); empty without a change. */
export function changeCellOf(change: Change | null | undefined): SheetCell {
    return change ? changeCell({ value: change.text, direction: change.direction }) : textCell(null);
}

export { textCell };
