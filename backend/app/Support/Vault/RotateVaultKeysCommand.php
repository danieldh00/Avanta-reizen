<?php

namespace App\Support\Vault;

use Illuminate\Console\Command;

/**
 * `vault:rotate [--dry-run]`: seals all registered columns again with the current key and recomputes derived values
 * (docs/beveiliging/SLEUTELBELEID.md, Rotatie). Prints counts, and the table, column and id of a value
 * that cannot be opened (exit code 1), never contents. Registered by each domain with sealed columns.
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

        $unreadable = $rotator->unreadable();
        foreach ($unreadable as $row) {
            $this->error(sprintf('Niet te openen: %s %s', implode('.', array_filter([$row['table'], $row['column']])), $row['id']));
        }
        if ($unreadable !== []) {
            $this->error(sprintf('%d waarde(n) niet te openen en overgeslagen; de rest is klaar. Haal de oude sleutel pas weg als dit is opgelost.', count($unreadable)));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
