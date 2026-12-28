<?php

namespace App\Domains\Infobrief;

use App\Domains\Mail\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * The mail of one infobrief to one recipient: the greeting (participant by call name, parent or guardian with the name
 * of the participant), the trip and the formatted text, in the mail layout of the app. Sent by SendInfobriefMail,
 * which is already a queue job and sends it directly (`sendNow`), so it is not queued a second time; it implements
 * ShouldQueue because all mail of the app goes through the queue (QueuedMailTest).
 */
class InfobriefNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $subject,
        public readonly string $bodyHtml,
        public readonly string $tripTitle,
        public readonly string $tripDeparture,
        public readonly RecipientRole $role,
        public readonly string $callName,
        public readonly bool $test = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The name comes from the public form: never read it as Markdown (a link in the official mail).
        $name = MailText::plain($this->callName);
        $trip = MailText::plain($this->tripTitle);
        $greeting = $this->role === RecipientRole::Guardian
            ? 'Beste ouder of voogd,'
            : 'Beste '.$name.',';
        $intro = $this->role === RecipientRole::Guardian
            ? 'U ontvangt deze infobrief als ouder of voogd van '.$name.', die meegaat met '.$trip.'.'
            : null;

        return (new MailMessage)
            ->subject(($this->test ? '[Test] ' : '').$this->subject)
            ->markdown('infobrief.mail', [
                'greeting' => $greeting,
                'intro' => $intro,
                'tripTitle' => $trip,
                'tripDeparture' => $this->tripDeparture,
                'bodyHtml' => new HtmlString($this->bodyHtml),
            ]);
    }
}
