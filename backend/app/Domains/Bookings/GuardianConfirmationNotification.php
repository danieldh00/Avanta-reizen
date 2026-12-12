<?php

namespace App\Domains\Bookings;

use App\Domains\Mail\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirmation to the parent or guardian of a participant under 16: who was booked for which trip, and that consent
 * was given in their name, so a parent notices when a child ticked it. The greeting is fixed; the names only appear
 * escaped in the rows. Only names and the trip, never special data. Sent through the queue.
 */
class GuardianConfirmationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    public function __construct(public readonly string $reference, public readonly string $tripTitle, public readonly array $rows) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Aanmelding '.$this->reference.' met uw toestemming: '.$this->tripTitle)
            ->greeting('Beste ouder of voogd,')
            ->line('De deelnemer hieronder is aangemeld voor een reis van Avanta Reizen. Omdat de deelnemer jonger is dan 16 jaar, is bij de aanmelding aangegeven dat u als ouder of voogd toestemming geeft voor de aanmelding en voor het vastleggen van de gegevens.')
            ->line('Klopt dit niet, of wilt u de toestemming intrekken? Antwoord dan op deze mail of neem contact met ons op.');

        return MailText::rows($mail, $this->rows)->salutation('Avanta Reizen');
    }
}
