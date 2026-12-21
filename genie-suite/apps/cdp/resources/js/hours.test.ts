import { describe, expect, it } from 'vitest';
import { dayPartOf, dayPartTip, dayPosition, heatStep, hourHead, hourLabel, hourSpan } from '@/hours';

describe('the trading day', () => {
    it('starts at 07:00 and ends at 06:00 the next morning', () => {
        expect(dayPosition(7)).toBe(0);
        expect(dayPosition(23)).toBe(16);
        expect(dayPosition(0)).toBe(17);
        expect(dayPosition(6)).toBe(23);
    });

    it('spans the open hours in trading-day order, a late order after the evening', () => {
        expect(hourSpan([1, 10, 22])).toEqual([10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 0, 1]);
        expect(hourSpan([])).toEqual([]);
    });
});

describe('hour labels', () => {
    it.each([
        [0, '12am', '00'],
        [7, '7am', '07'],
        [12, '12pm', '12'],
        [22, '10pm', '22'],
    ])('%i is %s, headed %s', (hour, label, head) => {
        expect(hourLabel(hour)).toBe(label);
        expect(hourHead(hour)).toBe(head);
    });
});

describe('Day Parts', () => {
    it.each([
        [7, 'breakfast'],
        [10, 'breakfast'],
        [11, 'lunch'],
        [15, 'tea'],
        [17, 'dinner'],
        [21, 'supper'],
        [3, 'supper'],
        [6, 'supper'],
    ])('%i:00 is in %s', (hour, part) => {
        expect(dayPartOf(hour)).toBe(part);
    });

    it('tips a Day Part with its v1.1 name and hours, Late night running to the next Breakfast', () => {
        expect(dayPartTip('breakfast')).toBe('Breakfast: 7:00am – 11:00am');
        expect(dayPartTip('dinner')).toBe('Evening: 5:00pm – 9:00pm');
        expect(dayPartTip('supper')).toBe('Late night: 9:00pm – 7:00am');
    });
});

describe('heat steps', () => {
    it('puts a value in one of five steps between the lowest and highest', () => {
        expect(heatStep(0, 0, 100)).toBe(1);
        expect(heatStep(50, 0, 100)).toBe(3);
        expect(heatStep(100, 0, 100)).toBe(5);
    });

    it('puts every value in the middle step when all are equal', () => {
        expect(heatStep(4, 4, 4)).toBe(3);
    });
});
