<?php

namespace Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * The CDP's side of the POS's contract, read in place from apps/cdp (its genie-pos-cdp folder): the event schemas
 * and the OpenAPI document of its POS API. The POS's events and FakeCdp's answers are held to them, so neither can
 * drift from what the CDP takes and gives.
 */
final class CdpContract
{
    private const BASE = 'https://cdp.genie.test/genie-pos-cdp/';

    public static function folder(): string
    {
        $folder = realpath(__DIR__.'/../../../cdp/resources/contracts/genie-pos-cdp');
        if ($folder === false || ! is_file($folder.'/openapi.json')) {
            throw new RuntimeException('The CDP\'s contract is not beside the POS: expected apps/cdp/resources/contracts/genie-pos-cdp, read in place by the POS\'s tests.');
        }

        return $folder;
    }

    /**
     * What is wrong with the event, its envelope and its data, as JSON paths: none when the CDP takes it.
     *
     * @param  array<string, mixed>  $event
     * @return list<string>
     */
    public static function eventErrors(array $event): array
    {
        $errors = self::errors($event, self::BASE.'events/envelope.schema.json');
        $schema = "events/{$event['event_type']}.v{$event['event_version']}.schema.json";
        if (! is_file(self::folder().'/'.$schema)) {
            return [...$errors, "no schema {$schema}"];
        }

        return [...$errors, ...array_map(fn (string $path) => "data{$path}", self::errors($event['data'], self::BASE.$schema))];
    }

    /** @param  array<string, mixed>  $event */
    public static function assertEvent(array $event): void
    {
        Assert::assertSame([], self::eventErrors($event), "The CDP would reject the {$event['event_type']}: ".json_encode($event['data']));
    }

    /**
     * What is wrong with the value against a schema of the CDP's openapi.json (MemberResource, Problem...).
     *
     * @return list<string>
     */
    public static function componentErrors(string $component, mixed $value): array
    {
        return self::errors($value, self::BASE.'openapi.json#/components/schemas/'.$component);
    }

    /**
     * What is wrong with the value against the schema at the JSON pointer into the CDP's openapi.json.
     *
     * @return list<string>
     */
    public static function openApiErrors(string $pointer, mixed $value): array
    {
        return self::errors($value, self::BASE.'openapi.json#'.$pointer);
    }

    /**
     * What is wrong with the value against the schema at the URI.
     *
     * @return list<string>
     */
    private static function errors(mixed $value, string $uri): array
    {
        $validator = new Validator(max_errors: 10, stop_at_first_error: false);
        $validator->resolver()->registerPrefix(self::BASE, self::folder().'/');
        $result = $validator->validate(json_decode(json_encode($value, JSON_THROW_ON_ERROR)), $uri);

        return $result->isValid() ? [] : array_keys((new ErrorFormatter)->format($result->error()));
    }
}
