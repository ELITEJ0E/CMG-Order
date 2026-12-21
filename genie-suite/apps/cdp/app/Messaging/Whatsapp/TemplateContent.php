<?php

namespace App\Messaging\Whatsapp;

/**
 * What one version of a template says: its category, header, text, footer and buttons, and the example Meta is shown
 * for each blank. Blank text is kept as staff wrote it; a header or footer left empty is none.
 */
final readonly class TemplateContent
{
    public ?string $headerText;

    public ?string $headerImage;

    public ?string $footer;

    /**
     * @param  list<TemplateButton>  $buttons
     * @param  array<string, string>  $examples  staff's, by blank; the standard example stands in for one left out
     */
    public function __construct(
        public TemplateCategory $category,
        public string $body,
        public HeaderType $headerType = HeaderType::None,
        ?string $headerText = null,
        ?string $headerImage = null,
        ?string $footer = null,
        public array $buttons = [],
        public array $examples = [],
    ) {
        $this->headerText = $headerType === HeaderType::Text ? (trim((string) $headerText) ?: null) : null;
        $this->headerImage = $headerType === HeaderType::Image ? (trim((string) $headerImage) ?: null) : null;
        $this->footer = trim((string) $footer) ?: null;
    }

    /**
     * @param  array{category: string, body: string, header_type: string, header_text?: string|null, header_image?: string|null, footer?: string|null, buttons?: list<array{kind: string, text?: string|null, url?: string|null, phone?: string|null}>, examples?: array<string, string>}  $content
     */
    public static function fromArray(array $content): self
    {
        return new self(
            TemplateCategory::from($content['category']),
            $content['body'],
            HeaderType::from($content['header_type']),
            $content['header_text'] ?? null,
            $content['header_image'] ?? null,
            $content['footer'] ?? null,
            array_map(TemplateButton::fromArray(...), $content['buttons'] ?? []),
            $content['examples'] ?? [],
        );
    }

    /**
     * As it is kept with a message: plain values only.
     *
     * @return array{category: string, body: string, header_type: string, header_text: string|null, header_image: string|null, footer: string|null, buttons: list<array<string, string|null>>, examples: array<string, string>}
     */
    public function toArray(): array
    {
        return [...$this->columns(), 'category' => $this->category->value, 'header_type' => $this->headerType->value];
    }

    /**
     * The blanks it holds, the header's first, each once.
     *
     * @return list<string>
     */
    public function blanks(): array
    {
        return array_values(array_unique([...TemplateBlank::in($this->headerText), ...TemplateBlank::in($this->body)]));
    }

    /**
     * What Meta is shown for each blank it holds: staff's example, or the standard one. A blank the CDP does not know
     * has none, and the checks refuse it.
     *
     * @return array<string, string>
     */
    public function reviewExamples(): array
    {
        $examples = [];

        foreach ($this->blanks() as $blank) {
            $example = trim((string) ($this->examples[$blank] ?? '')) ?: TemplateBlank::tryFrom($blank)?->example();

            if ($example !== null) {
                $examples[$blank] = $example;
            }
        }

        return $examples;
    }

    /**
     * Its columns on a version.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        return [
            'category' => $this->category,
            'header_type' => $this->headerType,
            'header_text' => $this->headerText,
            'header_image' => $this->headerImage,
            'body' => $this->body,
            'footer' => $this->footer,
            'buttons' => array_map(fn (TemplateButton $button): array => $button->toArray(), $this->buttons),
            'examples' => $this->reviewExamples(),
        ];
    }
}
