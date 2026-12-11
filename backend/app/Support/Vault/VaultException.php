<?php

namespace App\Support\Vault;

/**
 * A vault failure: missing or malformed key, unknown format, unknown key id, or a value that does not open (wrong
 * key, wrong context or tampered data). The message never contains key material or personal data.
 */
final class VaultException extends \RuntimeException {}
