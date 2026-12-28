<?php

namespace App\Domains\Users;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Security mail to the old address after an administrator changed the login address of an account. The new address is
 * left out: the old mailbox may belong to someone else by now. Sent through the queue.
 */
class EmailChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $name, public readonly CarbonImmutable $changedAt) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->changedAt->setTimezone('Europe/Amsterdam')->format('d-m-Y \o\m H:i');

        return (new MailMessage)
            ->subject('Het e-mailadres van je account is gewijzigd')
            ->greeting('Hallo '.$this->name.',')
            ->line("Een beheerder heeft het e-mailadres van je account voor het CRM van Avanta Reizen gewijzigd op {$when}. Met dit adres kun je niet meer inloggen.")
            ->line('Klopt dit niet? Meld het dan bij de beheerder.')
            ->salutation('Avanta Reizen');
    }
}
