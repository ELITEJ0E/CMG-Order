<?php

namespace App\Http\Api\Docs;

/**
 * The admin API's sign-in in its document: the Back Office's token and the Tenant it names.
 */
final class DocumentAdminApi extends DocumentServiceApi
{
    protected function caller(): string
    {
        return 'the Back Office';
    }
}
