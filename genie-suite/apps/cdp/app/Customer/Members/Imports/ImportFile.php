<?php

namespace App\Customer\Members\Imports;

use Generator;

/**
 * A CSV file of Import Members, read as text. Spreadsheets save CSV in several encodings: UTF-8 with or without a
 * byte-order mark, UTF-16 behind its mark ("Unicode text"), or Windows-1252 (Excel's "CSV" on Windows); each is read
 * into UTF-8. The first row is the header; blank rows are skipped. A row's line is its place in the file, the header
 * being 1, as a spreadsheet numbers it.
 */
final class ImportFile
{
    /** The largest file accepted, in kilobytes (the prototype's "CSV up to 20 MB"). */
    public const int MAX_KILOBYTES = 20 * 1024;

    private function __construct(public readonly string $contents) {}

    public static function fromBytes(string $bytes): self
    {
        $text = match (true) {
            str_starts_with($bytes, "\xEF\xBB\xBF") => substr($bytes, 3),
            str_starts_with($bytes, "\xFF\xFE") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($bytes, "\xFE\xFF") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($bytes, 'UTF-8') => $bytes,
            default => mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'),
        };

        // A NUL is never part of a value, and the database's text cannot hold one.
        return new self(str_replace("\0", '', $text));
    }

    /**
     * The file's rows with their lines, the header first; each cell trimmed.
     *
     * @return Generator<int, list<string>>
     */
    public function rows(): Generator
    {
        foreach ($this->rowsFrom(0, 0) as $line => [$cells]) {
            yield $line => $cells;
        }
    }

    /**
     * The rows from a byte offset on, the row before it being line `$line`; each with where the next row starts, so a
     * large file is read a part at a time (MemberImportRun).
     *
     * @return Generator<int, array{list<string>, int}>
     */
    public function rowsFrom(int $offset, int $line): Generator
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $this->contents);
        fseek($stream, $offset);

        try {
            while (($cells = fgetcsv($stream, escape: '')) !== false) {
                $line++;
                $cells = array_map(fn (?string $cell): string => self::cell((string) $cell), $cells);

                if (implode('', $cells) === '') {
                    continue;
                }

                yield $line => [$cells, (int) ftell($stream)];
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * A cell for a spreadsheet: one that starts as a formula would (=, +, -, @) gets an apostrophe before it, so Excel
     * shows it as text rather than running it (CSV injection, OWASP). The held rows' file is written so.
     */
    public static function forSpreadsheet(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'{$cell}" : $cell;
    }

    /** A cell trimmed, without the apostrophe `forSpreadsheet` put before it: a held file imports again as it was. */
    private static function cell(string $cell): string
    {
        $cell = trim($cell);

        return preg_match("/^'[=+\-@]/", $cell) === 1 ? substr($cell, 1) : $cell;
    }

    /**
     * The header, the first row under it, and how many rows there are under it: what Check & Import shows.
     *
     * @return array{header: list<string>, sample: list<string>, rows: int}
     */
    public function summary(): array
    {
        $header = null;
        $sample = [];
        $rows = 0;

        foreach ($this->rows() as $cells) {
            if ($header === null) {
                $header = $cells;

                continue;
            }

            if ($rows === 0) {
                $sample = $cells;
            }

            $rows++;
        }

        return ['header' => $header ?? [], 'sample' => $sample, 'rows' => $rows];
    }
}
