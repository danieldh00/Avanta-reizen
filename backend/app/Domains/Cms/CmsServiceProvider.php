<?php

namespace App\Domains\Cms;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * CMS domain (right "content"): audit labels and the throttle for FAQ, menus, list headers and blog terms.
 */
class CmsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'faq_category.created' => 'FAQ-categorie aangemaakt',
                'faq_category.updated' => 'FAQ-categorie gewijzigd',
                'faq_category.deleted' => 'FAQ-categorie verwijderd',
                'faq.created' => 'Veelgestelde vraag aangemaakt',
                'faq.updated' => 'Veelgestelde vraag gewijzigd',
                'faq.deleted' => 'Veelgestelde vraag verwijderd',
                'menu_item.created' => 'Menu-item aangemaakt',
                'menu_item.updated' => 'Menu-item gewijzigd',
                'menu_item.deleted' => 'Menu-item verwijderd',
                'list_header.updated' => 'Kop van lijstpagina gewijzigd',
                'list_header.image_set' => 'Foto van lijstpagina gekozen',
                'post_term.created' => 'Blogcategorie of -tag aangemaakt',
                'post_term.updated' => 'Blogcategorie of -tag gewijzigd',
                'post_term.image_set' => 'Foto van blogcategorie of -tag gekozen',
                'post_term.deleted' => 'Blogcategorie of -tag verwijderd',
            ])
            ->subject(FaqCategory::class, 'FAQ-categorie')
            ->subject(Faq::class, 'Veelgestelde vraag')
            ->subject(MenuItem::class, 'Menu-item')
            ->subject(ListHeader::class, 'Lijstpagina')
            ->subject(PostTerm::class, 'Blogcategorie of -tag'));
        RateLimiter::for('content', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
