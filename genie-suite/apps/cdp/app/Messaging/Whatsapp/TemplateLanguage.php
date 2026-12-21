<?php

namespace App\Messaging\Whatsapp;

/**
 * The language a template is written in, by Meta's code. One template is one language.
 */
enum TemplateLanguage: string
{
    case English = 'en';
    case Malay = 'ms';
    case ChineseSimplified = 'zh_CN';

    public function label(): string
    {
        return match ($this) {
            self::English => 'English',
            self::Malay => 'Bahasa Melayu',
            self::ChineseSimplified => 'Chinese (Simplified)',
        };
    }
}
