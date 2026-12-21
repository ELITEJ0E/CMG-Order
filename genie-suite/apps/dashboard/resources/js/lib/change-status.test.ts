import { describe, expect, it } from 'vitest';
import {
    arrowedChange,
    changeText,
    changeStatus,
    kpiSentiment,
    signedChange,
    statusColor,
    trendStatus,
} from '@/lib/change-status';

describe('signedChange', () => {
    it('is null without a figure', () => {
        expect(signedChange('', 'up')).toBeNull();
        expect(signedChange(undefined)).toBeNull();
    });

    it('takes the sign from the direction', () => {
        expect(signedChange('+2.5%', 'up')).toBe(2.5);
        expect(signedChange('2.5%', 'down')).toBe(-2.5);
        expect(signedChange('-2.5pp', 'down')).toBe(-2.5);
        expect(signedChange('−1,204.0%', 'down')).toBe(-1204);
    });

    it('is 0 when steady', () => {
        expect(signedChange('0%', 'steady')).toBe(0);
    });
});

describe('changeStatus', () => {
    it('is flat within 1.0 of no change, as printed', () => {
        expect(changeStatus(0.94)).toBe('flat');
        expect(changeStatus(-0.94)).toBe('flat');
        expect(changeStatus(0.96)).toBe('good');
        expect(changeStatus(1)).toBe('good');
        expect(changeStatus(-1)).toBe('bad');
        expect(changeStatus(0)).toBe('flat');
    });

    it('turns round for a measure where lower is better', () => {
        expect(changeStatus(3, 'lower')).toBe('bad');
        expect(changeStatus(-3, 'lower')).toBe('good');
        expect(changeStatus(0.5, 'lower')).toBe('flat');
    });

    it('is always flat for a measure better neither way', () => {
        expect(changeStatus(12, 'neither')).toBe('flat');
        expect(changeStatus(-12, 'neither')).toBe('flat');
    });

    it('is flat without a change', () => {
        expect(changeStatus(null)).toBe('flat');
        expect(changeStatus(Number.NaN)).toBe('flat');
    });
});

describe('trendStatus', () => {
    it('reads the printed change', () => {
        expect(trendStatus({ direction: 'up', percentage: '+2.5%' })).toBe(
            'good',
        );
        expect(trendStatus({ direction: 'down', percentage: '-0.4pp' })).toBe(
            'flat',
        );
        expect(
            trendStatus({ direction: 'up', percentage: '+2.5%' }, 'lower'),
        ).toBe('bad');
        expect(trendStatus({ direction: 'steady', percentage: '' })).toBe(
            'flat',
        );
        expect(trendStatus(undefined)).toBe('flat');
    });
});

describe('statusColor and kpiSentiment', () => {
    it('name the status tokens and the shared card words', () => {
        expect(statusColor('good')).toBe('var(--st-up)');
        expect(statusColor('bad')).toBe('var(--st-down)');
        expect(statusColor('flat')).toBe('var(--st-flat)');
        expect(kpiSentiment('good')).toBe('good');
        expect(kpiSentiment('bad')).toBe('warn');
        expect(kpiSentiment('flat')).toBe('neutral');
    });
});

describe('changeText', () => {
    it('prints a change without its sign, the arrow giving the direction', () => {
        expect(changeText('+6.2%')).toBe('6.2%');
        expect(changeText('-32.2%')).toBe('32.2%');
        expect(changeText('−1.3pp')).toBe('1.3pp');
        expect(changeText('0.2%')).toBe('0.2%');
    });
});

describe('arrowedChange', () => {
    it('gives the arrow and the size past the threshold, the size alone within it', () => {
        expect(arrowedChange(6.2)).toBe('▲ 6.2%');
        expect(arrowedChange(-3.14)).toBe('▼ 3.1%');
        expect(arrowedChange(0.2)).toBe('0.2%');
        expect(arrowedChange(-0.96)).toBe('▼ 1.0%');
    });
});
