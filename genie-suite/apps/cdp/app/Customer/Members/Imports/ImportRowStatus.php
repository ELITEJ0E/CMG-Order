<?php

namespace App\Customer\Members\Imports;

/**
 * A row of an imported file: read and waiting to be applied (valid), held back with its reason, or applied (taken).
 */
enum ImportRowStatus: string
{
    case Valid = 'valid';
    case Held = 'held';
    case Taken = 'taken';
}
