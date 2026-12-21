import { describe, expect, it } from 'vitest';
import {
    axisTicks,
    dayPosition,
    daypartHours,
    daypartOf,
    heatStep,
    hourLabel,
    hourSpan,
} from './hours';

describe('hours', () => {
    it('runs the trading day from 6am to 5am', () => {
        expect(dayPosition(6)).toBe(0);
        expect(dayPosition(0)).toBe(18);
        expect(hourSpan([23, 9, 1])).toEqual([
            9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 0, 1,
        ]);
        expect(hourSpan([])).toEqual([]);
    });

    it('labels hours on a twelve-hour clock', () => {
        expect([0, 7, 12, 13, 22].map(hourLabel)).toEqual([
            '12am',
            '7am',
            '12pm',
            '1pm',
            '10pm',
        ]);
    });

    it('steps an axis from zero in round numbers', () => {
        expect(axisTicks(336)).toEqual([0, 200, 400]);
        expect(axisTicks(5.5)).toEqual([0, 2, 4, 6]);
        expect(axisTicks(0)).toEqual([0]);
    });

    it('puts values in five steps from the lowest to the highest', () => {
        expect(heatStep(10, 10, 20)).toBe(1);
        expect(heatStep(20, 10, 20)).toBe(5);
        expect(heatStep(15, 10, 20)).toBe(3);
        expect(heatStep(4, 4, 4)).toBe(3);
    });

    it('names the daypart of an hour, late running past midnight', () => {
        expect(
            [6, 10, 11, 14, 15, 17, 18, 21, 22, 2, 5].map(daypartOf),
        ).toEqual([
            'Breakfast',
            'Breakfast',
            'Lunch',
            'Lunch',
            'Tea',
            'Tea',
            'Dinner',
            'Dinner',
            'Late',
            'Late',
            'Late',
        ]);
    });

    it("writes a daypart's hours, Late running to breakfast", () => {
        expect(daypartHours('Breakfast')).toBe('6am – 11am');
        expect(daypartHours('Lunch')).toBe('11am – 3pm');
        expect(daypartHours('Tea')).toBe('3pm – 6pm');
        expect(daypartHours('Dinner')).toBe('6pm – 10pm');
        expect(daypartHours('Late')).toBe('10pm – 6am');
        expect(daypartHours('Brunch')).toBeUndefined();
    });
});
