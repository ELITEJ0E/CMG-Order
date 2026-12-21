<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Checks a real response from the consumer API against the OpenAPI document the backends are given
 * (resources/contracts/genie-mini-program-cdp/openapi.json). ContractTest keeps that document equal to what Scramble
 * generates from the code; this checks the code answers what the document says, so a backend whose fakes follow
 * the document is faking what the CDP really sends.
 */
final class ConsumerContract
{
    private const DOCUMENT_ID = 'https://cdp.genie.test/contracts/genie-mini-program-cdp/openapi.json';

    private static ?object $document = null;

    /**
     * What is wrong with the response, as the document has the operation; empty when it matches.
     *
     * @param  string  $path  the operation's path as the document has it, e.g. `/members/{member}`
     * @return list<string>
     */
    public static function errors(string $method, string $path, TestResponse $response): array
    {
        $operation = self::document()->paths->{$path}->{strtolower($method)} ?? null;

        if ($operation === null) {
            return ["The document has no {$method} {$path}."];
        }

        $status = (string) $response->status();
        $documented = $operation->responses->{$status} ?? null;

        if ($documented === null) {
            return ["{$method} {$path} answered {$status}, which the document does not list."];
        }

        $contentType = strtok((string) $response->headers->get('Content-Type'), ';');
        $schema = $documented->content->{$contentType}->schema ?? null;

        if ($schema === null) {
            return ["{$method} {$path} answered {$status} as {$contentType}, which the document does not list for it."];
        }

        $body = json_decode((string) $response->getContent(), false, 512, JSON_THROW_ON_ERROR);
        $errors = self::schemaErrors($body, $schema);

        if ($errors === [] && $contentType === 'application/problem+json' && ! str_contains($documented->description ?? '', "`{$body->code}`")) {
            $errors[] = "{$method} {$path} answered {$status} {$body->code}, which the document does not list for {$status}.";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function schemaErrors(mixed $body, object $schema): array
    {
        $validator = new Validator(max_errors: 10, stop_at_first_error: false);
        $validator->resolver()->registerRaw(self::document(), self::DOCUMENT_ID);

        // The operation's schema is a fragment of the document, so its `#/components/...` refs resolve against it.
        $result = $validator->validate($body, self::anchored($schema));

        if ($result->isValid()) {
            return [];
        }

        $errors = [];

        foreach ((new ErrorFormatter)->format($result->error()) as $pointer => $messages) {
            foreach ($messages as $message) {
                $errors[] = ($pointer === '' ? '/' : $pointer).": {$message}";
            }
        }

        return $errors;
    }

    /**
     * The schema with each local `$ref` made absolute, so it resolves inside the registered document.
     */
    private static function anchored(object $schema): object
    {
        $json = json_encode($schema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return json_decode(str_replace('"$ref":"#/', '"$ref":"'.self::DOCUMENT_ID.'#/', $json), false, 512, JSON_THROW_ON_ERROR);
    }

    private static function document(): object
    {
        return self::$document ??= json_decode(
            (string) file_get_contents(resource_path('contracts/genie-mini-program-cdp/openapi.json')),
            false,
            512,
            JSON_THROW_ON_ERROR,
        );
    }
}
