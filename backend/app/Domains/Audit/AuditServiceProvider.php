<?php

namespace App\Domains\Audit;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Audit log: the labels of the screen (one registry; other domains add theirs with
 * `$this->callAfterResolving(AuditLabels::class, ...)` in their own provider) and the limits of the audit routes.
 */
class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLabels::class, fn (): AuditLabels => (new AuditLabels)
            ->actions(['audit.exported' => 'Auditlog geëxporteerd (.xlsx)']));
    }

    public function boot(): void
    {
        RateLimiter::for('audit', fn (Request $request): Limit => Limit::perMinute(60)->by($this->userKey($request)));
        // An export reads up to 50,000 entries: ten per ten minutes per user.
        RateLimiter::for('audit-export', fn (Request $request): Limit => Limit::perMinutes(10, 10)->by($this->userKey($request)));
    }

    private function userKey(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? 'user:'.$id : 'ip:'.$request->ip();
    }
}
