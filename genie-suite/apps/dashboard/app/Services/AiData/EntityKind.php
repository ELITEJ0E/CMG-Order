<?php

namespace App\Services\AiData;

/**
 * The kinds of entity the AI Engine sees only as Mask Tokens: the prefix
 * of each token.
 */
enum EntityKind: string
{
    case Outlet = 'outlet';
    case Product = 'product';
}
