import { useCallback } from "react";
import Cookies from "js-cookie";
import TranslationManager from "./Translation";
import { baseTranslations } from "./TranslationData";
import { SupportedLanguage, TranslationKey } from "./LanguageLabel";

// Create a singleton instance of TranslationManager
const translationManager = new TranslationManager(baseTranslations);

export const useTranslation = () => {
  const getCurrentLanguage = useCallback((): SupportedLanguage => {
    return (Cookies.get("lang") || "EN") as SupportedLanguage;
  }, []);

  const translate = useCallback(
    (key: TranslationKey, variables?: Record<string, string>): string => {
      const currentLang = getCurrentLanguage();
      let translated = translationManager.getTranslation(key, currentLang);

      // Replace variables in the format {{variableName}}
      if (variables) {
        for (const [varKey, varValue] of Object.entries(variables)) {
          translated = translated.replace(
            new RegExp(`{{${varKey}}}`, "g"),
            varValue,
          );
        }
      }

      return translated;
    },
    [],
  );

  return {
    translate,
    currentLanguage: getCurrentLanguage(),
    translationManager, // Exposed for adding new translations if needed
  };
};
