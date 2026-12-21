<?php

namespace App\Messaging\Whatsapp;

/**
 * One version of a template, as it goes to Meta for review: Meta's name and language for the template, and what it says.
 */
final readonly class TemplateSubmission
{
    public function __construct(public int $tenantId, public string $name, public TemplateLanguage $language, public TemplateContent $content) {}
}
