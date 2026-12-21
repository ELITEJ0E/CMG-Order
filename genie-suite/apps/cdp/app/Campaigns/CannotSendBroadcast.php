<?php

namespace App\Campaigns;

use RuntimeException;

/**
 * A Broadcast, or an Automation run's delivery, that cannot go out, with the reason staff see.
 */
final class CannotSendBroadcast extends RuntimeException {}
