<?php

namespace App\Messaging;

use RuntimeException;

/**
 * A gateway did not take the request at all, so nothing was sent through it and the next one may try (D11). Shared by the Customer API's gateways and WhatsApp's template reviews (K2b).
 */
final class GatewayUnavailable extends RuntimeException {}
