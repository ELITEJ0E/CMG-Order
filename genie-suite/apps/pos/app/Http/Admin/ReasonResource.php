<?php

namespace App\Http\Admin;

use App\Http\Api\Timestamp;
use App\Models\Reason;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reason
 */
final class ReasonResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @format uuid */
            'id' => $this->id,
            /** The action it is a reason for. */
            'kind' => $this->kind,
            /** @example Customer changed mind */
            'text' => $this->text,
            /** Lower first, in its kind. */
            'sort' => $this->sort,
            /** False once deactivated: it is offered no more. */
            'active' => $this->active,
            /** @format date-time */
            'created_at' => Timestamp::format($this->created_at),
            /** @format date-time */
            'updated_at' => Timestamp::format($this->updated_at),
        ];
    }
}
