import { describe, expect, it } from 'vitest';
import { changeCell, numberCell, printedCell } from './workbook';

describe('numberCell', () => {
    it('keeps a currency a number, printed with its prefix and grouping', () => {
        expect(numberCell(177997, 'RM 177,997')).toEqual({
            value: 177997,
            format: '"RM "#,##0;"RM ""-"#,##0',
        });
    });

    it('keeps the decimals the card prints', () => {
        expect(numberCell(81.23, 'RM 81.23')).toEqual({
            value: 81.23,
            format: '"RM "#,##0.00;"RM ""-"#,##0.00',
        });
    });

    it('places a minus where the card does', () => {
        expect(numberCell(-5, 'RM -5').format).toBe('"RM "#,##0;"RM ""-"#,##0');
        expect(numberCell(-1234, '−RM 1.2k')).toEqual({
            value: -1234,
            format: '"RM "#,##0.0,"k";"−""RM "#,##0.0,"k"',
        });
    });

    it('keeps a printed plus on the positive side', () => {
        expect(numberCell(6.2, '+6.2%')).toEqual({
            value: 6.2,
            format: '"+"#,##0.0"%";"-"#,##0.0"%"',
        });
    });

    it('reads an arrow as the sign, and keeps it', () => {
        expect(numberCell(-11.24, '▼ 11.2%')).toEqual({
            value: -11.24,
            format: '"▲"" "#,##0.0"%";"▼"" "#,##0.0"%"',
        });
        expect(numberCell(32.66, '▲ 32.7%').format).toBe(
            '"▲"" "#,##0.0"%";"▼"" "#,##0.0"%"',
        );
        expect(numberCell(32.66, '▼ 32.7%')).toEqual({ value: '▼ 32.7%' });
    });

    it('keeps the sign of a figure printed by its size alone', () => {
        expect(numberCell(-0.46, '0.5%')).toEqual({
            value: -0.46,
            format: '#,##0.0"%";"-"#,##0.0"%"',
        });
    });

    it('prints a percentage in its own unit, not as a fraction', () => {
        expect(numberCell(40.37, '40.4%')).toEqual({
            value: 40.37,
            format: '#,##0.0"%";"-"#,##0.0"%"',
        });
    });

    it('keeps a compact figure whole, scaled to print as shown', () => {
        expect(numberCell(25_312, '25.3k')).toEqual({
            value: 25_312,
            format: '#,##0.0,"k";"-"#,##0.0,"k"',
        });
        expect(numberCell(84_200_000, '84.2M').format).toBe(
            '#,##0.0,,"M";"-"#,##0.0,,"M"',
        );
    });

    it('writes a duration as Excel time', () => {
        expect(numberCell(772, '12:52')).toEqual({
            value: 772 / 86_400,
            format: '[m]:ss',
        });
        expect(numberCell(3723, '1:02:03')).toEqual({
            value: 3723 / 86_400,
            format: '[h]:mm:ss',
        });
    });

    it('writes the text when it does not print the figure', () => {
        // A share kept as a fraction against a printed percentage.
        expect(numberCell(0.816, '81.6%')).toEqual({ value: '81.6%' });
        expect(numberCell(12, 'Twelve')).toEqual({ value: 'Twelve' });
    });

    it('writes a missing figure as its text', () => {
        expect(numberCell(null, '—')).toEqual({ value: '—' });
        expect(numberCell(undefined, '')).toEqual({ value: null });
    });

    it('does not group a long number the card prints without commas', () => {
        expect(numberCell(20261, '20261').format).toBe('0;"-"0');
    });
});

describe('changeCell', () => {
    it('signs a change by its arrow', () => {
        expect(changeCell({ value: '81.6%', direction: 'down' })).toEqual({
            value: -81.6,
            format: '#,##0.0"%";"-"#,##0.0"%"',
        });
        expect(changeCell({ value: '+6.2%', direction: 'up' })).toEqual({
            value: 6.2,
            format: '#,##0.0"%";"-"#,##0.0"%"',
        });
    });

    it('keeps a change in points', () => {
        expect(changeCell({ value: '1.5pp', direction: 'down' })).toEqual({
            value: -1.5,
            format: '#,##0.0"pp";"-"#,##0.0"pp"',
        });
    });

    it('is empty without a change', () => {
        expect(changeCell({ value: '', direction: 'steady' })).toEqual({
            value: null,
        });
    });
});

describe('printedCell', () => {
    it('reads a figure from its printed text, printed as shown', () => {
        expect(printedCell('RM 1,234.50')).toEqual(numberCell(1234.5, 'RM 1,234.50'));
        expect(printedCell('RM 1,234.50').format).toContain('"RM "#,##0.00');
        expect(printedCell('12.5%')).toEqual(numberCell(12.5, '12.5%'));
        expect(printedCell('▼ 3.1%')).toMatchObject({ value: -3.1 });
        expect(printedCell('1.2k')).toMatchObject({ value: 1200 });
        expect(printedCell('1,204')).toMatchObject({ value: 1204 });
    });

    it('keeps text that holds no single figure as text', () => {
        expect(printedCell('—')).toEqual({ value: '—' });
        expect(printedCell('12 of 30')).toEqual({ value: '12 of 30' });
        expect(printedCell('6 Oct 2026')).toEqual({ value: '6 Oct 2026' });
        expect(printedCell('')).toEqual({ value: null });
        expect(printedCell(null)).toEqual({ value: null });
    });
});
