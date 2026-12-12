<?php

namespace App\Domains\Bookings;

use App\Domains\Mail\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notice to office of a new booking from the public form, with only the ordinary data: never the birth date,
 * church, passport, emergency number or particulars (those are only sealed in the CRM). Replying goes to the
 * traveller. Sent through the queue.
 */
class BookingReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    public function __construct(public readonly string $reference, public readonly string $tripTitle, public readonly string $replyTo, public readonly array $rows) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Nieuwe aanmelding '.$this->reference.': '.$this->tripTitle)
            ->replyTo($this->replyTo)
            ->greeting('Nieuwe aanmelding')
            ->line('Er is een nieuwe aanmelding binnengekomen via de website. De bijzondere gegevens (zoals geboortedatum, paspoort en bijzonderheden) staan alleen versleuteld in het CRM en niet in deze mail.');

        return MailText::rows($mail, $this->rows)->salutation('Avanta Reizen');
    }
}
