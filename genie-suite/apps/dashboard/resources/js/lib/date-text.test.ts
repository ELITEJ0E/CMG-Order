import { describe, expect, it, vi } from 'vitest';
import { agoText } from '@/lib/date-text';

vi.mock('@/i18n', () => ({
    __: (text: string, params: Record<string, unknown> = {}) =>
        `[${text.replace(/:(\w+)/g, (match, key) => String(params[key] ?? match))}]`,
}));

describe('agoText', () => {
    it("is the suite's, in the Dashboard's words", () => {
        const now = new Date(2026, 9, 30, 12, 0, 0);

        expect(agoText(new Date(now.getTime() - 150_000), now)).toBe(
            '[2 minutes ago]',
        );
    });
});
