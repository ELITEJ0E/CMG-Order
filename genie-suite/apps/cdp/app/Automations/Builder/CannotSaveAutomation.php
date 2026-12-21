<?php

namespace App\Automations\Builder;

use RuntimeException;

/**
 * Why the builder could not turn an Automation on or save it, in staff's words, and the field to show it on.
 */
final class CannotSaveAutomation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'trigger')
    {
        parent::__construct($message);
    }
}
