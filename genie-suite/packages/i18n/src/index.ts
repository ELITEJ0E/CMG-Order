import { usePage } from '@inertiajs/vue3';
import { lookup } from './lookup';
import type { Catalog, LocaleId, Replacements } from './lookup';

export { lookup };
export type { Catalog, LocaleId, Replacements };
export { default as LocaleSwitch } from './LocaleSwitch.vue';

const localeIds: readonly LocaleId[] = ['en', 'ms', 'zh_CN'];

export type LocaleOption = {
    readonly id: LocaleId;
    readonly htmlLang: string;
    readonly label: string;
};

type LocaleRow = {
    readonly id: string;
    readonly htmlLang: string;
    readonly label: string;
};

export type I18n = {
    /** Resolve one English sentence for the active document. Call this during render. */
    __: (source: string, replace?: Replacements) => string;
    /** The active locale from the Inertia `locale` prop, or en. Call this during render. */
    currentLocale: () => LocaleId;
    locales: readonly LocaleOption[];
};

export function isLocaleId(raw: unknown): raw is LocaleId {
    return typeof raw === 'string' && (localeIds as readonly string[]).includes(raw);
}

/**
 * Each app owns its catalogs (lang/*.json, shared with PHP) and its locale list (lang/locales.json).
 * English is the key, so only the non-English catalogs are passed.
 */
export function createI18n(options: {
    locales: readonly LocaleRow[];
    catalogs: Readonly<Record<Exclude<LocaleId, 'en'>, Catalog>>;
}): I18n {
    const locales = options.locales.map((row): LocaleOption => {
        if (!isLocaleId(row.id)) {
            throw new Error(`Unknown locale id in locales list: ${row.id}`);
        }

        return { id: row.id, htmlLang: row.htmlLang, label: row.label };
    });
    const enabled = new Set(locales.map((row) => row.id));

    function currentLocale(): LocaleId {
        const raw = usePage().props.locale;

        return isLocaleId(raw) && enabled.has(raw) ? raw : 'en';
    }

    return {
        __: (source, replace) => lookup(currentLocale(), source, options.catalogs, replace),
        currentLocale,
        locales,
    };
}
