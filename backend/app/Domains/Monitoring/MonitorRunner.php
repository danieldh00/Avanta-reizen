<?php

namespace App\Domains\Monitoring;

use App\Domains\Mail\SettingsTransport;
use App\Domains\Settings\SettingsService;
use App\Support\Net\PublicHttp;
use App\Support\Net\PublicUrlRejected;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * One round of the monitoring: runs every check, opens, worsens and closes incidents, sends one alert for what changed
 * (mail and webhook) or a reminder, and calls the heartbeat while no error is open. The last results are kept in the
 * cache for the screen. Alerts and log lines never contain the webhook or heartbeat address.
 */
class MonitorRunner
{
    public const RESULTS_KEY = 'monitoring:last-round';

    /** A round runs every five minutes; an older last round means the planner stands still. */
    private const OUTDATED_AFTER_MINUTES = 15;

    /** Cache key per channel with the lines of an alert that did not get through yet. */
    private const UNDELIVERED_KEY = 'monitoring:undelivered:';

    /** A failed alert is tried again every round for this many rounds (an hour), after that once per this many rounds. */
    private const RETRY_ROUNDS = 12;

    /** At most this many waiting lines, the newest. */
    private const MAX_WAITING_LINES = 20;

    /** One round at a time sends; longer than the time-out of the mail server or the webhook. */
    private const SENDING_SECONDS = 120;

    public function __construct(
        private readonly MonitorChecks $checks,
        private readonly SettingsService $settings,
        private readonly PublicHttp $http,
        private readonly SettingsTransport $transport,
    ) {}

    /**
     * @return array{checked_at: string, outdated: bool, checks: list<array{key: string, label: string, state: string, message: string}>}
     */
    public function run(): array
    {
        $now = CarbonImmutable::now();
        $results = [];
        foreach ($this->checks->all() as $check) {
            try {
                $result = $check->run();
            } catch (Throwable $error) {
                Log::warning('Controle van de bewaking mislukt', ['check' => $check->key(), 'exception' => $error]);
                $result = CheckResult::error('De controle zelf liep vast (zie Logboek).');
            }
            $results[] = ['key' => $check->key(), 'label' => $check->label(), 'state' => $result->state->value, 'message' => $result->message];
        }
        $round = ['checked_at' => $now->toIso8601String(), 'checks' => $results];
        Cache::forever(self::RESULTS_KEY, $round);

        $shown = [...$round, 'outdated' => false];

        if ($this->settings->get(MonitoringSettings::ENABLED) !== true) {
            return $shown;
        }
        $lines = $this->updateIncidents($results, $now);
        foreach (['mail', 'webhook'] as $channel) {
            $this->deliver($channel, $lines);
        }
        $this->heartbeat();

        return $shown;
    }

    /**
     * The last round as the screen shows it, or null before the first round. "outdated": no round for a while, so the
     * states say nothing about now (the check that sees a stopped planner runs in that planner).
     *
     * @return array{checked_at: string, outdated: bool, checks: list<array{key: string, label: string, state: string, message: string}>}|null
     */
    public function lastRound(): ?array
    {
        $round = Cache::get(self::RESULTS_KEY);

        if (! is_array($round) || ! is_string($round['checked_at'] ?? null)) {
            return null;
        }
        $round['outdated'] = CarbonImmutable::parse($round['checked_at'])->lt(now()->subMinutes(self::OUTDATED_AFTER_MINUTES));

        // @phpstan-ignore return.type (written by run() in exactly this shape)
        return $round;
    }

