<?php

namespace Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;

/**
 * The pipeline API's contract (B13, resources/contracts/pipeline): its documents' JSON Schemas and example pages. The
 * documents the API serves and the example pages the data pipeline's fake POS serves are held to the same schemas.
 */
final class PipelineContract
{
    private const BASE = 'https://pos.genie.test/contracts/pipeline/';

    /** Each resource of the API, by its key in a page, with its document's schema. */
    public const RESOURCES = [
        'outlets' => 'outlet',
        'categories' => 'category',
        'items' => 'item',
        'orders' => 'order',
        'refunds' => 'refund',
    ];

    /** Keys no order or refund may have at any depth: personal data stays in the POS and the CDP. */
    public const PERSONAL = ['member', 'member_id', 'phone', 'email', 'first_name', 'note', 'staff_id', 'table_id', 'consent'];

    public static function folder(): string
    {
        return dirname(__DIR__, 2).'/resources/contracts/pipeline';
    }

    /**
     * What is wrong with the document against its schema (`order`, `refund`...), as JSON paths: none when it is valid.
     *
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function errors(string $schema, array $document): array
    {
        $validator = new Validator(max_errors: 10, stop_at_first_error: false);
        $validator->resolver()->registerPrefix(self::BASE, self::folder().'/');
        $result = $validator->validate(json_decode(json_encode($document, JSON_THROW_ON_ERROR)), self::BASE."{$schema}.schema.json");

        return $result->isValid() ? [] : array_keys((new ErrorFormatter)->format($result->error()));
    }

    /**
     * Asserts a page as the API answers it: `{<resource>: [...], cursor, has_more}`, each document valid (and each order
     * and refund free of personal data).
     *
     * @param  array<string, mixed>  $page
     */
    public static function assertPage(string $resource, array $page): void
    {
        Assert::assertSame([$resource, 'cursor', 'has_more'], array_keys($page), "A {$resource} page has its documents, a cursor and has_more.");
        Assert::assertIsString($page['cursor']);
        Assert::assertIsBool($page['has_more']);
        Assert::assertIsList($page[$resource]);

        foreach ($page[$resource] as $document) {
            self::assertDocument(self::RESOURCES[$resource], $document);
        }
    }

    /** @param  array<string, mixed>  $document */
    public static function assertDocument(string $schema, array $document): void
    {
        Assert::assertSame([], self::errors($schema, $document), "Not a valid {$schema}: ".json_encode($document));
        if (in_array($schema, ['order', 'refund'], true)) {
            Assert::assertSame([], self::personalKeys($document), "A {$schema} carries personal data.");
        }
    }

    /**
     * The keys of PERSONAL found anywhere in the value.
     *
     * @return list<string>
     */
    public static function personalKeys(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $found = [];
        foreach ($value as $key => $child) {
            if (is_string($key) && in_array($key, self::PERSONAL, true)) {
                $found[] = $key;
            }
            array_push($found, ...self::personalKeys($child));
        }

        return array_values(array_unique($found));
    }

    /**
     * An example page, decoded.
     *
     * @return array<string, mixed>
     */
    public static function example(string $resource): array
    {
        return json_decode((string) file_get_contents(self::folder()."/examples/{$resource}.json"), true, flags: JSON_THROW_ON_ERROR);
    }
}
