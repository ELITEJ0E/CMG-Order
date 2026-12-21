import { describe, expect, it } from 'vitest';
import { lookup } from './lookup';

const catalogs = {
    ms: { Hello: 'Helo' },
    zh_CN: { Hello: '你好' },
};

describe('lookup', () => {
    it('returns the English source when the locale is en', () => {
        expect(lookup('en', 'Hello', catalogs)).toBe('Hello');
    });

    it('returns the translated line for ms and zh_CN', () => {
        expect(lookup('ms', 'Hello', catalogs)).toBe('Helo');
        expect(lookup('zh_CN', 'Hello', catalogs)).toBe('你好');
    });

    it('returns the English source when the line is missing', () => {
        expect(lookup('ms', 'Missing', catalogs)).toBe('Missing');
    });

    it('applies Laravel placeholder case in one pass', () => {
        expect(lookup('en', 'Hello :name', catalogs, { name: 'dayle' })).toBe('Hello dayle');
        expect(lookup('en', 'Hello :Name', catalogs, { name: 'dayle' })).toBe('Hello Dayle');
        expect(lookup('en', 'Hello :NAME', catalogs, { name: 'dayle' })).toBe('Hello DAYLE');
    });
});
