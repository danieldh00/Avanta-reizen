<?php

namespace App\Domains\Infobrief;

use RuntimeException;

/**
 * An infobrief cannot be sent as it is (no subject, no text, nobody to send to, too many bookings). The message is
 * Dutch advice for the screen.
 */
final class InfobriefNotSendable extends RuntimeException {}
