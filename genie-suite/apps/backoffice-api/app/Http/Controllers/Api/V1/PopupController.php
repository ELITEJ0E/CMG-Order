<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Cdp\Popups;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\JsonResponse;

/**
 * The pop-up the mini program shows when a customer opens it, from the
 * business's Tenant on Genie's CDP (see App\Cdp\Popups). Public: everyone sees
 * the same. `popup` is null when there is none to show, including when the
 * business is not on the CDP or the CDP is failing: never an error, as the
 * menu waits on it.
 *
 *   GET /v1/businesses/{business}/popup
 *   200 { "data": { "popup": { id, message, colour, image, button } | null } }
 *   404 the business doesn't exist
 */
class PopupController extends Controller
{
    public function __construct(private readonly Popups $popups)
    {
    }

    public function show(string $business): JsonResponse
    {
        $model = Business::query()->where('slug', $business)->firstOrFail();

        return response()->json(['data' => ['popup' => $this->popups->current($model)]]);
    }
}
