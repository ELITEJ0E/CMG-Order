import { describe, expect, it } from 'vitest';
import { describeFilter, nextSort, normaliseFilter } from './filters';
import type { LedgerColumn, LedgerLabels } from './types';

const labels = {
    atLeast: (value: string) => `from ${value}`,
    atMost: (value: string) => `up to ${value}`,
    between: (from: string, to: string) => `${from} – ${to}`,
} as LedgerLabels;

const channel: LedgerColumn = {
    key: 'channel',
    label: 'Channel',
    value: () => '',
    filter: { kind: 'oneOf', options: [{ value: 'pos', label: 'POS' }, { value: 'mini_program', label: 'Mini program' }] },
};

describe('normaliseFilter', () => {
    it('drops blank text and a range with no ends', () => {
        expect(normaliseFilter({ kind: 'contains' }, { contains: '  ' })).toBeNull();
        expect(normaliseFilter({ kind: 'contains' }, { contains: ' HH1 ' })).toEqual({ contains: 'HH1' });
        expect(normaliseFilter({ kind: 'range' }, { from: '', to: ' ' })).toBeNull();
        expect(normaliseFilter({ kind: 'range' }, { from: '10', to: '' })).toEqual({ from: '10' });
    });

    it('reads a number input, whose v-model gives a number or an empty string', () => {
        expect(normaliseFilter({ kind: 'range' }, { from: 20 as unknown as string, to: '' })).toEqual({ from: '20' });
        expect(normaliseFilter({ kind: 'range' }, { from: 0 as unknown as string })).toEqual({ from: '0' });
    });

    it('treats every choice ticked, or none, as no filter, and forgets values it does not offer', () => {
        const spec = channel.filter!;

        expect(normaliseFilter(spec, { oneOf: ['pos', 'mini_program'] })).toBeNull();
        expect(normaliseFilter(spec, { oneOf: [] })).toBeNull();
        expect(normaliseFilter(spec, { oneOf: ['pos', 'gone'] })).toEqual({ oneOf: ['pos'] });
    });

    it('keeps the text of a tick-list that narrows by text too', () => {
        const spec = { kind: 'oneOf' as const, options: [{ value: 'member', label: 'Member' }, { value: 'walk_in', label: 'Walk-in' }], contains: { label: 'ID contains' } };

        expect(normaliseFilter(spec, { oneOf: ['member', 'walk_in'], contains: '3f2a' })).toEqual({ contains: '3f2a' });
    });
});

describe('describeFilter', () => {
    it('names the ticked choices by their labels', () => {
        expect(describeFilter(channel, { oneOf: ['mini_program'] }, labels)).toBe('Mini program');
    });

    it('reads a range with its prefix', () => {
        const total: LedgerColumn = { key: 'total', label: 'Total', value: () => '', filter: { kind: 'range', prefix: 'RM' } };

        expect(describeFilter(total, { from: '10', to: '45.50' }, labels)).toBe('RM10 – RM45.50');
        expect(describeFilter(total, { to: '45' }, labels)).toBe('up to RM45');
    });
});

describe('nextSort', () => {
    it('flips the sorted column, and sorts a new one in its first direction', () => {
        const total: LedgerColumn = { key: 'total', label: 'Total', align: 'end', value: () => '' };

        expect(nextSort(total, { key: 'total', descending: true })).toEqual({ key: 'total', descending: false });
        expect(nextSort(total, { key: 'date', descending: true })).toEqual({ key: 'total', descending: true });
        expect(nextSort(channel, { key: 'date', descending: true })).toEqual({ key: 'channel', descending: false });
    });
});
