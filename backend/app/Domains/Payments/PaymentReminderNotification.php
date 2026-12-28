<?php

namespace App\Domains\Payments;

use App\Domains\Mail\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminder to the traveller about the open term (deposit or rest): amount, due date, the payment instruction from the
 * settings and, when online payment is usable, the personal payment link as a button. Only ordinary data, never special
 * data. Sent through the queue.
 */
class PaymentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    public function __construct(
        public readonly string $reference,
        public readonly string $tripTitle,
        public readonly string $name,
        public readonly string $kind,
        public readonly bool $late,
        public readonly array $rows,
        public readonly string $paymentText,
        public readonly string $payLink,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Herinnering: '.$this->kind.' voor '.$this->tripTitle.' ('.$this->reference.')')
            ->greeting('Beste '.MailText::plain($this->name).',')
            ->line($this->late
                ? 'Volgens onze administratie hebben we '.$this->theTerm().' voor je reis nog niet (helemaal) ontvangen. Wil je het bedrag zo snel mogelijk overmaken?'
                : 'Een vriendelijke herinnering: binnenkort vervalt '.$this->theTerm().' voor je reis.')
            ->line('Heb je al betaald, dan kun je deze mail als niet verzonden beschouwen; antwoord gerust als er iets niet klopt.');
        MailText::rows($mail, $this->rows);
        if ($this->payLink !== '') {
            $mail->line('Je kunt direct online betalen met de knop hieronder, of het bedrag overmaken:')
                ->action(ucfirst($this->kind).' online betalen', $this->payLink);
        }
        foreach (explode("\n", $this->paymentText) as $line) {
            if (trim($line) !== '') {
                $mail->line(trim($line));
            }
        }

        return $mail->line('Referentie voor de omschrijving: '.$this->reference)->salutation('Avanta Reizen');
    }

    /** The term with its article: "de aanbetaling", "het restant", "het totaalbedrag". */
    private function theTerm(): string
    {
        return ($this->kind === 'aanbetaling' ? 'de ' : 'het ').$this->kind;
    }
}
