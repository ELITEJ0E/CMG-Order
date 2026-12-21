<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Events\FeedAdvanced;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

final class BroadcastAuthController
{
    /**
     * Sign a Reverb subscription.
     *
     * Signs the device's subscription to its outlet's private channel, `private-outlet.{outletId}`, on the app's
     * Reverb server (the Pusher protocol's channel authorization). The channel nudges the device to read again:
     * `feed.advanced` (`head`, `catalog_version`) when the outlet's change feed or catalogue moves, `tables.leases`
     * when a table lease does. Any other channel is refused. Needs no `Idempotency-Key`.
     *
     * @response array{auth: string}
     */
    #[RespondsWithProblem(403, 'channel_forbidden', 'The channel is not the device\'s outlet\'s.')]
    public function __invoke(Request $request, CurrentDevice $device): JsonResponse
    {
        $data = $request->validate([
            /**
             * The connection's socket ID, as Reverb gave it.
             *
             * @example 123456.7890123
             */
            'socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/'],
            /**
             * The channel to subscribe to: the device's outlet's.
             *
             * @example private-outlet.0193a000-0000-7000-8000-000000000001
             */
            'channel_name' => ['required', 'string', 'max:200'],
        ]);

        if ($data['channel_name'] !== 'private-'.FeedAdvanced::channel($device->get()->outlet_id)) {
            throw new ApiProblem(403, 'channel_forbidden', 'A device subscribes to its own outlet\'s channel only.');
        }

        $signed = Broadcast::connection('reverb')->getPusher()->authorizeChannel($data['channel_name'], $data['socket_id']);

        return new JsonResponse(['auth' => json_decode($signed, true, flags: JSON_THROW_ON_ERROR)['auth']]);
    }
}
