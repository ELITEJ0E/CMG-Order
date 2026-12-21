<?php

namespace App\Services\Menu;

use App\Models\Core\DimInventoryItem;
use App\Models\Core\DimProduct;
use App\Models\Core\DimRecipe;
use App\Models\Core\DimRecipeComponent;
use Illuminate\Support\Collection;

class RecipeTreeQuery
{
    private const MAX_DEPTH = 50;

    /**
     * @return array{
     *     productId: string,
     *     productName: string,
     *     recipeKey: string|null,
     *     idealUnitCost: float|null,
     *     costComplete: bool,
     *     resolution: 'resolved'|'empty_bom'|'no_recipe'|'ambiguous_recipe'|'incomplete',
     *     issues: list<array{code: string, message: string, nodeId?: string}>,
     *     nodes: list<array<string, mixed>>,
     *     links: list<array{source: string, target: string, label?: string}>,
     *     tree: array<string, mixed>|null
     * }
     */
    public function forProduct(string $productId, int $tenantId): array
    {
        $product = $this->findProduct($productId, $tenantId);
        $productName = $product?->display_name
            ?? $product?->product_name
            ?? $product?->source_product_name
            ?? $productId;

        $activeRecipes = $this->activeRecipesForCode($productId, $tenantId);

        if ($activeRecipes->isEmpty()) {
            return $this->issueOnlyTree(
                productId: $productId,
                productName: $productName,
                resolution: 'no_recipe',
                issueCode: 'no_recipe',
                issueMessage: 'No active recipe matches this product code.',
                status: 'missing_recipe',
            );
        }

        if ($activeRecipes->count() > 1) {
            return $this->issueOnlyTree(
                productId: $productId,
                productName: $productName,
                resolution: 'ambiguous_recipe',
                issueCode: 'ambiguous_recipe',
                issueMessage: 'Multiple active recipes match this product code.',
                status: 'missing_recipe',
            );
        }

        /** @var DimRecipe $recipe */
        $recipe = $activeRecipes->first();
        $rootId = 'root:'.$recipe->recipe_key;

        $nodes = [[
            'id' => $rootId,
            'label' => $recipe->recipe_description ?: $recipe->recipe_code,
            'kind' => 'root',
            'status' => 'ok',
            'recipeCode' => $recipe->recipe_code,
            'recipeType' => $recipe->recipe_type,
        ]];
        $links = [];
        $issues = [];

        $componentsByRecipe = $this->activeComponentsByRecipe($tenantId);
        $inventoryByKey = $this->inventoryByKey($tenantId);
        $recipesByKey = DimRecipe::forTenant($tenantId)
            ->get()
            ->keyBy('recipe_key');

        $rootComponents = $componentsByRecipe->get($recipe->recipe_key, collect());

        if ($rootComponents->isEmpty()) {
            $payload = [
                'productId' => $productId,
                'productName' => $productName,
                'recipeKey' => $recipe->recipe_key,
                'idealUnitCost' => 0.0,
                'costComplete' => true,
                'resolution' => 'empty_bom',
                'issues' => [],
                'nodes' => $nodes,
                'links' => $links,
            ];
            $payload['tree'] = $this->buildNestedTree($nodes, $links);

            return $payload;
        }

        $incomplete = false;
        $costSum = 0.0;
        $allLeavesPriced = true;

        $this->expandRecipe(
            parentNodeId: $rootId,
            recipeKey: $recipe->recipe_key,
            path: [$recipe->recipe_key],
            depth: 1,
            cumulativeQty: 1.0,
            componentsByRecipe: $componentsByRecipe,
            inventoryByKey: $inventoryByKey,
            recipesByKey: $recipesByKey,
            nodes: $nodes,
            links: $links,
            issues: $issues,
            incomplete: $incomplete,
            costSum: $costSum,
            allLeavesPriced: $allLeavesPriced,
        );

        $costComplete = ! $incomplete && $allLeavesPriced;
        $resolution = $costComplete ? 'resolved' : 'incomplete';

        return [
            'productId' => $productId,
            'productName' => $productName,
            'recipeKey' => $recipe->recipe_key,
            'idealUnitCost' => $costSum,
            'costComplete' => $costComplete,
            'resolution' => $resolution,
            'issues' => $issues,
            'nodes' => $nodes,
            'links' => $links,
            'tree' => $this->buildNestedTree($nodes, $links),
        ];
    }

