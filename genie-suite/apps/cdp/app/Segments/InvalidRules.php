<?php

namespace App\Segments;

use InvalidArgumentException;

/**
 * Rules that do not fit the catalogue, with a message for each path that is wrong.
 */
final class InvalidRules extends InvalidArgumentException
{
    /**
     * @param  array<string, string>  $errors  by path, such as `all.1.any.0.value`
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid Segment rules: '.json_encode($errors));
    }
}
