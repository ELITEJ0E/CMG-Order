import { describe, expect, it } from 'vitest';
import { inventoryPage } from '@/data/domain-pages/inventory';

describe('inventory page panel wiring', () => {
    const panels = inventoryPage.tabs.flatMap((tab) =>
        tab.rows.flatMap((row) => row.panels),
    );

    it.each(panels.map((panel) => [panel.id, panel] as const))(
        '%s: has a render exactly when it has a source',
        (_id, panel) => {
            expect(Boolean(panel.render)).toBe(Boolean(panel.source));
        },
    );

    it('falls back to a missing mart for every panel without a source', () => {
        for (const panel of panels.filter((panel) => !panel.source)) {
            expect(panel.missingMart).toBeTruthy();
        }
    });
});
