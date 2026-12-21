<?php

namespace App\Customer\Messaging\Http;

use App\Customer\Messaging\DeliveryReports;
use App\Customer\Messaging\SmsDeliveryStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * iSMS's delivery report (slice 9, B5): a GET with `trx_id` and `dn_status`. iSMS does not sign it, so the URL set
 * in the account carries a secret token. `DELIVERED` means the telco took it (iSMS's handset reports cost extra);
 * `PENDING`, `ACCEPTED` and `SENT` say nothing new and are acknowledged without a change.
 */
final class IsmsDeliveryReportController
{
    public function __invoke(Request $request, DeliveryReports $reports): Response
    {
        $token = (string) config('cdp.sms.isms.webhook_token');

        // A 404, like any unknown URL, when the token is unset or wrong.
        abort_if($token === '' || ! hash_equals($token, (string) $request->query('token')), 404);

        $status = match (strtoupper((string) $request->query('dn_status'))) {
            'DELIVERED' => SmsDeliveryStatus::Delivered,
            'UNDELIVERED' => SmsDeliveryStatus::Failed,
            default => null,
        };
        $messageId = (string) $request->query('trx_id');

        if ($status !== null && $messageId !== '') {
            $reports->apply('isms', $messageId, $status);
        }

        // Always 200, or iSMS retries a report for a message that is not ours.
        return response('OK');
    }
}