    /**
     * @param  list<array{key: string, label: string, state: string, message: string}>  $results
     * @return list<string> alert lines for what changed or needs a reminder
     */
    private function updateIncidents(array $results, CarbonImmutable $now): array
    {
        $repeatHours = (int) $this->settings->get(MonitoringSettings::REPEAT_HOURS);
        $lines = [];
        DB::transaction(function () use ($results, $now, $repeatHours, &$lines): void {
            // One round at a time (planner and a manual round can overlap): a row lock does not cover an incident
            // that does not exist yet, so two rounds could both open one and hit the unique index.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['monitoring:round']);
            $open = MonitorIncident::query()->whereNull('closed_at')->get()->keyBy('check_key');
            foreach ($results as $result) {
                $incident = $open->get($result['key']);
                $problem = in_array($result['state'], [CheckState::Warn->value, CheckState::Error->value], true);
                $severity = $result['state'] === CheckState::Error->value ? 'error' : 'warn';
                $label = $result['label'];
                if ($problem && $incident === null) {
                    MonitorIncident::create(['check_key' => $result['key'], 'severity' => $severity, 'message' => $result['message'], 'opened_at' => $now, 'notified_at' => $now]);
                    $lines[] = ($severity === 'error' ? 'Probleem' : 'Waarschuwing').": {$label}. {$result['message']}";
                } elseif ($problem) {
                    $worse = $severity === 'error' && $incident->severity === 'warn';
                    $remind = $repeatHours > 0 && ($incident->notified_at ?? $incident->opened_at)->lt($now->subHours($repeatHours));
                    // Always the current severity: an error that became a warning no longer stops the heartbeat.
                    $incident->forceFill(['severity' => $severity, 'message' => $result['message']]);
                    if ($worse || $remind) {
                        $incident->notified_at = $now;
                        $lines[] = ($worse ? 'Erger geworden' : 'Nog steeds open').": {$label}. {$result['message']}";
                    }
                    $incident->save();
                } elseif ($incident !== null) {
                    $incident->forceFill(['closed_at' => $now])->save();
                    $lines[] = "Opgelost: {$label}.";
                }
            }
        });

        return $lines;
    }

    /**
     * Sends the new lines through one channel, together with lines that did not get through in earlier rounds. The
     * incident is already recorded as reported, so without this a mail server that is away for one round would cost the
     * alert. Lines wait until they get through: with reminders switched off nothing else would report the incident.
     *
     * Two rounds can overlap (planner and "Nu controleren"). New lines are therefore stored first, one round at a time
     * sends, and only what was sent is removed. A round that finds another one sending leaves its lines for the next.
     *
     * @param  list<string>  $lines
     */
    private function deliver(string $channel, array $lines): void
    {
        $key = self::UNDELIVERED_KEY.$channel;
        $rounds = $this->changeWaiting($key, function (array $waiting) use ($lines): array {
            foreach ($lines as $line) {
                $waiting['lines'][] = ['id' => Str::random(16), 'text' => $line];
            }

            return [
                'lines' => array_slice($waiting['lines'], -self::MAX_WAITING_LINES),
                'rounds' => $lines === [] ? $waiting['rounds'] + 1 : 0,
            ];
        })['rounds'];
        if ($rounds > self::RETRY_ROUNDS && $rounds % self::RETRY_ROUNDS !== 0) {
            return;
        }
        Cache::lock($key.':sending', self::SENDING_SECONDS)->get(function () use ($channel, $key): void {
            $sending = $this->waiting($key)['lines'];
            if ($sending === []) {
                return;
            }
            $subject = 'Bewaking Avanta: '.count($sending).' '.(count($sending) === 1 ? 'melding' : 'meldingen');
            if ($this->send($channel, $subject, array_column($sending, 'text')) === false) {
                return;
            }
            $sent = array_column($sending, 'id');
            $this->changeWaiting($key, fn (array $waiting): array => [
                'lines' => array_values(array_filter($waiting['lines'], fn (array $line): bool => ! in_array($line['id'], $sent, true))),
                'rounds' => 0,
            ]);
        });
    }

    /**
     * @return array{lines: list<array{id: string, text: string}>, rounds: int} rounds: how often in a row it failed
     */
    private function waiting(string $key): array
    {
        $waiting = Cache::get($key);

        // @phpstan-ignore return.type (written by changeWaiting() in exactly this shape)
        return is_array($waiting) ? $waiting : ['lines' => [], 'rounds' => 0];
    }

