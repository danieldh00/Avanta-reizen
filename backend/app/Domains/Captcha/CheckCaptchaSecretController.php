<?php

namespace App\Domains\Captcha;

use Illuminate\Http\JsonResponse;

/**
 * POST /api/beheer/captcha/controleren: asks Google whether it knows the stored secret. Right "systeem"; at most 10
 * per ten minutes per user (each check is a request to Google). Always 200: the result says whether the secret is right.
 */
class CheckCaptchaSecretController
{
    private const MESSAGES = [
        'ok' => 'Google kent deze geheime sleutel.',
        'invalid' => 'Google kent deze geheime sleutel niet. Kopieer hem opnieuw uit de reCAPTCHA-console.',
        'unreachable' => 'Google is nu niet bereikbaar vanaf de server. Probeer het later opnieuw.',
        'not_set' => 'Er is nog geen geheime sleutel opgeslagen.',
    ];

    public function __invoke(CaptchaVerifier $captcha): JsonResponse
    {
        $result = $captcha->checkSecret();

        return response()->json(['result' => $result, 'message' => self::MESSAGES[$result] ?? self::MESSAGES['unreachable']]);
    }
}
