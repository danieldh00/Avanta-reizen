<?php

namespace App\Domains\Mail;

use App\Domains\Settings\SettingsService;

/**
 * The mail server settings at the moment of sending. Read fresh for every message, so a change under Instellingen >
 * E-mail applies to the next mail without restarting the queue worker.
 */
final readonly class MailServer
{
    public function __construct(
        public MailMode $mode,
        public string $host,
        public int $port,
        public bool $implicitTls,
        public string $username,
        public string $password,
        public string $fromName,
        public string $fromAddress,
        public string $replyTo,
    ) {}

    public static function fromSettings(SettingsService $settings): self
    {
        $text = fn (string $key): string => (string) $settings->get($key);

        return new self(
            MailMode::tryFrom($text(MailSettings::MODE)) ?? MailMode::Smtp,
            $text(MailSettings::HOST),
            (int) $settings->get(MailSettings::PORT),
            (bool) $settings->get(MailSettings::IMPLICIT_TLS),
            $text(MailSettings::USERNAME),
            $text(MailSettings::PASSWORD),
            $text(MailSettings::FROM_NAME),
            $text(MailSettings::FROM_ADDRESS),
            $text(MailSettings::REPLY_TO),
        );
    }

    /** Without a server and a sender the app sends nothing (the same rule as the current app). */
    public function isConfigured(): bool
    {
        return $this->host !== '' && $this->fromAddress !== '';
    }

    /** Only SMTP logs in, and only when a user name is set; a connector never sends credentials. */
    public function logsIn(): bool
    {
        return $this->mode === MailMode::Smtp && $this->username !== '';
    }
}
