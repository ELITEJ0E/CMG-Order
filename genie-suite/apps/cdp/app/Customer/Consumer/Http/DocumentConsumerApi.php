<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Api\DocumentServiceApi;

/**
 * Documents the `consumer-api` middleware group on every consumer API operation.
 */
final class DocumentConsumerApi extends DocumentServiceApi
{
    protected function caller(): string
    {
        return 'the mini program\'s or the mobile app\'s backend';
    }

    protected function problems(): array
    {
        return [403 => ['mobile_app_not_entitled' => 'The mobile app\'s backend called for a Tenant without the mobile app.']];
    }
}
