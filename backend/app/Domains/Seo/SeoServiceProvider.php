<?php

namespace App\Domains\Seo;

use App\Domains\Settings\SettingsRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Findability (SEO): the settings group Vindbaarheid. Redirects and the 404 list follow with the public site (2.A7).
 */
class SeoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(SettingsRegistry::class, fn (SettingsRegistry $registry) => $registry->add(SeoSettings::group()));
    }
}
