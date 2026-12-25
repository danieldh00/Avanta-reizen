<?php

namespace App\Domains\Users;

use App\Domains\Identity\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitation mail with a link to set a password in the SPA (/wachtwoord-instellen). The link holds the token and the
 * address; it is valid for 72 hours (auth.passwords.invites). Sent through the queue.
 */
class InviteNotification extends Notification implements ShouldQueue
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
            ->subject('Je account voor het CRM van Avanta Reizen')
            ->greeting('Hallo '.$notifiable->name.',')
            ->line('Er is een account voor je aangemaakt. Kies een wachtwoord om in te loggen.')
            ->action('Wachtwoord instellen', $this->url($notifiable))
            ->line('Deze link werkt 72 uur. Daarna kan de beheerder een nieuwe uitnodiging sturen.')
            ->salutation('Avanta Reizen');
    }

    /**
     * Link to the SPA; the base address comes from APP_URL, never from a request header.
     * The token stands after the #, so it is never sent to a server and ends up in no access log.
     */
    public function url(User $notifiable): string
    {
        $base = rtrim(config()->string('app.url'), '/');

        return $base.'/wachtwoord-instellen#'.http_build_query(['token' => $this->token, 'email' => $notifiable->email]);
    }
}
