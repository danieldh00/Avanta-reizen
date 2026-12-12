<?php

namespace App\Domains\Redirects;

use App\Domains\Audit\AuditLabels;
use Illuminate\Support\ServiceProvider;

/**
 * Redirects domain: audit labels of the redirects screen (the throttle "content" is shared with the CMS).
 */
class RedirectsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'redirect.created' => 'Doorverwijzing aangemaakt',
                'redirect.updated' => 'Doorverwijzing gewijzigd',
                'redirect.deleted' => 'Doorverwijzing verwijderd',
            ])
            ->subject(Redirect::class, 'Doorverwijzing'));
    }
}
