<?php

namespace App\Support\Vault;

use Illuminate\Console\Command;

/**
 * `vault:rotate [--dry-run]`: seals all registered columns again with the current key and recomputes derived values
 * (docs/beveiliging/SLEUTELBELEID.md, Rotatie). Prints counts only. Registered by each domain with sealed columns.
 */
class RotateVaultKeysCommand extends Command
{
    protected $signature = 'vault:rotate {--dry-run : only count, change nothing}';

    protected $description = 'Versleutelt alle gevoelige velden opnieuw met de huidige hoofdsleutel';

    public function handle(VaultRotator $rotator): int
    {
        $dryRun = (bool) $this->option('dry-run');
        foreach ($rotator->rotate($dryRun) as $name => $count) {
            $this->line(sprintf('%s: %d %s', $name, $count, $dryRun ? 'te doen' : 'bijgewerkt'));
        }

        return self::SUCCESS;
    }
}
