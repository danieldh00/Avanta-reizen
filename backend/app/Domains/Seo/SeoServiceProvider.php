<?php

namespace App\Domains\Seo;

use App\Domains\GoLive\GoLiveChecklist;
use App\Domains\Settings\SettingsRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Findability (SEO): the settings group Vindbaarheid and its lines of the go-live check. Redirects and the 404 list follow with the public site (2.A7).
 */
class SeoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(SettingsRegistry::class, fn (SettingsRegistry $registry) => $registry->add(SeoSettings::group()));
        // Last group: letting search engines in is the very last step of the go-live.
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Vindbaarheid', 90, fn (): array => $this->app->make(SeoGoLiveChecks::class)()));
    }
}
