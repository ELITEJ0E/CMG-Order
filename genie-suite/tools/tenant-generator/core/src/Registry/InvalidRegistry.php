<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Registry;

/** A Registry file that is missing or malformed, or a Demo Tenant it does not name. */
final class InvalidRegistry extends \InvalidArgumentException {}
