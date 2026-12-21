<?php

namespace Genie\Auth\Tokens;

use RuntimeException;

/**
 * Keycloak gave no access token for a service account: it could not be reached, or it refused the client.
 */
final class TokenUnavailable extends RuntimeException {}
