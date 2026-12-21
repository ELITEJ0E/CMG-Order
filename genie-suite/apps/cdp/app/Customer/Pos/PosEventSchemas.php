<?php

namespace App\Customer\Pos;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * The JSON Schemas of the Genie POS events, from resources/contracts/genie-pos-cdp/events: the files the POS team
 * reviews are the ones intake checks against, so the contract and the code cannot drift (slice 5, D5).
 */
final class PosEventSchemas
{
    /**
     * The event types and versions the CDP takes. Once a v2 exists, v1 stays for the deprecation window (§9).
     *
     * @var array<string, list<int>>
     */
    public const SUPPORTED = [
        'OrderCompleted' => [1],
        'OrderVoided' => [1],
        'OrderRefunded' => [1],
    ];

    private readonly Validator $validator;

    /** @var array<string, object> */
    private array $schemas = [];

    public function __construct()
    {
        $this->validator = new Validator(max_errors: 10, stop_at_first_error: false);
    }

    public static function directory(): string
    {
        return resource_path('contracts/genie-pos-cdp/events');
    }

    public function supports(string $type, int $version): bool
    {
        return in_array($version, self::SUPPORTED[$type] ?? [], true);
    }

    /**
     * A schema file, decoded with JSON objects as arrays: for the API's docs (DocumentPosEvents).
     *
     * @return array<string, mixed>
     */
    public function document(string $file): array
    {
        return json_decode((string) file_get_contents(self::directory().'/'.$file), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * What is wrong with an event's envelope, by JSON pointer; empty when it is valid.
     *
     * @param  mixed  $event  decoded with objects for JSON objects, as json_decode() does by default
     * @return array<string, list<string>>
     */
    public function envelopeErrors(mixed $event): array
    {
        return $this->errors($event, 'envelope.schema.json', '');
    }

    /**
     * What is wrong with an event's `data`, by JSON pointer from the event; empty when it is valid.
     *
     * @return array<string, list<string>>
     */
    public function dataErrors(string $type, int $version, mixed $data): array
    {
        return $this->errors($data, "{$type}.v{$version}.schema.json", '/data');
    }

    /**
     * @return array<string, list<string>>
     */
    private function errors(mixed $value, string $file, string $prefix): array
    {
        $error = $this->validator->validate($value, $this->schema($file))->error();

        if ($error === null) {
            return [];
        }

        $errors = [];

        foreach ((new ErrorFormatter)->format($error) as $pointer => $messages) {
            $errors[$prefix.($pointer === '/' ? '' : $pointer) ?: '/'] = array_values($messages);
        }

        return $errors;
    }

    private function schema(string $file): object
    {
        return $this->schemas[$file] ??= json_decode((string) file_get_contents(self::directory().'/'.$file), false, 512, JSON_THROW_ON_ERROR);
    }
}
