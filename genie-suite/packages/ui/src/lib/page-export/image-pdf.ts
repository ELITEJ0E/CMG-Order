/**
 * A PDF of JPEGs, one on each page: the page export's PDF. PDF reads a JPEG
 * as it is (the DCTDecode filter), so the image is not encoded again and no
 * PDF library is needed.
 */
export interface PdfImage {
    /** The JPEG file's bytes. */
    jpeg: Uint8Array;
    /** The image's size in pixels. */
    pixelWidth: number;
    pixelHeight: number;
}

/** A page and the image drawn on it; sizes and places in points (1/72 inch). */
export interface PdfPage {
    image: PdfImage;
    pageWidth: number;
    pageHeight: number;
    /**
     * Where the image is drawn: its lower-left corner from the page's
     * lower-left, and its size. Edge to edge when left out.
     */
    place?: { x: number; y: number; width: number; height: number };
}

/** Points to two decimals, as the PDF writes them. */
export function roundPoints(points: number): number {
    return Math.round(points * 100) / 100;
}

export function imagePdf(pages: PdfPage[]): Uint8Array {
    if (pages.length === 0) {
        throw new Error('A PDF needs at least one page.');
    }

    const ascii = new TextEncoder();
    const parts: Uint8Array[] = [];
    const offsets: number[] = [];
    let length = 0;

    const push = (part: string | Uint8Array) => {
        const bytes = typeof part === 'string' ? ascii.encode(part) : part;
        parts.push(bytes);
        length += bytes.length;
    };
    const begin = () => {
        offsets.push(length);
        push(`${offsets.length} 0 obj\n`);
    };
    const object = (body: string) => {
        begin();
        push(`${body}\nendobj\n`);
    };
    // Each page is three objects after the catalogue and the page tree: the
    // page, its image and its drawing.
    const pageObject = (index: number) => 3 + index * 3;

    push('%PDF-1.4\n');
    // A comment of high bytes marks the file as binary.
    push(new Uint8Array([0x25, 0xe2, 0xe3, 0xcf, 0xd3, 0x0a]));
    object('<< /Type /Catalog /Pages 2 0 R >>');
    object(
        `<< /Type /Pages /Kids [${pages.map((_, index) => `${pageObject(index)} 0 R`).join(' ')}] ` +
            `/Count ${pages.length} >>`,
    );

    pages.forEach((page, index) => {
        const at = pageObject(index);
        const w = roundPoints(page.pageWidth);
        const h = roundPoints(page.pageHeight);
        const place = page.place ?? { x: 0, y: 0, width: w, height: h };
        const drawing =
            `q ${roundPoints(place.width)} 0 0 ${roundPoints(place.height)} ` +
            `${roundPoints(place.x)} ${roundPoints(place.y)} cm /Im0 Do Q`;

        object(
            `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${w} ${h}] ` +
                `/Resources << /XObject << /Im0 ${at + 1} 0 R >> >> /Contents ${at + 2} 0 R >>`,
        );

        begin();
        push(
            `<< /Type /XObject /Subtype /Image /Width ${page.image.pixelWidth} ` +
                `/Height ${page.image.pixelHeight} /ColorSpace /DeviceRGB /BitsPerComponent 8 ` +
                `/Filter /DCTDecode /Length ${page.image.jpeg.length} >>\nstream\n`,
        );
        push(page.image.jpeg);
        push('\nendstream\nendobj\n');

        object(
            `<< /Length ${drawing.length} >>\nstream\n${drawing}\nendstream`,
        );
    });

    const xref = length;
    push(`xref\n0 ${offsets.length + 1}\n0000000000 65535 f \n`);

    for (const offset of offsets) {
        push(`${String(offset).padStart(10, '0')} 00000 n \n`);
    }

    push(
        `trailer\n<< /Size ${offsets.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`,
    );

    const pdf = new Uint8Array(length);
    let at = 0;

    for (const part of parts) {
        pdf.set(part, at);
        at += part.length;
    }

    return pdf;
}
