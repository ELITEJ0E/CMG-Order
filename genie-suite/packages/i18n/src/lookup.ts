export type LocaleId = 'en' | 'ms' | 'zh_CN';

export type Catalog = Readonly<Record<string, string>>;

export type Replacements = Readonly<Record<string, string | number>>;

/**
 * English is the key. Locale en returns the source. A missing line returns the source.
 * Placeholder case follows Laravel: :Name uppercases the first letter of the value, :NAME uppercases it.
 */
export function lookup(
    locale: LocaleId,
    source: string,
    catalogs: Partial<Record<Exclude<LocaleId, 'en'>, Catalog>>,
    replace?: Replacements,
): string {
    const line = locale === 'en' ? source : (catalogs[locale]?.[source] ?? source);

    return interpolate(line, replace);
}

function interpolate(line: string, replace: Replacements | undefined): string {
    if (replace === undefined || Object.keys(replace).length === 0) {
        return line;
    }

    const map = new Map<string, string>();

    for (const [key, raw] of Object.entries(replace)) {
        const value = String(raw);
        map.set(`:${ucfirst(key)}`, ucfirst(value));
        map.set(`:${key.toUpperCase()}`, value.toUpperCase());
        map.set(`:${key}`, value);
    }

    const tokens = [...map.keys()].sort((left, right) => right.length - left.length);
    let result = '';
    let index = 0;

    while (index < line.length) {
        const token = tokens.find((candidate) => line.startsWith(candidate, index));

        if (token === undefined) {
            result += line[index];
            index += 1;
            continue;
        }

        result += map.get(token) ?? '';
        index += token.length;
    }

    return result;
}

function ucfirst(value: string): string {
    if (value === '') {
        return value;
    }

    return value.charAt(0).toUpperCase() + value.slice(1);
}
