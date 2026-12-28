<?php

namespace App\Domains\Infobrief;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Infobrief domain: audit labels, throttles (screen 120/min, test mail 10 per 10 minutes, send 10 per 10 minutes)
 * and the sweep every five minutes.
 */
class InfobriefServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'infobrief.created' => 'Infobrief aangemaakt',
            'infobrief.updated' => 'Infobrief gewijzigd',
            'infobrief.deleted' => 'Infobrief verwijderd',
            'infobrief.test_sent' => 'Testmail van infobrief verstuurd',
            'infobrief.test_failed' => 'Testmail van infobrief mislukt',
            'infobrief.sent' => 'Infobrief verstuurd aan deelnemers',
            'infobrief.retried' => 'Infobrief opnieuw geprobeerd',
            'infobrief.exported' => 'Verzendoverzicht van infobrief geëxporteerd (.xlsx)',
        ]));
        if ($this->app->runningInConsole()) {
            $this->commands([SweepInfobriefCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command(SweepInfobriefCommand::class)
            ->everyFiveMinutes()->withoutOverlapping(10));
        RateLimiter::for('infobrief', fn (Request $request): Limit => Limit::perMinute(120)->by($this->key($request)));
        RateLimiter::for('infobrief-mail', fn (Request $request): Limit => Limit::perMinutes(10, 10)->by($this->key($request)));
        RateLimiter::for('infobrief-export', fn (Request $request): Limit => Limit::perMinutes(10, 30)->by($this->key($request)));
    }

    private function key(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
