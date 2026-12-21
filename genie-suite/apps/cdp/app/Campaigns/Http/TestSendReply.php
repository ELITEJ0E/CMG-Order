<?php

namespace App\Campaigns\Http;

use App\Campaigns\CannotSendBroadcast;
use App\Customer\Messaging\TestNotSent;
use App\Customer\Messaging\TestSends;
use App\Customer\Messaging\TooManyTests;
use Closure;
use Illuminate\Http\RedirectResponse;

/**
 * What staff are told after a test send, from the Broadcast form or an SMS Template (slice 9c, D16; K2e): a toast with how
 * many went and why any did not, or an error when none went.
 */
final class TestSendReply
{
    /**
     * @param  Closure(): list<array{phone: string, channel: 'whatsapp'|'sms'|'push', sent: bool, reason: string|null}>  $send
     */
    public static function to(Closure $send): RedirectResponse
    {
        try {
            $results = $send();
        } catch (CannotSendBroadcast|TestNotSent $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (TooManyTests $exception) {
            return back()->with('error', trans_choice(
                'You have sent :limit tests this hour. Try again in :minutes minute.|You have sent :limit tests this hour. Try again in :minutes minutes.',
                $minutes = (int) ceil($exception->retryAfterSeconds / 60),
                ['limit' => TestSends::PER_HOUR, 'minutes' => $minutes],
            ));
        }

        $failed = array_values(array_filter($results, fn (array $result): bool => ! $result['sent']));
        $reasons = implode(' ', array_map(fn (array $result): string => __(':phone, :channel: :reason', [
            'phone' => $result['phone'],
            'channel' => match ($result['channel']) {
                'push' => __('push'),
                'whatsapp' => __('WhatsApp'),
                'sms' => __('SMS'),
            },
            'reason' => $result['reason'],
        ]), $failed));

        if (count($failed) === count($results)) {
            return back()->with('error', __('The test was not sent. :reasons', ['reasons' => $reasons]));
        }

        $sent = count($results) - count($failed);

        return back()->with('toast', CampaignsController::toast(
            trans_choice('Test sent: :count message to your test phones.|Test sent: :count messages to your test phones.', $sent, ['count' => $sent]),
            $failed === [] ? null : __('Not sent: :reasons', ['reasons' => $reasons]),
        ));
    }
}
