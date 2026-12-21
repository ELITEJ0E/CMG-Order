<?php

namespace App\Messaging;

/**
 * What fills one blank: its source, the text when that is fixed, and what a Member without a value gets instead.
 * Meta refuses an empty value, so there is always one.
 */
final readonly class Fill
{
    public function __construct(public FillSource $source, public string $fallback, public ?string $text = null) {}

    /**
     * @param  array{source: string, fallback?: string|null, text?: string|null}  $fill
     */
    public static function fromArray(array $fill): self
    {
        return new self(FillSource::from($fill['source']), (string) ($fill['fallback'] ?? ''), $fill['text'] ?? null);
    }

    /**
     * @return array{source: string, fallback: string, text?: string}
     */
    public function toArray(): array
    {
        return ['source' => $this->source->value, 'fallback' => $this->fallback] + ($this->text === null ? [] : ['text' => $this->text]);
    }

    /**
     * The value to send: the Member's own, as Meta takes it (one line, no long runs of spaces), or the fallback.
     */
    public function value(?string $own): string
    {
        $value = $this->source === FillSource::Text ? $this->text : $own;
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        if ($value !== '') {
            return $value;
        }

        // "0" is a value: a points balance's fallback.
        $fallback = trim($this->fallback);

        return $fallback !== '' ? $fallback : '-';
    }
}
