<?php

namespace Genie\Auth\Exceptions;

use RuntimeException;

/**
 * A service's access token that fails verification. The API answers 401.
 */
final class InvalidServiceToken extends RuntimeException {}
