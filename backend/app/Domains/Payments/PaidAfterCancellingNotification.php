<?php

namespace App\Domains\Payments;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notice to office: an online payment came in for a booking that was cancelled meanwhile. Only the reference and the
 * amount, no name. Sent through the queue.
 */
class PaidAfterCancellingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $reference, public readonly string $amount) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Betaling ontvangen voor geannuleerde aanmelding '.$this->reference)
            ->greeting('Betaling na annuleren')
            ->line('Voor aanmelding '.$this->reference.' is '.$this->amount.' online betaald, nadat de aanmelding was geannuleerd.')
            ->line('Betaal het bedrag terug of verreken het met de annuleringskosten. De aanmelding staat in het CRM bij Betalingen, weergave "Geannuleerd met betaling".')
            ->salutation('Avanta Reizen');
    }
}
