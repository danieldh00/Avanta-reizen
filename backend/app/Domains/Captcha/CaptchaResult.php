<?php

namespace App\Domains\Captcha;

/**
 * What a form does with a captcha check: let it through, or refuse it with a message for the visitor (422 for a
 * refused token, 503 when Google cannot be reached and the setting says "Blokkeren").
 */
final readonly class CaptchaResult
{
    public const UNAVAILABLE_MESSAGE = 'De beveiligingscontrole is nu niet beschikbaar. Probeer het over enkele minuten opnieuw.';

    private function __construct(
        public bool $passed,
        public ?CaptchaOutcome $outcome,
        public ?string $message,
        public bool $unavailable,
    ) {}

    /** The captcha is off (switch off or keys missing): nothing was checked. */
    public static function skipped(): self
    {
        return new self(true, null, null, false);
    }

    public static function passed(CaptchaOutcome $outcome): self
    {
        return new self(true, $outcome, null, false);
    }

    public static function refused(CaptchaOutcome $outcome): self
    {
        return new self(false, $outcome, $outcome->visitorMessage(), false);
    }

    public static function unavailable(CaptchaOutcome $outcome): self
    {
        return new self(false, $outcome, self::UNAVAILABLE_MESSAGE, true);
    }
}
