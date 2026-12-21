/** The category palette's size: `--menu-cat-1` to `--menu-cat-15` in hifi.css. */
export const CATEGORY_COLOURS = 15;

/**
 * Each category's colour (hi-fi v1.2 All Items' dots): the palette's fifteen
 * dealt out in the categories' alphabetical order, so up to fifteen
 * categories each have their own, and a category keeps its colour while the
 * menu's categories stay the same. Past fifteen the palette starts again.
 */
export function categoryColours(names: Iterable<string>): Map<string, string> {
    const sorted = [...new Set(names)].sort((a, b) => a.localeCompare(b));

    return new Map(
        sorted.map((name, index) => [
            name,
            `var(--menu-cat-${(index % CATEGORY_COLOURS) + 1})`,
        ]),
    );
}
