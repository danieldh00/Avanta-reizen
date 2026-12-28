<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;
use App\Support\Vault\VaultException;
use App\Support\Vault\VaultKeyring;

/**
 * The master key of the vault: without it no booking or participant with sensitive fields can be saved or opened.
 */
final class VaultCheck implements MonitorCheck
{
    public function key(): string
    {
        return 'kluis';
    }

    public function label(): string
    {
        return 'Kluis voor gevoelige gegevens';
    }

    public function run(): CheckResult
    {
        try {
            VaultKeyring::fromConfig();
        } catch (VaultException) {
            return CheckResult::error('De hoofdsleutel ontbreekt of klopt niet: aanmelden en deelnemers met gevoelige gegevens werken niet.');
        }

        return CheckResult::ok('De hoofdsleutel is aanwezig.');
    }
}
