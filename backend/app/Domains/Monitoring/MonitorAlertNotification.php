<?php

namespace App\Domains\Monitoring;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One alert of the monitoring per round: new, worsened, reminded and solved incidents. Own texts only, no personal
 * data. Through the queue like every mail.
 */
class MonitorAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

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
