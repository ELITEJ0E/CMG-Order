<?php

namespace App\Data\Ask;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Beely's answer as the AI Engine structures it (/ask `answer`,
 * StructuredAnswer), stored with its reply. A card has a Point, two or three
 * reasons, the outlets and items it names, and an either/or follow-up; a
 * quick reply has only its text.
 */
#[TypeScript(location: ['Ask'])]
class AskAnswerData extends Data
{
    public function __construct(
        public readonly AnswerKind $kind,
        public readonly ?AnswerStatus $status,
        /** The sentence that answers the question (a card). */
        public readonly ?string $point,
        /** The reply's text (a quick reply). */
        public readonly ?string $text,
        /** @var list<string> */
        public readonly array $why,
        /** @var list<AnswerEvidenceData> */
        public readonly array $evidence,
        public readonly ?AnswerFollowUpData $followUp,
    ) {}

    /**
     * The engine's `answer`, or null when it sends none or one with nothing
     * to show. Anything malformed inside it is left out, not refused: a
     * reason that isn't text, evidence that isn't an outlet or product, a
     * follow-up without its two choices.
     *
     * Not `from…`: laravel-data would take that for a magic creator and read
     * a stored answer with it.
     */
    public static function parseEngine(mixed $answer): ?self
    {
        if (! is_array($answer)) {
            return null;
        }

        $kind = AnswerKind::tryFrom(is_string($answer['kind'] ?? null) ? $answer['kind'] : '');
        $point = self::filledString($answer['point'] ?? null);
        $text = self::filledString($answer['text'] ?? null);

        if ($kind === null || ($point === null && $text === null)) {
            return null;
        }

        return new self(
            kind: $kind,
            status: AnswerStatus::tryFrom(is_string($answer['status'] ?? null) ? $answer['status'] : ''),
            point: $point,
            text: $text,
            why: self::reasons($answer['why'] ?? null),
            evidence: self::evidence($answer['evidence'] ?? null),
            followUp: self::followUp($answer['follow_up'] ?? null),
        );
    }

    /**
     * The answer as plain text: the reply's text, or the Point and its
     * reasons as a list. It is the reply's content wherever the card isn't
     * drawn.
     */
    public function plainText(): string
    {
        if ($this->kind === AnswerKind::Quick || $this->point === null) {
            return (string) ($this->text ?? $this->point);
        }

        $lines = array_map(fn (string $reason): string => "- {$reason}", $this->why);

        return $lines === [] ? $this->point : $this->point."\n\n".implode("\n", $lines);
    }

    /**
     * @param  list<AnswerEvidenceData>  $evidence
     */
    public function withEvidence(array $evidence): self
    {
        return new self($this->kind, $this->status, $this->point, $this->text, $this->why, $evidence, $this->followUp);
    }

    private static function filledString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return list<string>
     */
    private static function reasons(mixed $why): array
    {
        if (! is_array($why)) {
            return [];
        }

        return array_values(array_filter(array_map(self::filledString(...), $why)));
    }

    /**
     * @return list<AnswerEvidenceData>
     */
    private static function evidence(mixed $evidence): array
    {
        if (! is_array($evidence)) {
            return [];
        }

        $items = [];

        foreach ($evidence as $item) {
            $kind = EvidenceKind::fromEngine(is_array($item) ? ($item['type'] ?? null) : null);
            $name = self::filledString(is_array($item) ? ($item['name'] ?? null) : null);

            if ($kind !== null && $name !== null) {
                $items[] = new AnswerEvidenceData($kind, $name, self::filledString($item['value'] ?? null), key: null);
            }
        }

        return $items;
    }

    private static function followUp(mixed $followUp): ?AnswerFollowUpData
    {
        if (! is_array($followUp)) {
            return null;
        }

        $question = self::filledString($followUp['question'] ?? null);
        $options = self::reasons($followUp['options'] ?? null);

        return $question !== null && count($options) === 2 ? new AnswerFollowUpData($question, $options) : null;
    }
}
