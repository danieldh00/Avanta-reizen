<?php

namespace App\Support\Net;

use RuntimeException;

/**
 * An address from a setting that the app may not call: not https, not resolvable, or inside a private network.
 */
final class PublicUrlRejected extends RuntimeException {}
