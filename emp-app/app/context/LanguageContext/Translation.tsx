import {
  TranslationMap,
  SupportedLanguage,
  SUPPORTED_LANGUAGES,
} from "./LanguageLabel";

class TranslationManager {
  private translations: TranslationMap;
  private fallbackLanguage: SupportedLanguage = "EN";

  constructor(initialTranslations: TranslationMap) {
    this.translations = initialTranslations;
  }

  // addTranslation(
  //   key: string,
  //   translations: { [lang in SupportedLanguage]?: string },
  // ) {
  //   if (!this.translations[key]) {
  //     this.translations[key] = {};
  //   }
  //   Object.entries(translations).forEach(([lang, text]) => {
  //     if (this.isValidLanguage(lang as SupportedLanguage)) {
  //       this.translations[key][lang as SupportedLanguage] = text;
  //     }
  //   });
  // }

  // addLanguage(languageCode: string, translations: { [key: string]: string }) {
  //   if (!this.isValidLanguage(languageCode as SupportedLanguage)) {
  //     console.warn(`Invalid language code: ${languageCode}`);
  //     return;
  //   }

  //   Object.entries(translations).forEach(([key, text]) => {
  //     if (!this.translations[key]) {
  //       this.translations[key] = {};
  //     }
  //     this.translations[key][languageCode as SupportedLanguage] = text;
  //   });
  // }

  getTranslation(key: string, language: SupportedLanguage): string {
    if (!this.translations[key]) {
      console.warn(`Translation key not found: ${key}`);
      return key;
    }

    return (
      this.translations[key][language] ||
      this.translations[key][this.fallbackLanguage] ||
      key
    );
  }

  private isValidLanguage(lang: SupportedLanguage): boolean {
    return SUPPORTED_LANGUAGES.includes(lang);
  }
}

export default TranslationManager;
