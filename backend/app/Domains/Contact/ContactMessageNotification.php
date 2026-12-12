<?php

namespace App\Domains\Contact;

use App\Domains\Mail\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notice to office of a new message from the contact form. Replying goes to the sender. The visitor's text is escaped
 * for Markdown, so it can never become a link or a heading. Sent through the queue.
 */
class ContactMessageNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    public function __construct(public readonly string $subjectLine, public readonly string $replyTo, public readonly array $rows, public readonly string $body) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Nieuw bericht via de website: '.$this->subjectLine)
            ->replyTo($this->replyTo)
            ->greeting('Nieuw bericht via het contactformulier')
            ->line('Er is een bericht binnengekomen via het contactformulier op de website. Antwoorden op deze mail gaat naar de afzender.');
        MailText::rows($mail, $this->rows);
        foreach (preg_split('/\R/u', $this->body) ?: [] as $line) {
            if (trim($line) !== '') {
                $mail->line(MailText::plain($line));
            }
        }

        return $mail->salutation('Avanta Reizen');
    }
}
