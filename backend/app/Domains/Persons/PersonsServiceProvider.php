<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLabels;
use App\Domains\Retention\RetentionRules;
use App\Support\Vault\RotateVaultKeysCommand;
use App\Support\Vault\SealedColumns;
use App\Support\Vault\Vault;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Participants: throttles, audit labels, the sealed columns for the key rotation (with the match keys), `vault:rotate` and
 * `persons:demo` (test data).
 */
class PersonsServiceProvider extends ServiceProvider
{
    public function boot(SealedColumns $sealed): void
    {
        RateLimiter::for('persons', fn (Request $request): Limit => Limit::perMinute(120)->by($this->key($request)));
        // Viewing special data: generous for normal work, low enough to make bulk harvesting stand out.
        RateLimiter::for('persons-reveal', fn (Request $request): Limit => Limit::perMinute(30)->by($this->key($request)));

        // An inspection export opens every block: few per user, so a mistake or misuse stands out.
        RateLimiter::for('persons-inspection', fn (Request $request): Limit => Limit::perMinutes(10, 20)->by($this->key($request)));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'person.updated' => 'Deelnemer gewijzigd',
                'person.block_viewed' => 'Bijzondere gegevens van deelnemer bekeken',
                'person.block_updated' => 'Bijzondere gegevens van deelnemer gewijzigd',
                'person.consent_recorded' => 'Toestemming van deelnemer vastgelegd door kantoor',
                'person.consent_withdrawn' => 'Toestemming van deelnemer ingetrokken (gegevens gewist)',
                'person.merged' => 'Deelnemers samengevoegd (dubbel verwijderd)',
                'person.not_duplicate' => 'Deelnemer: markering mogelijk dubbel weggehaald',
                'person.inspection_exported' => 'Deelnemer: gegevens geëxporteerd (inzageverzoek)',
                'person.erased' => 'Deelnemer gewist (geanonimiseerd op verzoek)',
            ])
            ->subject(Person::class, 'Deelnemer'));

        // The order matters: first the special data, then the whole person, then what is left of erased persons.
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules
            ->add($this->app->make(SpecialDataRule::class))
            ->add($this->app->make(InactivePersonsRule::class))
            ->add($this->app->make(ErasedPersonsRule::class)));

        $sealed->register('persons', array_map(fn (PersonBlock $block): string => $block->value, PersonBlock::cases()));
        $sealed->registerRecompute('persons.match_key', fn (Vault $vault, Closure $unreadable): int => app(PersonMatchKey::class)->recomputeAll($unreadable));

        if ($this->app->runningInConsole()) {
            $this->commands([RotateVaultKeysCommand::class, SeedDemoPersonsCommand::class]);
        }
    }

    private function key(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
