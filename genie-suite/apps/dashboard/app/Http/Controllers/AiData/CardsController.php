<?php

namespace App\Http\Controllers\AiData;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizeAiDataGrant;
use App\Services\AiData\Cards\AiCards;
use App\Services\AiData\Cards\CardFilters;
use App\Services\AiData\Cards\CardParams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The cards the AI Engine reads (ADR-042, plan stage 3): one card, or a
 * batch under one set of filters. The Tenant and its plan are the grant's;
 * the figures are the Dashboard's own, written through each card's Shape.
 */
final class CardsController extends Controller
{
    public function __construct(private readonly AiCards $cards) {}

    public function show(Request $request, string $card): JsonResponse
    {
        $grant = AuthorizeAiDataGrant::grant($request);
        $tenantId = $grant->tenant_id;
        $definition = $this->cards->card($card, $grant->hasCdp());
        $query = $request->query();

        $params = CardParams::from(
            array_diff_key($query, array_flip(CardFilters::KEYS)),
            $definition->kind,
            $this->cards->shape($definition)->hasRows(),
            allowed: CardFilters::KEYS,
        );
        $filters = CardFilters::from(array_intersect_key($query, array_flip(CardFilters::KEYS)), $tenantId);

        return response()->json($this->cards->read($tenantId, $filters, [['card' => $definition, 'params' => $params]])[0]);
    }

    public function batch(Request $request): JsonResponse
    {
        $grant = AuthorizeAiDataGrant::grant($request);
        $tenantId = $grant->tenant_id;
        $body = $request->json()->all();
        $unknown = array_diff(array_keys($body), [...CardFilters::KEYS, 'cards']);

        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys(
                array_values($unknown),
                'The batch takes no such key. It takes: '.implode(', ', [...CardFilters::KEYS, 'cards']).'.',
            ));
        }

        $request->validate([
            'cards' => ['required', 'array', 'list', 'min:1', 'max:'.AiCards::MAX_BATCH],
            'cards.*' => ['array'],
            'cards.*.card' => ['required', 'string'],
            'cards.*.params' => ['nullable', 'array'],
        ]);

        $asks = [];

        foreach ($body['cards'] as $index => $ask) {
            // A card the plan lacks makes the whole batch a 403, as the card alone would be.
            $definition = $this->cards->card($ask['card'], $grant->hasCdp());

            try {
                $params = CardParams::from($ask['params'] ?? [], $definition->kind, $this->cards->shape($definition)->hasRows());
            } catch (ValidationException $invalid) {
                throw ValidationException::withMessages(collect($invalid->errors())
                    ->mapWithKeys(fn (array $messages, string $key): array => ["cards.{$index}.params.{$key}" => $messages])
                    ->all());
            }

            $asks[] = ['card' => $definition, 'params' => $params];
        }

        $filters = CardFilters::from(array_intersect_key($body, array_flip(CardFilters::KEYS)), $tenantId);

        return response()->json(['cards' => $this->cards->read($tenantId, $filters, $asks)]);
    }
}
