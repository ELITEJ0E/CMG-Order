<?php

namespace App\Services\AiEngine;

use App\Data\Ask\AnswerEvidenceData;
use App\Data\Ask\AskAnswerData;
use App\Data\Ask\EvidenceKind;
use App\Models\Core\DimOutlet;
use App\Models\Core\DimProduct;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;

/**
 * Gives each outlet and item an answer names the key its detail slide-in
 * opens by. The engine names them as the dashboard shows them, so a name
 * links when it is exactly one of the Tenant's outlets or items, ignoring
 * case, found as the slide-ins find them. Any other name stays plain text: a
 * guessed link is worse than none.
 */
class AskEvidenceLinks
{
    public function __construct(private readonly MartQuery $martQuery) {}

    public function link(AskAnswerData $answer, DashboardFilters $filters): AskAnswerData
    {
        if ($answer->evidence === [] || $filters->tenantId() === null) {
            return $answer;
        }

        $outlets = $this->outletKeys($answer, $filters);
        $items = $this->itemKeys($answer, (int) $filters->tenantId());

        return $answer->withEvidence(array_map(
            fn (AnswerEvidenceData $evidence): AnswerEvidenceData => $evidence->withKey(
                ($evidence->kind === EvidenceKind::Outlet ? $outlets : $items)[self::fold($evidence->name)] ?? null,
            ),
            $answer->evidence,
        ));
    }

    /**
     * @return array<string, string> The outlet id by folded name, for names that are one outlet.
     *                               Read as OutletDetailQuery reads them: the Tenant's, whatever outlets the
     *                               question was filtered to.
     */
    private function outletKeys(AskAnswerData $answer, DashboardFilters $filters): array
    {
        if (! $this->names($answer, EvidenceKind::Outlet)) {
            return [];
        }

        /** @var iterable<DimOutlet> $outlets */
        $outlets = $this->martQuery->builder(Mart::DimOutlet, $filters)->get();

        $ids = [];

        foreach ($outlets as $outlet) {
            $ids[self::fold($outlet->displayedName())][] = (string) $outlet->source_outlet_id;
        }

        return self::unique($ids);
    }

    /**
     * @return array<string, string> The item code by folded name, for names that are one item.
     */
    private function itemKeys(AskAnswerData $answer, int $tenantId): array
    {
        $names = $this->names($answer, EvidenceKind::Item);

        if ($names === []) {
            return [];
        }

        // MenuItemQuery's name: the display name, else the product's, else the source's.
        $name = "lower(trim(coalesce(nullif(display_name, ''), nullif(product_name, ''), source_product_name)))";

        $codes = [];

        foreach (DimProduct::forTenant($tenantId)
            ->whereRaw("{$name} in (".implode(', ', array_fill(0, count($names), '?')).')', $names)
            ->selectRaw("{$name} as folded, source_product_code")
            ->distinct()
            ->get() as $product) {
            $codes[(string) $product->getAttribute('folded')][] = (string) $product->getAttribute('source_product_code');
        }

        return self::unique($codes);
    }

    /**
     * @return list<string> The folded names the answer gives for `kind`.
     */
    private function names(AskAnswerData $answer, EvidenceKind $kind): array
    {
        return array_values(array_unique(array_map(
            fn (AnswerEvidenceData $evidence): string => self::fold($evidence->name),
            array_filter($answer->evidence, fn (AnswerEvidenceData $evidence): bool => $evidence->kind === $kind),
        )));
    }

    /**
     * @param  array<string, list<string>>  $keys
     * @return array<string, string>
     */
    private static function unique(array $keys): array
    {
        $unique = [];

        foreach ($keys as $name => $found) {
            $found = array_values(array_unique($found));

            if (count($found) === 1) {
                $unique[$name] = $found[0];
            }
        }

        return $unique;
    }

    private static function fold(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
