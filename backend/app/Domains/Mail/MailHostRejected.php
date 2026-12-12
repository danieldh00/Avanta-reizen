<?php

namespace App\Domains\Mail;

use RuntimeException;

/**
 * The mail server name does not resolve, or resolves to an address inside a private or reserved network.
 */
final class MailHostRejected extends RuntimeException {}
