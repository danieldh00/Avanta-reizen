<?php

namespace App\Domains\Pages;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Pages domain: audit labels and the throttle of the page screens and the block catalog.
 */
class PagesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'page.created' => 'Pagina aangemaakt',
                'page.draft_saved' => 'Concept van pagina opgeslagen',
                'page.draft_discarded' => 'Concept van pagina weggegooid',
                'page.revision_restored' => 'Versie van pagina teruggezet als concept',
                'page.published' => 'Pagina gepubliceerd',
                'page.moved' => 'Pagina verplaatst',
                'page.online' => 'Pagina online gezet',
                'page.offline' => 'Pagina offline gezet',
                'page.deleted' => 'Pagina verwijderd',
            ])
            ->subject(Page::class, 'Pagina'));
        RateLimiter::for('pages', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
