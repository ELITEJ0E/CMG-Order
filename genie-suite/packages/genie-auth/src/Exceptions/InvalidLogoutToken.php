<?php

namespace Genie\Auth\Exceptions;

use RuntimeException;

/**
 * A back-channel logout request whose logout token fails verification. Answered with 400.
 */
final class InvalidLogoutToken extends RuntimeException {}
