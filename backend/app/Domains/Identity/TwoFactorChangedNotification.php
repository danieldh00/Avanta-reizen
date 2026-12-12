<?php

namespace App\Domains\Identity;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Security mail when two-factor authentication is switched on or off (by the user, or off by an administrator).
 * Tells the user what to do when it was not them. Sent through the queue.
 */
class TwoFactorChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly bool $enabled, public readonly CarbonImmutable $changedAt, public readonly bool $byAdministrator = false) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $when = $this->changedAt->setTimezone('Europe/Amsterdam')->format('d-m-Y \o\m H:i');
        $mail = (new MailMessage)->greeting('Hallo '.$notifiable->name.',');

        if ($this->enabled) {
            return $mail->subject('Tweestapsverificatie aangezet')
                ->line("Op {$when} is tweestapsverificatie aangezet voor je account voor het CRM van Avanta Reizen.")
                ->line('Bewaar je herstelcodes op een veilige plek.')
                ->line('Was jij dit niet? Kies dan meteen een nieuw wachtwoord via "Wachtwoord vergeten" en meld het bij de beheerder.')
                ->salutation('Avanta Reizen');
        }

        return $mail->subject('Tweestapsverificatie uitgezet')
            ->line($this->byAdministrator
                ? "Op {$when} heeft een beheerder de tweestapsverificatie van je account voor het CRM van Avanta Reizen uitgezet."
                : "Op {$when} is de tweestapsverificatie van je account voor het CRM van Avanta Reizen uitgezet.")
            ->line('Was dit niet de bedoeling? Meld het bij de beheerder en zet het weer aan onder Mijn account.')
            ->salutation('Avanta Reizen');
    }
}
