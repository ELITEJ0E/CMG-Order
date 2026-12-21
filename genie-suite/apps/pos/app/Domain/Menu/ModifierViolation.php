<?php

declare(strict_types=1);

namespace App\Domain\Menu;

/** One thing wrong with a selection, by group (and option, when one option is the problem). */
final readonly class ModifierViolation
{
    public function __construct(
        public ModifierViolationCode $code,
        public string $groupId,
        public ?string $optionId = null,
    ) {}
}
