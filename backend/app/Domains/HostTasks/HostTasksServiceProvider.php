<?php

namespace App\Domains\HostTasks;

use App\Domains\Audit\AuditLabels;
use App\Domains\GoLive\GoLiveCheck;
use App\Domains\GoLive\GoLiveChecklist;
use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingType;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Server tasks: the internal setting with the tasks ticked off by hand, audit labels, the throttle of ticking off and
 * a line in the go-live check (no task may be open).
 */
class HostTasksServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(SettingsRegistry::class, fn (SettingsRegistry $registry) => $registry->addInternal(
            new SettingField(HostTaskList::DONE_SETTING, SettingType::Text, 'Servertaken met de hand afgevinkt', '', max: 4000),
        ));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'host_task.done' => 'Servertaak met de hand afgevinkt',
            'host_task.reopened' => 'Servertaak weer opengezet',
        ]));
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Server', 10, function (): array {
                $pending = $this->app->make(HostTaskList::class)->view()['pending'];

                return [
                    GoLiveCheck::when(
                        $pending === 0,
                        'Servertaken gedaan',
                        'Alle servertaken zijn gedaan.',
                        $pending === 1 ? 'Er staat 1 servertaak open.' : "Er staan {$pending} servertaken open.",
                        '/app/beheer/servertaken',
                    ),
                    // The file cache driver never removes expired items; the public API caches for 60 seconds.
                    GoLiveCheck::when(
                        config('cache.default') !== 'file',
                        'Cache',
                        'Cache staat op '.(is_string(config('cache.default')) ? config('cache.default') : 'een eigen stuurprogramma').'.',
                        'CACHE_STORE staat op file, dat verlopen items niet opruimt. Zet API_CACHE_STORE op database of redis.',
                    ),
                ];
            }));
        RateLimiter::for('host-tasks', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perHour(60)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
