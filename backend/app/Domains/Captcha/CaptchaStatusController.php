<?php

namespace App\Domains\Captcha;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/beheer/captcha: whether the captcha is in use and the last outcomes (form, outcome, score; never tokens or
 * addresses). Right "systeem".
 */
class CaptchaStatusController
{
    public function __invoke(CaptchaVerifier $captcha): JsonResponse
    {
        return response()->json([
            'active' => $captcha->active(),
            'recent' => array_map(self::event(...), $captcha->recent()),
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array{at: string, form: string, outcome: string, label: string, score: float|null}
     */
    private static function event(array $event): array
    {
        $outcome = CaptchaOutcome::tryFrom(is_string($event['outcome'] ?? null) ? $event['outcome'] : '');
        $score = $event['score'] ?? null;

        return [
            'at' => is_string($event['at'] ?? null) ? $event['at'] : '',
            'form' => is_string($event['action'] ?? null) ? $event['action'] : 'onbekend',
            'outcome' => $outcome->value ?? 'onbekend',
            'label' => $outcome?->label() ?? 'Onbekend',
            'score' => is_int($score) || is_float($score) ? (float) $score : null,
        ];
    }
}
