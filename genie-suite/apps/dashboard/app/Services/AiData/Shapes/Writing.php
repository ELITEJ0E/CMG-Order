<?php

namespace App\Services\AiData\Shapes;

use App\Services\AiData\EntityKind;
use App\Services\AiData\MaskToken;

/**
 * What writing one card's figures for the AI Engine depends on: whose Mask
 * Tokens its outlets and products take, whether its daily series go in, and
 * how many of a table's rows.
 */
final class Writing
{
    public function __construct(
        public readonly int $tenantId,
        private readonly MaskToken $tokens,
        /** False leaves a KPI Card's series out (`detail=summary`). */
        public readonly bool $series = true,
        /** A table's rows at most; null for all of them. */
        public readonly ?int $limit = null,
    ) {}

    public function token(EntityKind $kind, string $id): string
    {
        return $this->tokens->for($this->tenantId, $kind, $id);
    }
}
