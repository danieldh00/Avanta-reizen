<?php

namespace App\Domains\Mail;

use Throwable;

/**
 * Turns a failed send into Dutch advice for the screen. Only the SMTP reply code is used, never the server's reply
 * text, which can contain addresses or server details.
 */
final class MailFailure
{
    public static function advice(Throwable $error): string
    {
        if ($error instanceof MailHostRejected) {
            return $error->getMessage();
        }
        $text = $error->getMessage();
        $code = preg_match('/got code "(\d{3})"/', $text, $match) === 1 ? (int) $match[1] : (int) $error->getCode();

        return match (true) {
            str_contains($text, 'STARTTLS') || ($code === 0 && str_contains($text, 'TLS')) => 'De beveiligde verbinding met de mailserver lukt niet; er is niets verstuurd. Controleer de poort (587 met STARTTLS of 465 met SSL/TLS) en of de server een geldig certificaat heeft.',
            str_contains($text, 'Connection could not be established') || str_contains($text, 'timed out') || str_contains($text, 'Connection to') => 'De mailserver is niet bereikbaar. Controleer de servernaam en de poort (587 met STARTTLS, 465 met SSL/TLS of 25 voor een connector).',
            in_array($code, [530, 534, 535], true) => 'De mailserver weigert de gebruikersnaam of het wachtwoord. Bij Microsoft 365 of Gmail is vaak een app-wachtwoord nodig.',
            in_array($code, [550, 551, 553, 554], true) && preg_match('/sender|send as|afzender/i', $text) === 1 => 'De mailserver weigert het afzenderadres. Gebruik een afzender waarvoor deze mailserver mag versturen (bij een connector: een domein van de eigen organisatie).',
            $code >= 400 && $code < 600 => "De mailserver weigert de mail (code {$code}).",
            default => 'De mail is niet verstuurd: de mailserver gaf een onverwacht antwoord.',
        };
    }
}
