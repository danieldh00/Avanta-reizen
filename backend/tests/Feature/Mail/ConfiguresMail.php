<?php

namespace Tests\Feature\Mail;

use App\Domains\Mail\SmtpTransportFactory;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;

/**
 * Saves mail settings the way the screen does, for the mail tests.
 */
trait ConfiguresMail
{
    /**
     * @param  array<string, mixed>  $values
     */
    private function saveMailSettings(string $section, array $values): void
    {
        $group = $this->app->make(SettingsRegistry::class)->group('e-mail');
        $this->assertNotNull($group);
        $target = $group->section($section);
        $this->assertNotNull($target);
        $this->app->make(SettingsService::class)->update($group, $target, $values, null);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function configureMailServer(array $overrides = []): void
    {
        $this->saveMailSettings('mailserver', [
            'mail_host' => '8.8.8.8',
            'mail_port' => 587,
            'mail_user' => 'kantoor@avantareizen.nl',
            'mail_password' => 'geheim-wachtwoord',
            'mail_from_address' => 'info@avantareizen.nl',
            ...$overrides,
        ]);
    }

    private function fakeSmtp(?\Throwable $error = null): RecordingTransportFactory
    {
        $factory = new RecordingTransportFactory($error);
        $this->app->instance(SmtpTransportFactory::class, $factory);

        return $factory;
    }
}
