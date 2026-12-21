<?php

namespace App\Customer\Pos\Http;

use App\Customer\Api\DocumentServiceApi;

/**
 * Documents the `api` middleware group on every Genie POS API operation.
 */
final class DocumentPosApi extends DocumentServiceApi
{
    protected function caller(): string
    {
        return 'Genie POS';
    }
}
