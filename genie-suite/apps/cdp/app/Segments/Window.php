<?php

namespace App\Segments;

/**
 * Whether a condition takes a number of days (D6).
 */
enum Window
{
    case None;

    /** No days means ever. */
    case Optional;

    case Required;
}
