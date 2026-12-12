<?php

namespace App\Domains\Mail;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The test mail from Instellingen > E-mail. The only mail that does not go through the queue: it is sent at once so
 * the screen can say whether the mail server works, with the layout of every other mail.
 */
class TestMailNotification extends Notification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Always the transport of the settings, also where another default mailer is configured (tests, local).
        return (new MailMessage)
            ->mailer('avanta')
            ->subject('Testmail van Avanta Reizen')
            ->greeting('Hallo,')
            ->line('Dit is een testmail vanuit Instellingen > E-mail. De mailserver werkt: de app kan e-mail versturen.')
            ->line('Zo zien de mails van de app eruit, met het logo, de titelbalk en de voettekst uit de mail-opmaak.')
            ->salutation('Avanta Reizen');
    }
}
