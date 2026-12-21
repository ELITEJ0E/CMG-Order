<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Products belonging to a business. Always scoped by {business} so one tenant
 * can never read another tenant's catalog.
 */
class ProductController extends Controller
{
    public function index(string $business): JsonResponse
    {
        // TODO: Product::where('business_public_id', $business)->paginate()
        return response()->json([
            'data' => [],
            'meta' => ['business_id' => $business],
        ]);
    }

    public function show(string $business, string $product): JsonResponse
    {
        // TODO: scoped lookup
        return response()->json([
            'data' => ['id' => $product, 'business_id' => $business],
        ]);
    }
}
