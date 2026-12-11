<?php

namespace App\Domains\Persons;

use App\Support\Vault\RotateVaultKeysCommand;
use App\Support\Vault\SealedColumns;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Participants: throttles, the sealed columns for the key rotation (with the match keys), `vault:rotate` and
 * `persons:demo` (test data).
 */
class PersonsServiceProvider extends ServiceProvider
{
    public function boot(SealedColumns $sealed): void
    {
        RateLimiter::for('persons', fn (Request $request): Limit => Limit::perMinute(120)->by($this->key($request)));
        // Viewing special data: generous for normal work, low enough to make bulk harvesting stand out.
        RateLimiter::for('persons-reveal', fn (Request $request): Limit => Limit::perMinute(30)->by($this->key($request)));

        $sealed->register('persons', array_map(fn (PersonBlock $block): string => $block->value, PersonBlock::cases()));
        $sealed->registerRecompute('persons.match_key', fn (): int => app(PersonMatchKey::class)->recomputeAll());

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
