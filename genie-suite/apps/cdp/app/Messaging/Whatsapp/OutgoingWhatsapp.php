<?php

namespace App\Messaging\Whatsapp;

/**
 * One WhatsApp to one phone: a template, by Meta's name and language, and the value for each of its blanks.
 */
final readonly class OutgoingWhatsapp
{
    /**
     * @param  string  $phone  normalised (60123456789)
     * @param  array<string, string>  $values  by blank
     */
    public function __construct(public string $phone, public string $templateName, public TemplateLanguage $language, public TemplateContent $content, public array $values) {}

    /**
     * The text as the Member reads it, the header's line first: what the Fake phone shows.
     */
    public function text(): string
    {
        $fill = fn (?string $text): string => (string) preg_replace_callback(TemplateBlank::PATTERN, fn (array $match): string => $this->values[strtolower($match[1])] ?? $match[0], (string) $text);

        return trim(implode("\n\n", array_filter([$fill($this->content->headerText), $fill($this->content->body), $this->content->footer])));
    }
}
