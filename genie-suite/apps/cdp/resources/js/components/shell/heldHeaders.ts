/**
 * Column headings held in view on a long table (CDP prototype v1.1 `shell.js` thStick, SH-5). A table inside its
 * sideways scroller (`.data-tbl-wrap`) cannot use `position: sticky` for the page, so once a table taller than 360px
 * has its header above the line where the page's view starts, the header cells are moved down to that line, never past
 * the table's last row. The line is the top of the page's scroll region, or the bottom of a bar pinned there: the top bar
 * on a phone, the period bar, a list's toolbar, a builder's steps.
 */

/** A table shorter than this keeps its header where it is: its whole body is in view anyway. */
const TALL = 360;

/** The bars that pin themselves to the top of the view, in front of a table below them. */
const PINNED_BARS = '[data-pinned-bar], .filter-bar--pinned, .wt-bar, .step-bar, .ms-tabs, .ac-bar';

/** Whether the table sits in a box that scrolls its own rows: its header already stays with them. */
function ownScroll(table: HTMLElement, region: HTMLElement): boolean {
    for (let box = table.parentElement; box && box !== region; box = box.parentElement) {
        const overflowY = getComputedStyle(box).overflowY;

        if ((overflowY === 'auto' || overflowY === 'scroll') && box.scrollHeight > box.clientHeight + 1) {
            return true;
        }
    }

    return false;
}

/** Where the view starts: the region's top, or the bottom of the last pinned bar stuck at it. */
function viewLine(region: HTMLElement): number {
    let line = Math.max(0, region.getBoundingClientRect().top);

    for (const bar of document.querySelectorAll<HTMLElement>(PINNED_BARS)) {
        const box = bar.getBoundingClientRect();
        const pins = bar.hasAttribute('data-pinned-bar') || getComputedStyle(bar).position === 'sticky';

        if (pins && box.height > 0 && box.top <= line + 1 && box.bottom > line) {
            line = box.bottom;
        }
    }

    return line;
}

function hold(region: HTMLElement): void {
    const line = viewLine(region);

    for (const table of region.querySelectorAll<HTMLTableElement>('table')) {
        const head = table.tHead;
        const body = table.tBodies[0];

        if (!head || table.closest('.data-tbl-pin')) {
            continue;
        }

        let offset = 0;

        if (body && table.offsetHeight > TALL && !ownScroll(table, region)) {
            const box = table.getBoundingClientRect();
            const lastRow = body.rows.length > 0 ? body.rows[body.rows.length - 1].offsetHeight : 0;

            offset = Math.max(0, Math.min(line - box.top, box.height - head.offsetHeight - lastRow));
        }

        const held = offset > 0;

        if (!held && !table.classList.contains('is-held')) {
            continue;
        }

        for (const cell of head.querySelectorAll<HTMLElement>('th')) {
            cell.style.transform = held ? `translateY(${offset.toFixed(1)}px)` : '';
        }

        table.classList.toggle('is-held', held);
    }
}

/**
 * Holds the headers of the tables in the page's scroll region from now on, as it scrolls, resizes or changes. Returns
 * the call that stops it.
 */
export function holdTableHeaders(region: HTMLElement): () => void {
    let frame = 0;
    const schedule = (): void => {
        if (frame === 0) {
            frame = requestAnimationFrame(() => {
                frame = 0;
                hold(region);
            });
        }
    };

    // On a phone the window scrolls; wider, the region does. Captured, so either reaches here.
    document.addEventListener('scroll', schedule, { capture: true, passive: true });
    window.addEventListener('resize', schedule);
    const changes = new MutationObserver(schedule);
    changes.observe(region, { childList: true, subtree: true });
    schedule();

    return () => {
        document.removeEventListener('scroll', schedule, { capture: true });
        window.removeEventListener('resize', schedule);
        changes.disconnect();
        cancelAnimationFrame(frame);
    };
}
