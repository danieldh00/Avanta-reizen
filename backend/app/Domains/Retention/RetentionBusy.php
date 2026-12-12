<?php

namespace App\Domains\Retention;

use RuntimeException;

/**
 * Another clean-up round is still running.
 */
final class RetentionBusy extends RuntimeException {}
