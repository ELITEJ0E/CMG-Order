<?php

namespace App\Campaigns\Builder;

use RuntimeException;

/**
 * Edit or Delete Draft refused (K6c), in staff's words, with the plan's field it is about, if any.
 */
final class CannotEditCampaign extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'campaign')
    {
        parent::__construct($message);
    }
}
