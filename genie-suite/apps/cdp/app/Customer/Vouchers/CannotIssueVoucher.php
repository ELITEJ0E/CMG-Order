<?php

namespace App\Customer\Vouchers;

use RuntimeException;

/**
 * The Voucher cannot be issued: it has ended, or its last valid day has passed. The message is for staff.
 */
final class CannotIssueVoucher extends RuntimeException {}
