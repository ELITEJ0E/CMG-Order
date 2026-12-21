<?php

namespace Genie\Auth\Tokens;

use RuntimeException;

/**
 * A JWT whose signature, or expiry, could not be verified.
 */
final class UnverifiedJwt extends RuntimeException {}
