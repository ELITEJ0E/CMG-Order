<?php

namespace App\Broadcasting\Whatsapp;

use RuntimeException;

/**
 * A template was not saved, or not submitted, and why, by the field each reason is about.
 */
final class TemplateRefused extends RuntimeException
{
    /**
     * @param  list<array{field: string, message: string}>  $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct($problems[0]['message'] ?? 'The template was refused.');
    }

    public static function because(string $field, string $message): self
    {
        return new self([['field' => $field, 'message' => $message]]);
    }

    /**
     * The first reason for each field, as a form shows them.
     *
     * @return array<string, string>
     */
    public function errors(): array
    {
        $errors = [];

        foreach ($this->problems as $problem) {
            $errors[$problem['field']] ??= $problem['message'];
        }

        return $errors;
    }
}
