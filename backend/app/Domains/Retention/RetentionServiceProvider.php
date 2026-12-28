<?php

namespace App\Domains\Retention;

use App\Domains\Audit\AuditLabels;
use App\Domains\Settings\SettingsRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Retention: the registry of rules (other domains add theirs with callAfterResolving), the settings group
 * Bewaartermijnen, the nightly round and the throttles of its screen.
 */
class RetentionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RoundBudget::class);
        $this->app->singleton(RetentionRules::class, fn (): RetentionRules => (new RetentionRules)
            ->add(new ExpiredSessionsRule)
            ->add(new ExpiredAccountLinksRule)
            ->add($this->app->make(AuditLogRule::class)));
    }

    public function boot(): void
    {
        $this->app->make(SettingsRegistry::class)->add(RetentionSettings::group());
        if ($this->app->runningInConsole()) {
            $this->commands([RunRetentionCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->command(RunRetentionCommand::class, ['--if-enabled'])
            ->dailyAt('03:15')
            ->timezone('Europe/Amsterdam')
            ->withoutOverlapping(120));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions(['retention.started' => 'Opschonen gestart (bewaartermijnen)', 'retention.run' => 'Nu opgeschoond (bewaartermijnen)'])
            ->subject(RetentionRun::class, 'Opschoonronde'));

        RateLimiter::for('retention', fn (Request $request): Limit => Limit::perMinute(60)->by($this->key($request)));
        // A round can be heavy: a few by hand per user.
        RateLimiter::for('retention-run', fn (Request $request): Limit => Limit::perHour(10)->by($this->key($request)));
    }

    private function key(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
