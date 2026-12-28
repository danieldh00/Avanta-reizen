<?php

namespace App\Domains\Contact;

use App\Domains\Audit\AuditLabels;
use App\Domains\Retention\RetentionRules;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Contact: the limits of the CRM screen and of the public form, the audit labels and `contact:demo` (test data).
 */
class ContactServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('messages', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
        // Public form: as many as the old site allowed per visitor (5 per 10 minutes). The ceiling for all visitors
        // counts only valid messages and sits in PublicContactController.
        RateLimiter::for('public-contact', fn (Request $request): Limit => Limit::perMinutes(10, 5)
            ->by('contact-visitor|'.VisitorAddress::limitKey($request))->response(fn () => response()->json(
                ['message' => 'Te veel berichten in korte tijd. Probeer het over tien minuten opnieuw.'], 429)));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'contact_message.handled' => 'Bericht afgehandeld',
                'contact_message.reopened' => 'Bericht heropend',
                'contact_message.deleted' => 'Bericht verwijderd',
            ])
            ->subject(ContactMessage::class, 'Bericht'));
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules->add($this->app->make(ContactMessagesRule::class)));
        if ($this->app->runningInConsole()) {
            $this->commands([SeedDemoMessagesCommand::class]);
        }
    }
}
