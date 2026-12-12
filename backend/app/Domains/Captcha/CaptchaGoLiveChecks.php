<?php

namespace App\Domains\Captcha;

use App\Domains\GoLive\GoLiveCheck;

/**
 * Go-live line for the captcha on the public forms.
 */
final class CaptchaGoLiveChecks
{
    public function __construct(private readonly CaptchaVerifier $captcha) {}

    /**
     * @return list<GoLiveCheck>
     */
    public function __invoke(): array
    {
        return [GoLiveCheck::when(
            $this->captcha->active(),
            'Captcha op de formulieren',
            'Aan, met een sitesleutel en een geheime sleutel. Controleer de sleutel eenmalig met de knop onder de instelling.',
            'Uit, of de sitesleutel of geheime sleutel ontbreekt.',
            '/app/beheer/instellingen/toegang/captcha',
        )];
    }
}
