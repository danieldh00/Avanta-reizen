<?php

namespace App\Domains\Monitoring;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One alert of the monitoring per round: new, worsened, reminded and solved incidents. Own texts only, no personal
 * data. The only alert that does not go through the queue: it also reports that the queue stands still.
 */
class MonitorAlertNotification extends Notification
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(public readonly string $subject, public readonly array $lines) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->greeting('Bewaking van het CRM');
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->line('De stand staat in het CRM onder Beheer > Systeem.')->salutation('Avanta Reizen');
    }
}
