<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessPolicy;
use Genie\Shared\Enums\PolicyType;
use Genie\Shared\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;

/**
 * Public policy pages for the mini program (Terms, Privacy, Refund, Shipping).
 * Returns the sanitized HTML content OR the external URL, depending on which
 * source the owner picked in the portal. 404 when the policy isn't set up.
 */
class PolicyController extends Controller
{
    public function show(string $business, string $policy): JsonResponse
    {
        $type = PolicyType::fromSlug($policy);
        abort_if($type === null, 404);

        $model = Business::query()->where('slug', $business)->firstOrFail();

        /** @var BusinessPolicy|null $record */
        $record = $model->policies()->where('type', $type->value)->first();
        abort_if($record === null || ! $record->isVisible(), 404);

        $isUrl = $record->mode === BusinessPolicy::MODE_URL;

        return response()->json([
            'data' => [
                'type' => $type->value,
                'slug' => $type->slug(),
                'label' => $type->label(),
                'mode' => $record->mode,
                'url' => $isUrl ? $record->url : null,
                'content' => $isUrl ? null : HtmlSanitizer::clean($record->content),
                'updated_at' => $record->updated_at?->toIso8601String(),
            ],
        ]);
    }
}
