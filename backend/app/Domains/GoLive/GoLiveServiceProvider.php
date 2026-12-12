<?php

namespace App\Domains\GoLive;

use Illuminate\Support\ServiceProvider;

/**
 * Go-live check: one checklist per request; the domains add their lines through callAfterResolving.
 */
class GoLiveServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(GoLiveChecklist::class);
    }
}
