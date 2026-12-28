<?php

namespace App\Domains\Monitoring;

use App\Domains\Audit\AuditLabels;
use App\Domains\GoLive\GoLiveChecklist;
use App\Domains\Monitoring\Checks\BackupCheck;
use App\Domains\Monitoring\Checks\DiskCheck;
use App\Domains\Monitoring\Checks\ErrorsCheck;
use App\Domains\Monitoring\Checks\MailCheck;
use App\Domains\Monitoring\Checks\QueueCheck;
use App\Domains\Monitoring\Checks\RetentionCheck;
use App\Domains\Monitoring\Checks\SchedulerCheck;
use App\Domains\Monitoring\Checks\VaultCheck;
use App\Domains\Retention\RetentionRules;
use App\Domains\Settings\SettingsRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Monitoring and log book: the checks, the settings group Systeem, the scheduler heartbeat (every minute), the round
 * every five minutes, the retention of the log book and the throttles of the screens.
 */
class MonitoringServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MonitorChecks::class, fn (): MonitorChecks => (new MonitorChecks)
            ->add(new QueueCheck)
            ->add(new SchedulerCheck)
            ->add($this->app->make(MailCheck::class))
            ->add($this->app->make(DiskCheck::class))
            ->add($this->app->make(BackupCheck::class))
            ->add(new VaultCheck)
            ->add($this->app->make(ErrorsCheck::class))
            ->add($this->app->make(RetentionCheck::class)));
    }

    public function boot(): void
    {
        $this->app->make(SettingsRegistry::class)->add(MonitoringSettings::group());
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules->add($this->app->make(AppLogsRule::class)));
        if ($this->app->runningInConsole()) {
            $this->commands([RunMonitorCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => Cache::forever(SchedulerCheck::HEARTBEAT_KEY, now()->getTimestamp()))
                ->name('monitoring:scheduler-heartbeat')
                ->everyMinute();
            // The lock expires after ten minutes: one left behind by a power cut must not stop the monitoring for a day.
            $schedule->command(RunMonitorCommand::class)->everyFiveMinutes()->withoutOverlapping(10);
        });
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions(['monitor.checked' => 'Bewaking met de hand uitgevoerd', 'monitor.test_alert' => 'Testmelding van de bewaking verstuurd']));
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Bewaking en back-up', 40, fn (): array => $this->app->make(MonitoringGoLiveChecks::class)()));

        RateLimiter::for('monitoring', fn (Request $request): Limit => Limit::perMinute(60)->by($this->key($request)));
        RateLimiter::for('monitoring-run', fn (Request $request): Limit => Limit::perMinute(5)->by($this->key($request)));
    }

    private function key(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
