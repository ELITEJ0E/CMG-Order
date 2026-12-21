import { describe, expect, it } from 'vitest';
import { imagePdf } from './image-pdf';

const latin1 = (bytes: Uint8Array) =>
    Array.from(bytes, (byte) => String.fromCharCode(byte)).join('');

describe('imagePdf', () => {
    // Not a real JPEG: the PDF carries the bytes as they are.
    const jpeg = new Uint8Array([0xff, 0xd8, 0x01, 0x02, 0xff, 0xd9]);
    const pdf = latin1(
        imagePdf([
            {
                image: { jpeg, pixelWidth: 2368, pixelHeight: 2322 },
                pageWidth: 888,
                pageHeight: 870.75,
            },
        ]),
    );

    it('is one page the size given, with the image drawn across it', () => {
        expect(pdf.startsWith('%PDF-1.4\n')).toBe(true);
        expect(pdf).toContain('/MediaBox [0 0 888 870.75]');
        expect(pdf).toContain('/Width 2368 /Height 2322');
        expect(pdf).toContain('q 888 0 0 870.75 0 0 cm /Im0 Do Q');
        expect(pdf.trimEnd().endsWith('%%EOF')).toBe(true);
    });

    it('carries the JPEG unchanged', () => {
        expect(pdf).toContain(`stream\n${latin1(jpeg)}\nendstream`);
        expect(pdf).toContain(`/Length ${jpeg.length} >>`);
    });

    it('points its cross-reference table at each object', () => {
        const startxref = Number(/startxref\n(\d+)/.exec(pdf)?.[1]);
        expect(pdf.slice(startxref, startxref + 4)).toBe('xref');

        const offsets = [...pdf.matchAll(/^(\d{10}) 00000 n $/gm)].map(
            (match) => Number(match[1]),
        );
        expect(offsets).toHaveLength(5);
        offsets.forEach((offset, index) => {
            expect(pdf.slice(offset).startsWith(`${index + 1} 0 obj`)).toBe(
                true,
            );
        });
    });
});

describe('imagePdf over pages', () => {
    const jpeg = (byte: number) =>
        new Uint8Array([0xff, 0xd8, byte, 0xff, 0xd9]);
    const pdf = latin1(
        imagePdf([
            {
                image: { jpeg: jpeg(1), pixelWidth: 2368, pixelHeight: 1620 },
                pageWidth: 841.89,
                pageHeight: 595.28,
                place: { x: 28, y: 28, width: 785.89, height: 537.666 },
            },
            {
                image: { jpeg: jpeg(2), pixelWidth: 2368, pixelHeight: 400 },
                pageWidth: 841.89,
                pageHeight: 595.28,
                place: { x: 28, y: 434.52, width: 785.89, height: 132.76 },
            },
        ]),
    );

    it('lists each page in the page tree', () => {
        expect(pdf).toContain('/Kids [3 0 R 6 0 R] /Count 2');
        expect(pdf.match(/\/MediaBox \[0 0 841.89 595.28\]/g)).toHaveLength(2);
    });

    it("draws each page's own image where it is placed", () => {
        expect(pdf).toContain('/XObject << /Im0 4 0 R >> >> /Contents 5 0 R');
        expect(pdf).toContain('/XObject << /Im0 7 0 R >> >> /Contents 8 0 R');
        expect(pdf).toContain('q 785.89 0 0 537.67 28 28 cm /Im0 Do Q');
        expect(pdf).toContain('q 785.89 0 0 132.76 28 434.52 cm /Im0 Do Q');
        expect(pdf).toContain(`stream\n${latin1(jpeg(2))}\nendstream`);
    });

    it('points its cross-reference table at every object', () => {
        const offsets = [...pdf.matchAll(/^(\d{10}) 00000 n $/gm)].map(
            (match) => Number(match[1]),
        );
        expect(offsets).toHaveLength(8);
        offsets.forEach((offset, index) => {
            expect(pdf.slice(offset).startsWith(`${index + 1} 0 obj`)).toBe(
                true,
            );
        });
    });

    it('needs a page', () => {
        expect(() => imagePdf([])).toThrow();
    });
});
