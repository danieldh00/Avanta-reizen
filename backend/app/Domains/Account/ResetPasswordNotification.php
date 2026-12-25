<?php

namespace App\Domains\Account;

use App\Domains\Identity\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mail with a link to choose a new password in the SPA (/wachtwoord-herstellen). Valid for 60 minutes
 * (auth.passwords.users). Sent through the queue.
 */
class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Nieuw wachtwoord voor het CRM van Avanta Reizen')
            ->greeting('Hallo '.$notifiable->name.',')
            ->line('Je hebt gevraagd om een nieuw wachtwoord. Kies het via de knop hieronder.')
            ->action('Nieuw wachtwoord kiezen', $this->url($notifiable))
            ->line('Deze link werkt 60 minuten. Heb je dit niet zelf gevraagd? Dan hoef je niets te doen.')
            ->salutation('Avanta Reizen');
    }

    /**
     * Link to the SPA; the base address comes from APP_URL, never from a request header.
     * The token stands after the #, so it is never sent to a server and ends up in no access log.
     */
    public function url(User $notifiable): string
    {
        $base = rtrim(config()->string('app.url'), '/');

        return $base.'/wachtwoord-herstellen#'.http_build_query(['token' => $this->token, 'email' => $notifiable->email]);
    }
}
