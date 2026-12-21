import { describe, expect, it } from 'vitest';
import locales from '../../../lang/locales.json';

describe('locales', () => {
    it('keeps the TypeScript locale union in lockstep with lang/locales.json', () => {
        expect(locales.map((row) => row.id)).toEqual(['en', 'ms', 'zh_CN']);
    });
});
