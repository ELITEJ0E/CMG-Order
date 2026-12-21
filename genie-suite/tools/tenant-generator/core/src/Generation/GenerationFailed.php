<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

/** The Archetype is valid, but this run cannot meet it (e.g. its average ticket is below a one-item basket). */
final class GenerationFailed extends \RuntimeException {}