    /**
     * @param  list<string>  $path
     * @param  Collection<string, Collection<int, DimRecipeComponent>>  $componentsByRecipe
     * @param  Collection<string, DimInventoryItem>  $inventoryByKey
     * @param  Collection<string, DimRecipe>  $recipesByKey
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array{source: string, target: string, label?: string}>  $links
     * @param  list<array{code: string, message: string, nodeId?: string}>  $issues
     */
    private function expandRecipe(
        string $parentNodeId,
        string $recipeKey,
        array $path,
        int $depth,
        float $cumulativeQty,
        Collection $componentsByRecipe,
        Collection $inventoryByKey,
        Collection $recipesByKey,
        array &$nodes,
        array &$links,
        array &$issues,
        bool &$incomplete,
        float &$costSum,
        bool &$allLeavesPriced,
    ): void {
        $components = $componentsByRecipe->get($recipeKey, collect());

        foreach ($components as $component) {
            $nodeId = 'c:'.$component->recipe_component_key.'@'.$parentNodeId;
            $qty = (float) ($component->recipe_value ?? 0);
            $explodedQty = $cumulativeQty * $qty;
            $refType = strtoupper(trim((string) $component->recipe_ref_type));

            if ($refType === 'INVENTORY' && $component->inventory_item_key) {
                $inventory = $inventoryByKey->get($component->inventory_item_key);
                $rawUnitCost = $inventory?->getRawOriginal('cost_per_recipe_uom');
                $unitCost = $rawUnitCost !== null && $rawUnitCost !== ''
                    ? (string) $rawUnitCost
                    : null;
                $unitCostFloat = $unitCost !== null ? (float) $unitCost : null;
                $sourceDetailId = $component->source_recipe_detail_id;
                $sourceItemId = $component->source_recipe_item_id;
                $displayName = $inventory?->inventory_name ?? $inventory?->sku_number;
                $label = $displayName
                    ?? ($sourceDetailId !== null && $sourceDetailId !== ''
                        ? 'RecipeDetailID '.$sourceDetailId
                        : 'Unknown inventory');
                $status = $unitCost === null ? 'missing_cost' : 'ok';

                if ($status === 'missing_cost') {
                    $incomplete = true;
                    $allLeavesPriced = false;
                    $refSuffix = $this->sourceRefSuffix($sourceDetailId, $sourceItemId);
                    $issues[] = [
                        'code' => 'missing_cost',
                        'message' => $displayName !== null
                            ? "Inventory “{$displayName}” has no supplier recipe UOM cost{$refSuffix}."
                            : ($refSuffix !== ''
                                ? "Inventory has no supplier recipe UOM cost{$refSuffix}."
                                : 'Inventory has no supplier recipe UOM cost.'),
                        'nodeId' => $nodeId,
                    ];
                } else {
                    $costSum += $explodedQty * (float) $unitCostFloat;
                }

                $nodes[] = [
                    'id' => $nodeId,
                    'label' => $label,
                    'kind' => 'inventory',
                    'status' => $status,
                    'qty' => $explodedQty,
                    'unitCost' => $unitCost,
                    'lineCost' => $unitCostFloat !== null ? $explodedQty * $unitCostFloat : null,
                    'sku' => $inventory?->sku_number,
                    'sourceRecipeDetailId' => $sourceDetailId,
                    'sourceRecipeItemId' => $sourceItemId,
                ];
                $links[] = [
                    'source' => $parentNodeId,
                    'target' => $nodeId,
                    'label' => $this->formatQty($qty),
                ];

                continue;
            }

            if ($refType === 'BOM' && $component->child_recipe_key) {
                $childKey = $component->child_recipe_key;
                $childRecipe = $recipesByKey->get($childKey);
                $childLabel = $childRecipe?->recipe_description
                    ?? $childRecipe?->recipe_code
                    ?? $childKey;

                if (in_array($childKey, $path, true)) {
                    $incomplete = true;
                    $allLeavesPriced = false;
                    $bomIssue = $this->unresolvedBomIssue(
                        $component,
                        $childLabel,
                        'cycle',
                        "Recipe “{$childLabel}” creates a cycle in the BOM.",
                    );
                    $nodes[] = [
                        'id' => $nodeId,
                        ...$bomIssue['node'],
                        'qty' => $explodedQty,
                    ];
                    $links[] = [
                        'source' => $parentNodeId,
                        'target' => $nodeId,
                        'label' => $this->formatQty($qty),
                    ];
                    $issues[] = [
                        'code' => 'cycle',
                        'message' => $bomIssue['message'],
                        'nodeId' => $nodeId,
                    ];

                    continue;
                }

                if ($depth >= self::MAX_DEPTH) {
                    $incomplete = true;
                    $allLeavesPriced = false;
                    $bomIssue = $this->unresolvedBomIssue(
                        $component,
                        $childLabel,
                        'unresolved_nested',
                        "Nested recipe “{$childLabel}” exceeds the expansion depth limit.",
                    );
                    $nodes[] = [
                        'id' => $nodeId,
                        ...$bomIssue['node'],
                        'qty' => $explodedQty,
                    ];
                    $links[] = [
                        'source' => $parentNodeId,
                        'target' => $nodeId,
                        'label' => $this->formatQty($qty),
                    ];
                    $issues[] = [
                        'code' => 'depth_cap',
                        'message' => $bomIssue['message'],
                        'nodeId' => $nodeId,
                    ];

                    continue;
                }

                $childComponents = $componentsByRecipe->get($childKey, collect());

                if ($childComponents->isEmpty()) {
                    $incomplete = true;
                    $allLeavesPriced = false;
                    $bomIssue = $this->unresolvedBomIssue(
                        $component,
                        $childLabel,
                        'unresolved_nested',
                        "Nested recipe “{$childLabel}” has no active components.",
                    );
                    $nodes[] = [
                        'id' => $nodeId,
                        ...$bomIssue['node'],
                        'qty' => $explodedQty,
                    ];
                    $links[] = [
                        'source' => $parentNodeId,
                        'target' => $nodeId,
                        'label' => $this->formatQty($qty),
                    ];
                    $issues[] = [
                        'code' => 'unresolved_nested',
                        'message' => $bomIssue['message'],
                        'nodeId' => $nodeId,
                    ];

                    continue;
                }

                $nodes[] = [
                    'id' => $nodeId,
                    'label' => $childLabel,
                    'kind' => 'bom',
                    'status' => 'ok',
                    'qty' => $explodedQty,
                    'recipeCode' => $childRecipe?->recipe_code,
                    'recipeType' => $childRecipe?->recipe_type,
                ];
                $links[] = [
                    'source' => $parentNodeId,
                    'target' => $nodeId,
                    'label' => $this->formatQty($qty),
                ];

                $this->expandRecipe(
                    parentNodeId: $nodeId,
                    recipeKey: $childKey,
                    path: [...$path, $childKey],
                    depth: $depth + 1,
                    cumulativeQty: $explodedQty,
                    componentsByRecipe: $componentsByRecipe,
                    inventoryByKey: $inventoryByKey,
                    recipesByKey: $recipesByKey,
                    nodes: $nodes,
                    links: $links,
                    issues: $issues,
                    incomplete: $incomplete,
                    costSum: $costSum,
                    allLeavesPriced: $allLeavesPriced,
                );

                continue;
            }

            $incomplete = true;
            $allLeavesPriced = false;
            $sourceDetailId = $component->source_recipe_detail_id;
            $label = $sourceDetailId !== null && $sourceDetailId !== ''
                ? 'Unknown ref (RecipeDetailID '.$sourceDetailId.')'
                : 'Unknown component';
            $nodes[] = [
                'id' => $nodeId,
                'label' => $label,
                'kind' => 'issue',
                'status' => 'unknown_ref',
                'qty' => $explodedQty,
                'sourceRecipeDetailId' => $sourceDetailId,
            ];
            $links[] = [
                'source' => $parentNodeId,
                'target' => $nodeId,
                'label' => $this->formatQty($qty),
            ];
            $issues[] = [
                'code' => 'unknown_ref',
                'message' => $sourceDetailId !== null && $sourceDetailId !== ''
                    ? "Component reference is neither a priced inventory item nor a nested recipe (RecipeDetailID {$sourceDetailId})."
                    : 'Component reference is neither a priced inventory item nor a nested recipe.',
                'nodeId' => $nodeId,
            ];
        }
    }

