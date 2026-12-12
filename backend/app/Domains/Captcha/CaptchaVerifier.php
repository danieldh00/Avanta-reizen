<?php

namespace App\Domains\Captcha;

use App\Domains\Settings\SettingsService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache as CacheStore;
use Illuminate\Support\Facades\Http;

/**
 * Checks the reCAPTCHA v3 token of a public form at Google, as the last check after limit, honeypot and time stamp.
 * Use it in every public form endpoint:
 *
 *     $result = $captcha->verify($request->input('captcha_token'), 'aanmelden', $request->ip());
 *     if (! $result->passed) { answer 422 (or 503 when $result->unavailable) with $result->message }
 *
 * The last outcomes (form, outcome, score; never tokens or addresses) are kept for Beheer.
 */
final class CaptchaVerifier
{
    /** The forms that use the captcha; the action of the token must match the form. */
    public const ACTIONS = ['contact', 'aanmelden', 'registreren', 'wachtwoord'];

    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    private const TIMEOUT_SECONDS = 4;

    private const MAX_TOKEN_LENGTH = 4096;

    /** Google's answer for a wrong or missing secret: a configuration fault, not the visitor's. */
    private const CONFIGURATION_ERRORS = ['missing-input-secret', 'invalid-input-secret'];

    private const RECENT_KEY = 'captcha.recent';

    private const RECENT_LIMIT = 20;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly Cache $cache,
    ) {}

    /** Whether the captcha is in use: switch on, a valid site key and a secret. */
    public function active(): bool
    {
        return $this->settings->get(CaptchaSettings::ENABLED) === true
            && preg_match(CaptchaSettings::SITE_KEY_PATTERN, (string) $this->settings->get(CaptchaSettings::SITE_KEY)) === 1
            && $this->settings->get(CaptchaSettings::SECRET) !== '';
    }

    /** The site key for the forms, or '' when the captcha is not in use (the forms then load nothing of Google). */
    public function siteKey(): string
    {
        return $this->active() ? (string) $this->settings->get(CaptchaSettings::SITE_KEY) : '';
    }

    public function verify(mixed $token, string $action, ?string $remoteIp = null): CaptchaResult
    {
        if (! $this->active()) {
            return CaptchaResult::skipped();
        }
        $action = in_array($action, self::ACTIONS, true) ? $action : 'onbekend';
        $token = is_string($token) ? trim($token) : '';
        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return $this->refuse($action, CaptchaOutcome::Missing);
        }
        $answer = $this->askGoogle((string) $this->settings->get(CaptchaSettings::SECRET), $token, $remoteIp);
        if ($answer === null) {
            return $this->degraded($action, CaptchaOutcome::Unreachable);
        }
        if ($this->hasConfigurationError($answer)) {
            return $this->degraded($action, CaptchaOutcome::Misconfigured);
        }

        return $this->judge($action, $answer);
    }

    /**
     * Asks Google whether it knows the stored secret: `ok`, `invalid`, `unreachable` or `not_set`.
     */
    public function checkSecret(): string
    {
        $secret = (string) $this->settings->get(CaptchaSettings::SECRET);
        if ($secret === '') {
            return 'not_set';
        }
        $answer = $this->askGoogle($secret, 'avanta-sleutelcontrole', null);
        if ($answer === null) {
            return 'unreachable';
        }

        return $this->hasConfigurationError($answer) ? 'invalid' : 'ok';
    }

    /**
     * The last outcomes, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(): array
    {
        $events = $this->cache->get(self::RECENT_KEY, []);
        $recent = [];
        foreach (is_array($events) ? $events : [] as $event) {
            if (is_array($event)) {
                /** @var array<string, mixed> $event */
                $recent[] = $event;
            }
        }

        return $recent;
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function judge(string $action, array $answer): CaptchaResult
    {
        if (($answer['success'] ?? false) !== true) {
            return $this->refuse($action, CaptchaOutcome::Failed);
        }
        if (($answer['action'] ?? null) !== $action) {
            return $this->refuse($action, CaptchaOutcome::WrongAction);
        }
        $score = $answer['score'] ?? null;
        $score = is_int($score) || is_float($score) ? (float) $score : null;
        if ($score === null || $score < (float) $this->settings->get(CaptchaSettings::MIN_SCORE)) {
            return $this->refuse($action, CaptchaOutcome::LowScore, $score);
        }
        $this->record($action, CaptchaOutcome::Passed, $score);

        return CaptchaResult::passed(CaptchaOutcome::Passed);
    }

    private function refuse(string $action, CaptchaOutcome $outcome, ?float $score = null): CaptchaResult
    {
        $this->record($action, $outcome, $score);

        return CaptchaResult::refused($outcome);
    }

    /**
     * Google unreachable or the secret wrong: not the visitor's fault. The setting decides whether the form goes on
     * (the other protections still apply) or asks the visitor to try again later.
     */
    private function degraded(string $action, CaptchaOutcome $outcome): CaptchaResult
    {
        $this->record($action, $outcome);

        return $this->settings->get(CaptchaSettings::ON_UNREACHABLE) === 'block'
            ? CaptchaResult::unavailable($outcome)
            : CaptchaResult::passed($outcome);
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function hasConfigurationError(array $answer): bool
    {
        $codes = $answer['error-codes'] ?? [];

        return is_array($codes) && array_intersect(array_map(strval(...), array_filter($codes, is_scalar(...))), self::CONFIGURATION_ERRORS) !== [];
    }

    /**
     * The JSON answer of Google, or null when Google cannot be reached or answers with an error status.
     *
     * @return array<string, mixed>|null
     */
    private function askGoogle(string $secret, string $token, ?string $remoteIp): ?array
    {
        $form = ['secret' => $secret, 'response' => $token];
        if ($remoteIp !== null && $remoteIp !== '') {
            // An IPv4 address behind a dual-stack socket arrives with the prefix ::ffff:; Google gets the plain address.
            $form['remoteip'] = (string) preg_replace('/^::ffff:(?=\d+\.\d+\.\d+\.\d+$)/i', '', $remoteIp);
        }
        try {
            $response = Http::asForm()->timeout(self::TIMEOUT_SECONDS)->post(self::VERIFY_URL, $form);
        } catch (ConnectionException) {
            return null;
        }
        $body = $response->successful() ? $response->json() : null;
        if (! is_array($body)) {
            return null;
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    /**
     * Adds an outcome to the list under a short lock, so simultaneous form posts do not overwrite each other. The list
     * is only an aid for Beheer: when the lock is not free within a second the outcome is left out rather than
     * holding up the visitor.
     */
    private function record(string $action, CaptchaOutcome $outcome, ?float $score = null): void
    {
        $event = ['at' => now()->toIso8601String(), 'action' => $action, 'outcome' => $outcome->value, 'score' => $score];
        try {
            CacheStore::lock(self::RECENT_KEY.'.lock', 2)->block(1, function () use ($event): void {
                $events = $this->recent();
                array_unshift($events, $event);
                $this->cache->forever(self::RECENT_KEY, array_slice($events, 0, self::RECENT_LIMIT));
            });
        } catch (LockTimeoutException) {
            // Busy: this outcome is not listed; the check itself has already been decided.
        }
    }
}
