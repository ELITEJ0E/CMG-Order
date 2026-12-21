<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Consumer\AppDays;
use App\Customer\Consumer\ConsumerClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts the day for the Member a backend called for by their `member_id` (HITL 14, group D2): the app's backend
 * reads or changes a signed-in Member's account, points, offers, Vouchers and phones only while they use the app.
 * Only an answered call counts, so a `member_id` the Tenant has not got writes nothing.
 */
final class RecordAppDay
{
    public function __construct(private readonly AppDays $days) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $memberId = $request->route('member');

        if ($response->isSuccessful() && is_string($memberId) && Str::isUuid($memberId)) {
            $this->days->record($memberId, ConsumerClient::of($request));
        }

        return $response;
    }
}
