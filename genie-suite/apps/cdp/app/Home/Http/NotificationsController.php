<?php

namespace App\Home\Http;

use App\Home\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The top bar's notifications (CDP prototype v1.1 `wireBell`): the alerts and whether any is unread, for the bell's
 * dot and its panel; and the alerts the person saw when they opened it.
 */
final class NotificationsController
{
    public function index(Request $request, Notifications $notifications): JsonResponse
    {
        $alerts = $notifications->current();

        return response()->json(['items' => $alerts, 'unread' => $notifications->unread($request->user()->id, $alerts)]);
    }

    public function read(Request $request, Notifications $notifications): Response
    {
        $validated = $request->validate([
            'ids' => ['present', 'array', 'max:'.Notifications::MAX_SEEN],
            'ids.*' => ['string', 'max:100'],
        ]);
        $notifications->read($request->user()->id, $validated['ids']);

        return response()->noContent();
    }
}