    /**
     * Reads, changes and stores the waiting lines of a channel under a short lock. The lock expires before the wait
     * for it ends, so a round that was killed never blocks the next one.
     *
     * @param  callable(array{lines: list<array{id: string, text: string}>, rounds: int}): array{lines: list<array{id: string, text: string}>, rounds: int}  $change
     * @return array{lines: list<array{id: string, text: string}>, rounds: int}
     */
    private function changeWaiting(string $key, callable $change): array
    {
        $lock = Cache::lock($key.':change', 5);
        $lock->block(10);
        try {
            $waiting = $change($this->waiting($key));
            if ($waiting['lines'] === []) {
                Cache::forget($key);
            } else {
                Cache::put($key, $waiting, now()->addDay());
            }

            return $waiting;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<string>  $lines
     * @return bool|null worked, failed, or null when the channel is not set
     */
    private function send(string $channel, string $subject, array $lines): ?bool
    {
        if ($channel === 'mail') {
            $email = (string) $this->settings->get(MonitoringSettings::EMAIL);
            $email = $email !== '' ? $email : (string) $this->settings->get('notify_email');

            return $email === '' ? null : $this->call('mail', fn () => $this->mail($email, $subject, $lines));
        }
        $webhook = (string) $this->settings->get(MonitoringSettings::WEBHOOK_URL);

        return $webhook === '' ? null : $this->call('webhook', fn () => $this->http->to($webhook)->post($webhook, ['text' => $subject, 'content' => implode("\n", $lines)])->throw());
    }

    /**
     * A test alert through every channel that is set, plus the heartbeat (also while an error is open).
     *
     * @return array{mail: bool|null, webhook: bool|null, heartbeat: bool|null} per channel: worked, failed or not set
     */
    public function test(): array
    {
        $url = (string) $this->settings->get(MonitoringSettings::HEARTBEAT_URL);

        $subject = 'Bewaking Avanta: testmelding';
        $lines = ['Dit is een testmelding. Komt deze aan, dan werken de meldingen van de bewaking.'];

        return [
            'mail' => $this->send('mail', $subject, $lines),
            'webhook' => $this->send('webhook', $subject, $lines),
            'heartbeat' => $url === '' ? null : $this->beat($url),
        ];
    }

    /**
     * Sends the alert at once, not through the queue: "the worker does not run" has to arrive while the worker does not
     * run. The scheduler can wait for the mail server (at most the time-out of the transport).
     *
     * @param  list<string>  $lines
     */
    private function mail(string $email, string $subject, array $lines): void
    {
        if (! $this->transport->server()->isConfigured()) {
            throw new RuntimeException('Geen mailserver of afzender ingesteld.');
        }
        Notification::sendNow((new AnonymousNotifiable)->route('mail', $email), new MonitorAlertNotification($subject, $lines));
    }

    /** Calls the heartbeat address while no error incident is open. */
    private function heartbeat(): void
    {
        $url = (string) $this->settings->get(MonitoringSettings::HEARTBEAT_URL);
        if ($url === '' || MonitorIncident::query()->whereNull('closed_at')->where('severity', 'error')->exists()) {
            return;
        }
        $this->beat($url);
    }

    private function beat(string $url): bool
    {
        return $this->call('heartbeat', fn () => $this->http->to($url)->get($url)->throw());
    }

    /**
     * An outgoing call that may fail without stopping the round; the log names the kind of call, never the address.
     */
    private function call(string $kind, callable $request): bool
    {
        try {
            $request();

            return true;
        } catch (PublicUrlRejected $rejected) {
            Log::warning("Bewaking: {$kind} niet aangeroepen. {$rejected->getMessage()}");
        } catch (Throwable $error) {
            Log::warning("Bewaking: {$kind} mislukt (".$error::class.').');
        }

        return false;
    }
}
