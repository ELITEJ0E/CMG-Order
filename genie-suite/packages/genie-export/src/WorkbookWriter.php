<?php

namespace Genie\Export;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The page's Excel export (HITL 2 a, F9, step 13): a sheet per card, in the
 * page's order, then a last sheet saying what was exported. A card's sheet is
 * what it shows, as the page sent it: its sections, every figure a number
 * printed as the card prints it, a graph's data points and a table's rows
 * (the user, 18 Nov: data points only; the mart rows behind them are in the
 * backlog). It runs on the `exports` queue (BuildWorkbook).
 *
 * A sheet cannot reach Excel's row limit: the payload holds at most
 * WorkbookPayload::MAX_CELLS cells.
 *
 * Every text is written as text, never read as a formula: an outlet named
 * "=…" stays a name.
 */
final class WorkbookWriter
{
    private const TEXT_WIDTH = 24;

    private const NUMBER_WIDTH = 14;

    /** @var array<string, Style> */
    private array $styles = [];

    /**
     * Write the workbook to `$path`: a sheet per card, in the page's order,
     * then the About sheet, which says what was exported (the user, 18 Nov:
     * the cards first). About keeps its name before any card's.
     */
    public function write(string $path, WorkbookPayload $payload, string $aboutSheet): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $names = self::sheetNames([$aboutSheet, ...array_map(fn (array $card) => $card['title'], $payload->cards)]);

        try {
            // The writer opens on one sheet: the first card's, or About's.
            foreach ($payload->cards as $index => $card) {
                if ($index > 0) {
                    $writer->addNewSheetAndMakeItCurrent();
                }

                $this->card($writer, $names[$index + 1], $card);
            }

            if ($payload->cards !== []) {
                $writer->addNewSheetAndMakeItCurrent();
            }

            $this->about($writer, $names[0], $payload);
        } finally {
            $writer->close();
        }
    }

    /**
     * Excel's sheet names: at most 31 characters, none of `\ / ? * [ ] :`,
     * no quote at either end, unique without regard to case.
     *
     * @param  list<string>  $titles
     * @return list<string>
     */
    public static function sheetNames(array $titles): array
    {
        $taken = [];
        $names = [];

        foreach ($titles as $title) {
            $base = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $title)));
            $base = trim($base, "' ") ?: 'Sheet';
            $name = rtrim(mb_substr($base, 0, 31));

            for ($n = 2; isset($taken[mb_strtolower($name)]); $n++) {
                $tag = " ({$n})";
                $name = rtrim(mb_substr($base, 0, 31 - mb_strlen($tag))).$tag;
            }

            $taken[mb_strtolower($name)] = true;
            $names[] = $name;
        }

        return $names;
    }

    private function about(Writer $writer, string $name, WorkbookPayload $payload): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName($name);
        $sheet->setColumnWidth(self::TEXT_WIDTH, 1);
        $sheet->setColumnWidth(48, 2);

        $this->add($writer, [$this->text($payload->title, bold: true)]);
        $this->add($writer, []);

        foreach ($payload->about as $line) {
            $this->add($writer, [$this->text($line['label'], bold: true), $this->text($line['value'])]);
        }
    }

    /**
     * @param  array{title: string, sections: list<array{title: ?string, columns: list<string>, rows: list<list<array{value: int|float|string|null, format: ?string, bold: bool}>>}>}  $card
     */
    private function card(Writer $writer, string $name, array $card): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName($name);

        // Widths go before the first row.
        foreach ($this->widths($card['sections']) as $column => $width) {
            $sheet->setColumnWidth($width, $column + 1);
        }

        $this->add($writer, [$this->text($card['title'], bold: true)]);

        foreach ($card['sections'] as $section) {
            $this->add($writer, []);

            if ($section['title'] !== null && $section['title'] !== '') {
                $this->add($writer, [$this->text($section['title'], bold: true)]);
            }

            $this->add($writer, array_map(fn (string $label) => $this->text($label, bold: true), $section['columns']));

            foreach ($section['rows'] as $row) {
                $this->add($writer, array_map(fn (array $cell) => $this->sent($cell), $row));
            }
        }
    }

    /**
     * @param  list<array{title: ?string, columns: list<string>, rows: list<list<array{value: int|float|string|null, format: ?string, bold: bool}>>}>  $sections
     * @return array<int, float>
     */
    private function widths(array $sections): array
    {
        $widths = [];
        $fit = function (int $column, int $length) use (&$widths) {
            $widths[$column] = max($widths[$column] ?? 8, min(60, $length + 2));
        };

        foreach ($sections as $section) {
            foreach ($section['columns'] as $i => $label) {
                $fit($i, mb_strlen($label));
            }

            foreach ($section['rows'] as $row) {
                foreach ($row as $i => $cell) {
                    $fit($i, is_string($cell['value']) ? mb_strlen($cell['value']) : (is_numeric($cell['value']) ? self::NUMBER_WIDTH : 0));
                }
            }
        }

        return $widths;
    }

    /**
     * @param  list<Cell>  $cells
     */
    private function add(Writer $writer, array $cells): void
    {
        $writer->addRow(new Row($cells));
    }

    /**
     * @param  array{value: int|float|string|null, format: ?string, bold: bool}  $cell
     */
    private function sent(array $cell): Cell
    {
        $value = $cell['value'];

        if ($value === null) {
            return new EmptyCell(null);
        }

        if (is_string($value)) {
            return $this->text($value, $cell['bold']);
        }

        return new NumericCell($value, $this->style($cell['format'], $cell['bold']));
    }

    private function text(string $value, bool $bold = false): Cell
    {
        return $value === '' ? new EmptyCell(null) : new StringCell($value, $bold ? $this->style(null, true) : null);
    }

    private function style(?string $format, bool $bold = false): Style
    {
        $key = ($format ?? '').'|'.($bold ? 'b' : '');

        return $this->styles[$key] ??= (function () use ($format, $bold) {
            $style = new Style;

            if ($format !== null) {
                $style = $style->withFormat($format);
            }

            return $bold ? $style->withFontBold(true) : $style;
        })();
    }
}
