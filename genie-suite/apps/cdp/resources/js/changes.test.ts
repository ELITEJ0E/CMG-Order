import { describe, expect, it } from 'vitest';
import { changeFields, changeSummary } from '@/changes';
import type { ChangeDetail, ChangeNames, ChangeRow } from '@/types/cdp';

const names: ChangeNames = { vouchers: {}, segments: {}, smsTemplates: {}, whatsappTemplates: {}, tiers: {} };

const row = (action: string, details: ChangeDetail[]): ChangeRow => ({
    id: 1,
    when: '2026-12-12T04:00:00Z',
    area: 'vouchers',
    action,
    subject: { type: 'voucher', id: '7', name: 'Tea Time' },
    details,
    appliesFrom: '2026-12-12',
    by: 'Aina Owner',
    href: '/vouchers/7',
});

describe('a promo code Voucher in the Change Log (V12a, ADR-050)', () => {
    it("words its Promo Code's terms at Create", () => {
        const created = row('voucher.create', [
            { field: 'distribution', before: null, after: 'promo_code' },
            { field: 'promo_kind', before: null, after: 'unique' },
            { field: 'promo_count', before: null, after: 2000 },
            { field: 'promo_prefix', before: null, after: 'HH' },
            { field: 'promo_who', before: null, after: 'new' },
        ]);

        expect(changeFields(created, names).map(({ label, before, after }) => [label, before, after])).toEqual([
            ['Distribution', '—', 'Promo code'],
            ['Promo code kind', '—', 'Unique codes'],
            ['Codes', '—', '2,000'],
            ['Prefix', '—', 'HH'],
            ['Who can collect', '—', 'New members only'],
        ]);
    });

    it('words an edit of its shared code, and Add Codes', () => {
        const edited = row('voucher.update', [{ field: 'promo_code', before: 'TEATIME50', after: 'TEA2026' }]);
        const added = row('voucher.codes_add', [
            { field: 'place', before: null, after: 'instagram' },
            { field: 'codes', before: null, after: 1200 },
            { field: 'prefix', before: null, after: 'IG' },
        ]);

        expect(changeSummary(edited, names)).toBe('Tea Time: Promo code TEA2026 (was TEATIME50)');
        expect(changeSummary(added, names)).toBe('Added 1,200 codes to Tea Time (Instagram)');
        expect(changeFields(added, names).map(({ label, after }) => [label, after])).toEqual([
            ['Shared on', 'Instagram'],
            ['Codes', '1,200'],
            ['Prefix', 'IG'],
        ]);
    });
});

describe('a line-level Voucher in the Change Log (V13)', () => {
    it('words its deal at Create', () => {
        const created = row('voucher.create', [
            { field: 'kind', before: null, after: 'buy_x_get_y' },
            { field: 'deal_item_ids', before: null, after: ['ITM-1'] },
            { field: 'get_item_id', before: null, after: 'ITM-2' },
            { field: 'buy_qty', before: null, after: 2 },
            { field: 'get_qty', before: null, after: 1 },
            { field: 'get_percent', before: null, after: null },
            { field: 'deal_price', before: null, after: 1290 },
        ]);

        expect(changeFields(created, names).map(({ label, before, after }) => [label, before, after])).toEqual([
            ['Kind', '—', 'Buy X Get Y voucher'],
            ['Deal items', '—', 'ITM-1'],
            ['Item they get', '—', 'ITM-2'],
            ['Buy quantity', '—', '2'],
            ['Get quantity', '—', '1'],
            ['Discount on the items they get', '—', 'Free'],
            ['Deal price', '—', 'RM\u00a012.90'],
        ]);
    });

    it('words an edit, with the before and after', () => {
        const edited = row('voucher.update', [
            { field: 'buy_qty', before: 2, after: 3 },
            { field: 'get_percent', before: null, after: 50 },
            { field: 'deal_price', before: 1290, after: 990 },
        ]);

        expect(changeFields(edited, names).map(({ label, before, after }) => [label, before, after])).toEqual([
            ['Buy quantity', '2', '3'],
            ['Discount on the items they get', 'Free', '50%'],
            ['Deal price', 'RM\u00a012.90', 'RM\u00a09.90'],
        ]);
    });
});
