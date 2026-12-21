import { describe, expect, it } from 'vitest';
import { renderAskMarkdown } from '@/lib/ask-markdown';

describe('renderAskMarkdown', () => {
    it('renders headings and emphasis', () => {
        const html = renderAskMarkdown('**Sales** are up');

        expect(html).toContain('<strong>Sales</strong>');
        expect(html).toContain('are up');
    });

    it('strips script tags', () => {
        const html = renderAskMarkdown('<script>alert(1)</script>Hi');

        expect(html).not.toContain('<script');
        expect(html).toContain('Hi');
    });
});
