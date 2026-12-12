<?php

namespace App\Domains\Bookings;

use App\Domains\Mail\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirmation to the traveller after booking: reference, trip, amounts and the payment instruction from the
 * settings. Only ordinary data, never special data. Sent through the queue.
 */
class BookingConfirmationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    public function __construct(
        public readonly string $reference,
        public readonly string $tripTitle,
        public readonly string $name,
        public readonly array $rows,
        public readonly string $paymentText,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Bevestiging van je aanmelding '.$this->reference.': '.$this->tripTitle)
            ->greeting('Beste '.MailText::plain($this->name).',')
            ->line('Bedankt voor je aanmelding! We hebben hem goed ontvangen. Hieronder staan je reisgegevens en de bedragen. Klopt er iets niet, antwoord dan op deze mail.');
        MailText::rows($mail, $this->rows);
        foreach (explode("\n", $this->paymentText) as $line) {
            if (trim($line) !== '') {
                $mail->line(trim($line));
            }
        }

        return $mail->line('Referentie voor de omschrijving: '.$this->reference)->salutation('Avanta Reizen');
    }
}
