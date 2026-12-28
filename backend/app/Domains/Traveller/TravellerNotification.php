<?php

namespace App\Domains\Traveller;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The mails of the traveller account, one class with a kind: confirm (link), reset (link), exists (no link), code and
 * password-changed. The links point to the SPA with the token after the `#`: a fragment is never sent to a server and
 * never reaches the analytics of the site in a request address; the screen removes it from the address bar at once.
 * Sent through the queue.
 */
class TravellerNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const CONFIRM = 'bevestigen';

    public const RESET = 'herstellen';

    public const EXISTS = 'bestaat';

    public const CODE = 'code';

    public const PASSWORD_CHANGED = 'wachtwoord';

    /** `$secret` is the link token (confirm, reset) or the code. */
    public function __construct(public readonly string $kind, public readonly string $secret = '', public readonly bool $repeat = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Beste reiziger,')->salutation('Avanta Reizen');

        return match ($this->kind) {
            self::CONFIRM => $mail->subject('Bevestig je account bij Avanta Reizen')
                ->line('Je hebt een account aangemaakt op de website van Avanta Reizen. Open de link hieronder en log in met je wachtwoord om je e-mailadres te bevestigen. De link is 24 uur geldig.')
                ->lineIf($this->repeat, 'Dit adres was al eerder geregistreerd: gebruik het wachtwoord van die eerste keer. Weet je dat niet meer? Kies dan op de website "Wachtwoord vergeten".')
                ->action('Account bevestigen', self::url('bevestigen', $this->secret))
                ->line('Heb je dit niet zelf gedaan? Dan kun je deze mail negeren; zonder bevestiging verdwijnt het account vanzelf.'),
            self::RESET => $mail->subject('Nieuw wachtwoord voor je account bij Avanta Reizen')
                ->line('Via de link hieronder stel je een nieuw wachtwoord in voor je account. De link is een uur geldig en werkt één keer.')
                ->action('Nieuw wachtwoord kiezen', self::url('wachtwoord-herstellen', $this->secret))
                ->line('Heb je dit niet zelf aangevraagd? Dan kun je deze mail negeren; je wachtwoord blijft hetzelfde.'),
            self::EXISTS => $mail->subject('Je hebt al een account bij Avanta Reizen')
                ->line('Iemand probeerde een account aan te maken met dit e-mailadres, maar daar is al een account voor. Log in met je wachtwoord, of vraag een nieuw wachtwoord aan als je het vergeten bent.')
                ->action('Naar inloggen', self::url('inloggen', ''))
                ->line('Heb je dit niet zelf gedaan? Dan kun je deze mail negeren.'),
            self::CODE => $mail->subject('Je code voor je account bij Avanta Reizen: '.$this->secret)
                ->line('Vul deze code in op de website om je gegevens te downloaden of je wachtwoord te wijzigen. De code is tien minuten geldig.')
                ->line('**'.$this->secret.'**')
                ->line('Heb je dit niet zelf aangevraagd? Dan weet iemand misschien je wachtwoord: stel via "Wachtwoord vergeten" een nieuw wachtwoord in.'),
            default => $mail->subject('Je wachtwoord is gewijzigd')
                ->line('Het wachtwoord van je account bij Avanta Reizen is zojuist gewijzigd. Alle andere sessies zijn beëindigd.')
                ->line('Was jij dit niet? Vraag dan meteen een nieuw wachtwoord aan via de website.'),
        };
    }

    /** The address in the SPA; the base address comes from the configuration, never from a request header. */
    public static function url(string $screen, string $token): string
    {
        $base = rtrim(config()->string('app.url'), '/').'/account/'.$screen;

        return $token === '' ? $base : $base.'#'.$token;
    }
}
