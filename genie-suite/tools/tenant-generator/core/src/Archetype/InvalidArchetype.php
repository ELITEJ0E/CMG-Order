<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

/** An Archetype, catalogue or areas file that is missing, malformed, or asks for something impossible. */
final class InvalidArchetype extends \InvalidArgumentException {}
