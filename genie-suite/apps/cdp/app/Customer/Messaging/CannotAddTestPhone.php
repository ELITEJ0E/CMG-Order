<?php

namespace App\Customer\Messaging;

use RuntimeException;

/**
 * Why a phone cannot be a Test Phone; the message is for staff.
 */
final class CannotAddTestPhone extends RuntimeException {}
