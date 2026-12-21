<?php

namespace App\Messaging\Whatsapp;

use App\Messaging\Fill;

/**
 * A Broadcast's WhatsApp message (K2b): the approved template version it sends, by Meta's name and language, and what
 * fills each blank. Each Member's values are filled in as their message goes out.
 */
final readonly class WhatsappText
{
    /**
     * @param  array<string, Fill>  $fills  by blank, one for each of the content's
     */
    public function __construct(
        public int $templateVersionId,
        public string $templateName,
        public TemplateLanguage $language,
        public TemplateContent $content,
        public array $fills,
        public ?int $offerIssueId = null,
    ) {}
}
