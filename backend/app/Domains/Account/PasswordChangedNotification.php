<?php

namespace App\Domains\Account;

use App\Domains\Identity\User;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Security mail after a changed or reset password (not after the first password from an invitation). Tells the
 * user what to do when it was not them. Sent through the queue.
 */
class PasswordChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly CarbonImmutable $changedAt) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $when = $this->changedAt->setTimezone('Europe/Amsterdam')->format('d-m-Y \o\m H:i');

        return (new MailMessage)
            ->subject('Je wachtwoord is gewijzigd')
            ->greeting('Hallo '.$notifiable->name.',')
            ->line("Het wachtwoord van je account voor het CRM van Avanta Reizen is gewijzigd op {$when}.")
            ->line('Je bent op je andere apparaten uitgelogd.')
            ->line('Was jij dit niet? Kies dan meteen een nieuw wachtwoord via "Wachtwoord vergeten" en meld het bij de beheerder.')
            ->salutation('Avanta Reizen');
    }
}
