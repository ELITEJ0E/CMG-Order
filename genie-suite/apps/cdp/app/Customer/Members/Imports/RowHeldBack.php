<?php

namespace App\Customer\Members\Imports;

use RuntimeException;

/**
 * A row of an imported file that is held back, with the reason given for it in the file of held rows.
 */
final class RowHeldBack extends RuntimeException {}