    /**
     * @return array{
     *     node: array<string, mixed>,
     *     message: string
     * }
     */
    private function unresolvedBomIssue(
        DimRecipeComponent $component,
        string $childLabel,
        string $status,
        string $baseMessage,
    ): array {
        $detailId = $component->source_recipe_detail_id;
        $itemId = $component->source_recipe_item_id;

        return [
            'node' => [
                'label' => $childLabel,
                'kind' => 'issue',
                'status' => $status,
                'sourceRecipeDetailId' => $detailId,
                'sourceRecipeItemId' => $itemId,
            ],
            'message' => $baseMessage.$this->sourceRefSuffix($detailId, $itemId),
        ];
    }

    private function sourceRefSuffix(?string $detailId, ?string $itemId): string
    {
        $refs = [];

        if ($detailId !== null && $detailId !== '') {
            $refs[] = 'RecipeDetailID '.$detailId;
        }

        if ($itemId !== null && $itemId !== '') {
            $refs[] = 'RecipeItemID '.$itemId;
        }

        return $refs !== [] ? ' ('.implode(' / ', $refs).')' : '';
    }

    /**
     * @return array{
     *     productId: string,
     *     productName: string,
     *     recipeKey: null,
     *     idealUnitCost: null,
     *     resolution: 'no_recipe'|'ambiguous_recipe',
     *     issues: list<array{code: string, message: string, nodeId?: string}>,
     *     nodes: list<array<string, mixed>>,
     *     links: list<array{source: string, target: string, label?: string}>
     * }
     */
    private function issueOnlyTree(
        string $productId,
        string $productName,
        string $resolution,
        string $issueCode,
        string $issueMessage,
        string $status,
    ): array {
        $nodeId = 'root:issue';
        $nodes = [[
            'id' => $nodeId,
            'label' => $productName,
            'kind' => 'issue',
            'status' => $status,
        ]];
        $links = [];

        return [
            'productId' => $productId,
            'productName' => $productName,
            'recipeKey' => null,
            'idealUnitCost' => null,
            'costComplete' => false,
            'resolution' => $resolution,
            'issues' => [[
                'code' => $issueCode,
                'message' => $issueMessage,
                'nodeId' => $nodeId,
            ]],
            'nodes' => $nodes,
            'links' => $links,
            'tree' => $this->buildNestedTree($nodes, $links),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array{source: string, target: string, label?: string}>  $links
     * @return array<string, mixed>|null
     */
    private function buildNestedTree(array $nodes, array $links): ?array
    {
        if ($nodes === []) {
            return null;
        }

        $nodesById = [];
        foreach ($nodes as $node) {
            $nodesById[$node['id']] = $node;
        }

        $childrenByParent = [];
        $childIds = [];
        foreach ($links as $link) {
            $childrenByParent[$link['source']][] = [
                'id' => $link['target'],
                'componentQty' => $link['label'] ?? null,
            ];
            $childIds[$link['target']] = true;
        }

        $build = function (string $id) use (&$build, $nodesById, $childrenByParent): array {
            $node = $nodesById[$id];
            $children = [];

            foreach ($childrenByParent[$id] ?? [] as $childRef) {
                $child = $build($childRef['id']);
                $child['componentQty'] = $childRef['componentQty'];
                $children[] = $child;
            }

            $node['children'] = $children;

            return $node;
        };

        foreach ($nodes as $node) {
            if (! isset($childIds[$node['id']])) {
                return $build($node['id']);
            }
        }

        return $build($nodes[0]['id']);
    }

    private function findProduct(string $productId, int $tenantId): ?DimProduct
    {
        return DimProduct::forTenant($tenantId)
            ->where('source_product_code', $productId)
            ->orderBy('product_key')
            ->first();
    }

    /**
     * @return Collection<int, DimRecipe>
     */
    private function activeRecipesForCode(string $productId, int $tenantId): Collection
    {
        return DimRecipe::forTenant($tenantId)
            ->where('recipe_code', $productId)
            ->whereRaw("upper(trim(coalesce(recipe_status, ''))) = 'A'")
            ->orderBy('recipe_key')
            ->get();
    }

    /**
     * @return Collection<string, Collection<int, DimRecipeComponent>>
     */
    private function activeComponentsByRecipe(int $tenantId): Collection
    {
        return DimRecipeComponent::forTenant($tenantId)
            ->whereRaw("upper(trim(coalesce(component_status, ''))) = 'A'")
            ->orderBy('recipe_component_key')
            ->get()
            ->groupBy('recipe_key');
    }

    /**
     * @return Collection<string, DimInventoryItem>
     */
    private function inventoryByKey(int $tenantId): Collection
    {
        return DimInventoryItem::forTenant($tenantId)
            ->get()
            ->keyBy('inventory_item_key');
    }

    private function formatQty(float $qty): string
    {
        $formatted = rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
}
