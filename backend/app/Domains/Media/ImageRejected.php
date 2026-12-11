<?php

namespace App\Domains\Media;

use RuntimeException;

/**
 * An upload that is no usable photo; the message is Dutch and safe to show.
 */
final class ImageRejected extends RuntimeException {}
