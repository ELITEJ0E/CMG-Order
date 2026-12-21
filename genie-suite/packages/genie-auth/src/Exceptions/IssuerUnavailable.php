<?php

namespace Genie\Auth\Exceptions;

use RuntimeException;

/**
 * The issuer's signing keys could not be fetched, so a token cannot be checked right now. The token may well be
 * good, so an API answers 503 (try again later) rather than 401.
 */
final class IssuerUnavailable extends RuntimeException {}
