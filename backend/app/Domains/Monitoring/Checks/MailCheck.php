<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Mail\SettingsTransport;
use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;

/**
 * Mail: a mail server and sender must be set, otherwise the app sends nothing (also no alerts of this monitoring).
 */
final class MailCheck implements MonitorCheck
{
    public function __construct(private readonly SettingsTransport $transport) {}

    public function key(): string
    {
        return 'mail';
    }

    public function label(): string
    {
        return 'Mail versturen';
    }

    public function run(): CheckResult
    {
        if (! $this->transport->server()->isConfigured()) {
            return CheckResult::warn('Geen mailserver of afzender ingesteld (Instellingen > E-mail): de app verstuurt geen mail.');
        }

        return CheckResult::ok('Mailserver en afzender zijn ingesteld; mislukte mails staan onder Wachtrij.');
    }
}
