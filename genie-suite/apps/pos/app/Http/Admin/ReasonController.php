<?php

namespace App\Http\Admin;

use App\Domain\Reason\ReasonKind;
use App\Models\Reason;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class ReasonController
{
    /**
     * The reason lists.
     *
     * Every reason, deactivated ones too, by kind and then in order; only one kind's with `kind`.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            /** Only this kind's reasons. */
            'kind' => ['sometimes', Rule::enum(ReasonKind::class)],
        ]);

        return ReasonResource::collection(Reason::query()
            ->when($data['kind'] ?? null, fn ($query, string $kind) => $query->where('kind', $kind))
            ->orderBy('kind')
            ->orderBy('sort')
            ->orderBy('text')
            ->get());
    }

    /**
     * Add a reason.
     *
     * At the end of its kind's list unless `sort` says where.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(ReasonKind::class)],
            /**
             * Unique in its kind.
             *
             * @example Customer changed mind
             */
            'text' => ['required', 'string', 'max:100', $this->uniqueText($request->input('kind'))],
            /** Lower first; after the kind's last when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);

        $data['sort'] ??= (int) Reason::query()->where('kind', $data['kind'])->max('sort') + 1;
        $reason = Reason::query()->create($data);

        return (new ReasonResource($reason->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Change a reason.
     *
     * Only the fields sent change. A record of an action keeps the text it was given, so changing the text changes no
     * history. `active: false` deactivates it as DELETE does.
     */
    public function update(Request $request, Reason $reason): ReasonResource
    {
        $data = $request->validate([
            'text' => ['sometimes', 'string', 'max:100', $this->uniqueText($reason->kind->value)->ignore($reason)],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $reason->fill($data)->save();

        return new ReasonResource($reason);
    }

    /**
     * Deactivate a reason.
     */
    public function destroy(Reason $reason): ReasonResource
    {
        $reason->fill(['active' => false])->save();

        return new ReasonResource($reason);
    }

    private function uniqueText(mixed $kind): Unique
    {
        return Rule::unique('reasons', 'text')->where('tenant_id', app(CurrentTenant::class)->id())->where('kind', is_string($kind) ? $kind : '');
    }
}
