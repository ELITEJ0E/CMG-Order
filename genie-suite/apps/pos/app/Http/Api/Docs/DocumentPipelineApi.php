<?php

namespace App\Http\Api\Docs;

/**
 * The pipeline API's sign-in in its document (B13): the data pipeline's token and the Tenant it names.
 */
final class DocumentPipelineApi extends DocumentServiceApi
{
    protected function caller(): string
    {
        return 'the data pipeline';
    }
}
