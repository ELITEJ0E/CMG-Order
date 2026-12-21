<?php

namespace App\Messaging\Whatsapp;

/**
 * One of a template's buttons, at most three: what it says, and the page or number it opens when it has one.
 */
final readonly class TemplateButton
{
    public function __construct(public ButtonKind $kind, public string $text, public ?string $url = null, public ?string $phone = null) {}

    /**
     * @param  array{kind: string, text?: string|null, url?: string|null, phone?: string|null}  $button
     */
    public static function fromArray(array $button): self
    {
        $kind = ButtonKind::from($button['kind']);

        return new self(
            $kind,
            trim((string) ($button['text'] ?? '')),
            $kind === ButtonKind::Url ? (trim((string) ($button['url'] ?? '')) ?: null) : null,
            $kind === ButtonKind::Call ? (trim((string) ($button['phone'] ?? '')) ?: null) : null,
        );
    }

    /**
     * @return array{kind: string, text: string, url?: string|null, phone?: string|null}
     */
    public function toArray(): array
    {
        return ['kind' => $this->kind->value, 'text' => $this->text]
            + ($this->kind === ButtonKind::Url ? ['url' => $this->url] : [])
            + ($this->kind === ButtonKind::Call ? ['phone' => $this->phone] : []);
    }
}
