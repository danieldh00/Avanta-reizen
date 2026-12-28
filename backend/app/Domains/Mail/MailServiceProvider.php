<?php

namespace App\Domains\Mail;

use App\Domains\Audit\AuditLabels;
use App\Domains\GoLive\GoLiveCheck;
use App\Domains\GoLive\GoLiveChecklist;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Mail: the settings group E-mail, the transport "avanta" that reads those settings for every message (the default
 * mailer, config/mail.php), the test mail and its throttle.
 */
class MailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SettingsTransport::class, fn (): SettingsTransport => new SettingsTransport(
            fn (): SettingsService => $this->app->make(SettingsService::class),
            $this->app->make(SmtpTransportFactory::class),
            $this->app->make(MailHostGuard::class),
        ));
    }

    public function boot(): void
    {
        $this->app->make(SettingsRegistry::class)->add(MailSettings::group());
        Mail::extend('avanta', fn (): SettingsTransport => $this->app->make(SettingsTransport::class));

        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'mail.test_sent' => 'Testmail verstuurd',
            'mail.test_failed' => 'Testmail mislukt',
        ]));
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Mail', 30, fn (): array => [GoLiveCheck::when(
                $this->app->make(SettingsTransport::class)->server()->isConfigured(),
                'Mailserver en afzender',
                'Ingesteld. Stuur een testmail om te controleren of hij aankomt.',
                'Geen mailserver of afzender ingesteld: aanmelders krijgen geen bevestiging en kantoor geen melding.',
                '/app/beheer/instellingen/e-mail/mailserver',
            )]));
        // A test mail reaches any address: few per user, against misuse as a mail cannon.
        RateLimiter::for('mail-test', function (Request $request): array {
            $id = $request->user()?->getAuthIdentifier();
            $key = is_string($id) ? $id : (string) $request->ip();

            return [Limit::perMinute(5)->by('minute|'.$key), Limit::perDay(30)->by('day|'.$key)];
        });
    }
}
