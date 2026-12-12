<?php

namespace App\Domains\Guides;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Guides domain: audit labels and the throttle for the screen Reisleiders.
 */
class GuidesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'guide.created' => 'Reisleider aangemaakt',
                'guide.updated' => 'Reisleider gewijzigd',
                'guide.photo_set' => 'Foto van reisleider gekozen',
                'guide.gallery_set' => 'Galerij van reisleider gewijzigd',
                'guide.deleted' => 'Reisleider verwijderd',
            ])
            ->subject(Guide::class, 'Reisleider'));
        RateLimiter::for('guides', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
