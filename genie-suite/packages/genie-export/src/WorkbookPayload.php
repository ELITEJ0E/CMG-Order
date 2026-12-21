<?php

namespace Genie\Export;

use Illuminate\Validation\ValidationException;

/**
 * What the page sends for its Excel export (step 13): the page's title, the
 * lines saying what was exported, and each card with the sections it shows,
 * every cell as the page printed it (a number with the Excel format that
 * prints it so, or text). Read strictly and within bounds: it is written
 * into a file as it comes.
 *
 * @phpstan-type Cell array{value: int|float|string|null, format: ?string, bold: bool}
 * @phpstan-type Section array{title: ?string, columns: list<string>, rows: list<list<Cell>>}
 * @phpstan-type Card array{title: string, sections: list<Section>}
 */
final readonly class WorkbookPayload
{
    /**
     * The most cells a workbook's sections carry, all cards together: well
     * past a full page (My Dashboard's sixteen cards over a year send about
     * 8,000), and within a request's memory, at roughly 1 KB a cell read.
     */
    public const MAX_CELLS = 50_000;

    private const MAX_CARDS = 120;

    private const MAX_SECTIONS = 30;

    private const MAX_COLUMNS = 80;

    private const MAX_TEXT = 1000;

    private const MAX_FORMAT = 120;

    /**
     * @param  list<array{label: string, value: string}>  $about
     * @param  list<Card>  $cards
     */
    private function __construct(
        public string $title,
        public array $about,
        public array $cards,
    ) {}

    /**
     * @throws ValidationException when it is not the shape the page sends
     */
    public static function fromArray(array $input): self
    {
        $cells = 0;
        $title = self::text($input['title'] ?? null, 'title', 200);
        $about = self::list($input['about'] ?? [], 'about', 20);
        $cards = self::list($input['cards'] ?? null, 'cards', self::MAX_CARDS);

        return new self(
            $title,
            array_map(fn ($line, int $i) => [
                'label' => self::text($line['label'] ?? null, "about.{$i}.label", 200),
                'value' => self::text($line['value'] ?? null, "about.{$i}.value", 500),
            ], $about, array_keys($about)),
            array_map(function ($card, int $c) use (&$cells) {
                $path = "cards.{$c}";
                $sections = self::list($card['sections'] ?? null, "{$path}.sections", self::MAX_SECTIONS);

                return [
                    'title' => self::text($card['title'] ?? null, "{$path}.title", 200),
                    'sections' => array_map(function ($section, int $s) use ($path, &$cells) {
                        $at = "{$path}.sections.{$s}";
                        $columns = self::list($section['columns'] ?? null, "{$at}.columns", self::MAX_COLUMNS);
                        $rows = self::list($section['rows'] ?? null, "{$at}.rows", self::MAX_CELLS);

                        return [
                            'title' => isset($section['title']) ? self::text($section['title'], "{$at}.title", 200) : null,
                            'columns' => array_map(
                                fn ($label, int $i) => $label === null ? '' : self::text($label, "{$at}.columns.{$i}", 200),
                                $columns,
                                array_keys($columns),
                            ),
                            'rows' => array_map(function ($row, int $r) use ($at, &$cells) {
                                $row = self::list($row, "{$at}.rows.{$r}", self::MAX_COLUMNS);
                                $cells += count($row);

                                if ($cells > self::MAX_CELLS) {
                                    throw self::invalid('cards', 'The cards hold more cells than an export takes.');
                                }

                                return array_map(fn ($cell, int $i) => self::cell($cell, "{$at}.rows.{$r}.{$i}"), $row, array_keys($row));
                            }, $rows, array_keys($rows)),
                        ];
                    }, $sections, array_keys($sections)),
                ];
            }, $cards, array_keys($cards)),
        );
    }

    /**
     * @return array{value: int|float|string|null, format: ?string, bold: bool}
     */
    private static function cell(mixed $cell, string $path): array
    {
        if ($cell === null) {
            return ['value' => null, 'format' => null, 'bold' => false];
        }

        if (! is_array($cell) || ! array_key_exists('value', $cell)) {
            throw self::invalid($path);
        }

        $value = $cell['value'] ?? null;
        $format = $cell['format'] ?? null;

        if (! ($value === null || is_int($value) || is_float($value) || is_string($value))
            || (is_float($value) && ! is_finite($value))
            || (is_string($value) && mb_strlen($value) > self::MAX_TEXT)) {
            throw self::invalid("{$path}.value");
        }

        // A format prints a number; on text it would mean nothing.
        if ($format !== null && (! is_string($format) || ! (is_int($value) || is_float($value))
            || mb_strlen($format) > self::MAX_FORMAT || preg_match('/[\x00-\x1F]/', $format) === 1)) {
            throw self::invalid("{$path}.format");
        }

        return ['value' => $value, 'format' => $format, 'bold' => ($cell['bold'] ?? false) === true];
    }

    private static function text(mixed $value, string $path, int $max): string
    {
        if (! is_string($value) || mb_strlen($value) > $max) {
            throw self::invalid($path);
        }

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value, string $path, int $max): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > $max) {
            throw self::invalid($path);
        }

        return $value;
    }

    private static function invalid(string $path, ?string $message = null): ValidationException
    {
        return ValidationException::withMessages([$path => $message ?? "The {$path} field is invalid."]);
    }
}
