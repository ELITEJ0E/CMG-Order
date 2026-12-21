<?php

namespace App\Customer\Messaging;

use RuntimeException;

/**
 * Every gateway failed or is skipped: nothing was sent, so the job tries again later.
 */
final class NoGatewayAvailable extends RuntimeException {}
