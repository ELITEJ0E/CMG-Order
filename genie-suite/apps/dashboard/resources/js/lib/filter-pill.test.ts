import { describe, expect, it, vi } from 'vitest';
import {
    chosenOrAll,
    dimensionLabel,
    groupChecked,
    outletSections,
    outletsLabel,
    pillText,
    toApplied,
    valueText,
} from './filter-pill';

// The catalogue reads the locale from Inertia's page; English fills the placeholders.
vi.mock('@/i18n', () => ({
    __: (text: string, params: Record<string, string> = {}) =>
        text.replace(/:(\w+)/g, (match, key: string) => params[key] ?? match),
}));

const channels = [
    { id: 'pos', label: 'POS' },
    { id: 'kiosk', label: 'Kiosk' },
    { id: 'grab', label: 'GrabFood' },
];

const outlets = [
    { id: '1', label: 'Bangsar', region: 'Central' },
    { id: '2', label: 'Cheras', region: 'Central' },
    { id: '3', label: 'Ipoh', region: 'North' },
];

describe('dimensionLabel', () => {
    it('is All when nothing or everything is chosen', () => {
        expect(dimensionLabel([], channels)).toEqual({ kind: 'all' });
        expect(dimensionLabel(['pos', 'kiosk', 'grab'], channels)).toEqual({
            kind: 'all',
        });
    });

    it('names one choice and counts more', () => {
        expect(dimensionLabel(['kiosk'], channels)).toEqual({
            kind: 'one',
            label: 'Kiosk',
        });
        expect(dimensionLabel(['pos', 'grab'], channels)).toEqual({
            kind: 'some',
            count: 2,
        });
    });
});

describe('outletsLabel', () => {
    it('names one whole region', () => {
        expect(outletsLabel(['2', '1'], outlets)).toEqual({
            kind: 'region',
            region: 'Central',
            count: 2,
        });
    });

    it('counts outlets across regions', () => {
        expect(outletsLabel(['1', '3'], outlets)).toEqual({
            kind: 'some',
            count: 2,
        });
    });

    it('names a single outlet, not its one-outlet region', () => {
        expect(outletsLabel(['3'], outlets)).toEqual({
            kind: 'one',
            label: 'Ipoh',
        });
    });
});

describe('the applied selection', () => {
    it('reads All as every option', () => {
        expect(chosenOrAll([], channels)).toEqual(['pos', 'kiosk', 'grab']);
        expect(chosenOrAll(['pos'], channels)).toEqual(['pos']);
    });

    it('applies every option as All', () => {
        expect(toApplied(['pos', 'kiosk', 'grab'], channels)).toEqual([]);
        expect(toApplied(['grab'], channels)).toEqual(['grab']);
    });
});

describe('groupChecked', () => {
    it('is ticked, part ticked or empty', () => {
        expect(groupChecked(0, 4)).toBe(false);
        expect(groupChecked(2, 4)).toBe('mixed');
        expect(groupChecked(4, 4)).toBe(true);
    });
});

describe('pillText', () => {
    it('words each kind of label', () => {
        expect(pillText({ kind: 'all' }, 'Outlets')).toBe('Outlets: All');
        expect(pillText({ kind: 'one', label: 'Ipoh' }, 'Outlets')).toBe(
            'Ipoh',
        );
        expect(
            pillText(
                { kind: 'region', region: 'Central', count: 46 },
                'Outlets',
            ),
        ).toBe('Central (46)');
        expect(pillText({ kind: 'some', count: 3 }, 'Outlets')).toBe(
            'Outlets (3)',
        );
    });
});

describe('valueText', () => {
    it('words each kind of label without the dimension', () => {
        expect(valueText({ kind: 'all' })).toBe('All');
        expect(valueText({ kind: 'one', label: 'Ipoh' })).toBe('Ipoh');
        expect(
            valueText({ kind: 'region', region: 'Central', count: 46 }),
        ).toBe('Central (46)');
        expect(valueText({ kind: 'some', count: 3 })).toBe('3 selected');
    });
});

describe('outletSections', () => {
    const groups = [
        {
            region: 'Central',
            outlets: [outlets[0], outlets[1]],
        },
        { region: 'North', outlets: [outlets[2]] },
    ];

    it('keeps every region, open only when expanded', () => {
        const sections = outletSections(groups, ' ', new Set(['North']));

        expect(sections.map((s) => [s.region, s.open, s.shown.length])).toEqual(
            [
                ['Central', false, 2],
                ['North', true, 1],
            ],
        );
    });

    it('opens the regions a search finds, by outlet or by region', () => {
        expect(
            outletSections(groups, 'cher', new Set()).map((s) => [
                s.region,
                s.open,
                s.shown.map((o) => o.label),
            ]),
        ).toEqual([['Central', true, ['Cheras']]]);
        expect(
            outletSections(groups, 'cent', new Set()).map(
                (s) => s.shown.length,
            ),
        ).toEqual([2]);
        expect(outletSections(groups, 'zzz', new Set())).toEqual([]);
    });
});
