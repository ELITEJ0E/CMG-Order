<?php

namespace App\Customer\Messaging;

use RuntimeException;

/**
 * A test SMS no gateway accepted (slice 9, D13). The message says why, for the staff user who sent it.
 */
final class TestNotSent extends RuntimeException {}
