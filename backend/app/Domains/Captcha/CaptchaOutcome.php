<?php

namespace App\Domains\Captcha;

/**
 * The outcome of one captcha check, as shown in Beheer under "Laatste controles".
 */
enum CaptchaOutcome: string
{
    case Passed = 'ok';
    case Missing = 'missing';
    case Failed = 'failed';
    case WrongAction = 'wrong_action';
    case LowScore = 'low_score';
    case Unreachable = 'unreachable';
    case Misconfigured = 'misconfigured';

    public function label(): string
    {
        return match ($this) {
            self::Passed => 'Doorgelaten',
            self::Missing => 'Geweigerd: geen token (JavaScript uit of adblocker)',
            self::Failed => 'Geweigerd: token ongeldig of verlopen',
            self::WrongAction => 'Geweigerd: token van een ander formulier',
            self::LowScore => 'Geweigerd: score te laag',
            self::Unreachable => 'Google niet bereikbaar',
            self::Misconfigured => 'Geheime sleutel klopt niet',
        };
    }

    /**
     * The message for the visitor when the form is refused; null when the outcome lets the form through or depends
     * on the setting "Als Google niet bereikbaar is".
     */
    public function visitorMessage(): ?string
    {
        return match ($this) {
            self::Missing => 'De beveiligingscontrole is niet uitgevoerd. Zet JavaScript aan, schakel een eventuele adblocker voor deze pagina uit en probeer het opnieuw.',
            self::Failed => 'De beveiligingscontrole is mislukt of verlopen. Probeer het opnieuw.',
            self::WrongAction => 'De beveiligingscontrole hoort niet bij dit formulier. Laad de pagina opnieuw en probeer het nog eens.',
            self::LowScore => 'We konden niet vaststellen dat je geen robot bent. Probeer het later opnieuw of neem telefonisch contact met ons op.',
            self::Passed, self::Unreachable, self::Misconfigured => null,
        };
    }
}
