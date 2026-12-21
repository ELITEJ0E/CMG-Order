import { createI18n } from '@genie/i18n';
import type { LocaleId } from '@genie/i18n';
import localeRows from '../../../lang/locales.json';
import ms from '../../../lang/ms.json';
import zhCN from '../../../lang/zh_CN.json';

const i18n = createI18n({ locales: localeRows, catalogs: { ms, zh_CN: zhCN } });

export type { LocaleId };

/** Resolve one English sentence for the active document. Call this during render. */
export const __ = i18n.__;

export const locales = i18n.locales;
