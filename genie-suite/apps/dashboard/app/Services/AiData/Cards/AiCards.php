<?php

namespace App\Services\AiData\Cards;

use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardId;
use App\Data\Shared\Coverage;
use App\Services\AiData\MaskToken;
use App\Services\AiData\Shapes\Shape;
use App\Services\AiData\Shapes\Writing;
use App\Services\Cards\CardRegistry;
use App\Services\Cards\CardResolver;
use App\Services\Dashboard\Watermark;
use App\Services\Sync\TenantSync;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cards as the AI Engine reads them (ADR-042, plan stage 3): each card's
 * figures from its family's adapter, as the Dashboard draws it, written
 * through its Shape into the card envelope.
 */
final class AiCards
{
    /** The cards a batch reads at most. */
    public const MAX_BATCH = 12;

    public function __construct(
        private readonly CardRegistry $registry,
        private readonly CardShapes $shapes,
        private readonly CardResolver $resolver,
        private readonly MaskToken $tokens,
        private readonly TenantSync $sync,
        private readonly Watermark $watermark,
    ) {}

    /**
     * A card the AI Engine is served, by id, for a plan with or without the CDP.
     *
     * @throws HttpResponseException a 404 naming the document, for any other id; a 403 for a card the plan lacks
     */
    public function card(string $id, bool $cdp): CardDefinitionData
    {
        $card = $this->registry->find($id);

        if ($card === null || $this->shapes->for($card) === null || ! $this->registry->get($card)->available) {
            throw new HttpResponseException(response()->json([
                'message' => "There is no card {$id}. The cards are listed in /api/ai/v1/openapi.json.",
            ], Response::HTTP_NOT_FOUND));
        }

        $definition = $this->registry->get($card);

        if (! CardRegistry::inPlan($definition, $cdp)) {
            throw new HttpResponseException(response()->json([
                'message' => "The card {$definition->id->value} isn't in the Tenant's plan: it needs the CDP.",
            ], Response::HTTP_FORBIDDEN));
        }

        return $definition;
    }

    /**
     * The served cards a plan lacks: none with the CDP.
     *
     * @return list<string> card ids
     */
    public function outsidePlan(bool $cdp): array
    {
        return array_values(array_map(
            fn (CardId $id): string => $id->value,
            array_filter($this->shapes->cards(), fn (CardId $id): bool => ! CardRegistry::inPlan($this->registry->get($id), $cdp)),
        ));
    }

    public function shape(CardDefinitionData $card): Shape
    {
        return $this->shapes->for($card->id);
    }

    /**
     * Each card asked for, in its envelope, in the order asked. The cards
     * are resolved together, so cards that share a service read it once.
     *
     * @param  list<array{card: CardDefinitionData, params: CardParams}>  $asks
     * @return list<array<string, mixed>>
     */
    public function read(int $tenantId, CardFilters $filters, array $asks): array
    {
        $ids = [];

        foreach ($asks as $ask) {
            $ids[$ask['card']->id->value] = $ask['card']->id;
        }

        $figures = $this->resolver->resolve(array_values($ids), $filters->dashboard);
        $through = [];

        return array_map(function (array $ask) use ($tenantId, $filters, $figures, &$through): array {
            $card = $ask['card'];
            $params = $ask['params'];
            $writing = new Writing($tenantId, $this->tokens, series: $params->series(), limit: $params->limit);

            return [
                'card' => $card->id->value,
                'params' => (object) $params->toArray(),
                'filters' => [
                    'applied' => (object) $filters->applied($card),
                    'not_applied' => $filters->notApplied($card),
                ],
                'data_through' => $through[$card->coverage->value] ??= $this->dataThrough($card->coverage, $tenantId, $filters),
                'data' => $this->shape($card)->write($figures[$card->id->value], $writing),
            ];
        }, $asks);
    }

    /** The last Sync, or the last Closed Day for a card read to the Watermark. */
    private function dataThrough(Coverage $coverage, int $tenantId, CardFilters $filters): ?string
    {
        return match ($coverage) {
            Coverage::LastSync => $this->sync->refreshedAt($tenantId),
            Coverage::Watermark => $this->watermark->closedThrough($filters->dashboard)?->toDateString(),
        };
    }
}
