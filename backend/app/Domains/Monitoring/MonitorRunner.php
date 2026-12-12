<?php

namespace App\Domains\Monitoring;

use App\Domains\Settings\SettingsService;
use App\Support\Net\PublicHttp;
use App\Support\Net\PublicUrlRejected;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * One round of the monitoring: runs every check, opens, worsens and closes incidents, sends one alert for what changed
 * (mail and webhook) or a reminder, and calls the heartbeat while no error is open. The last results are kept in the
 * cache for the screen. Alerts and log lines never contain the webhook or heartbeat address.
 */
class MonitorRunner
{
    public const RESULTS_KEY = 'monitoring:last-round';

    public function __construct(
        private readonly MonitorChecks $checks,
        private readonly SettingsService $settings,
        private readonly PublicHttp $http,
    ) {}

    /**
     * @return array{checked_at: string, checks: list<array{key: string, label: string, state: string, message: string}>}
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

        if ($this->settings->get(MonitoringSettings::ENABLED) !== true) {
            return $round;
        }
        $lines = $this->updateIncidents($results, $now);
        if ($lines !== []) {
            $this->alert($lines);
        }
        $this->heartbeat();

        return $round;
    }

    /**
     * The last round as the screen shows it, or null before the first round.
     *
     * @return array{checked_at: string, checks: list<array{key: string, label: string, state: string, message: string}>}|null
     */
    public function lastRound(): ?array
    {
        $round = Cache::get(self::RESULTS_KEY);

        // @phpstan-ignore return.type (written by run() in exactly this shape)
        return is_array($round) ? $round : null;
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
                    $incident->forceFill(['severity' => $worse ? 'error' : $incident->severity, 'message' => $result['message']]);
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
     * @param  list<string>  $lines
     */
    private function alert(array $lines): void
    {
        $subject = 'Bewaking Avanta: '.count($lines).' '.(count($lines) === 1 ? 'melding' : 'meldingen');
        $email = (string) $this->settings->get(MonitoringSettings::EMAIL);
        $email = $email !== '' ? $email : (string) $this->settings->get('notify_email');
        if ($email !== '') {
            Notification::send((new AnonymousNotifiable)->route('mail', $email), new MonitorAlertNotification($subject, $lines));
        }
        $webhook = (string) $this->settings->get(MonitoringSettings::WEBHOOK_URL);
        if ($webhook !== '') {
            $this->call('webhook', fn () => $this->http->to($webhook)->post($webhook, ['text' => $subject, 'content' => implode("\n", $lines)])->throw());
        }
    }

    /** Calls the heartbeat address while no error incident is open. */
    private function heartbeat(): void
    {
        $url = (string) $this->settings->get(MonitoringSettings::HEARTBEAT_URL);
        if ($url === '' || MonitorIncident::query()->whereNull('closed_at')->where('severity', 'error')->exists()) {
            return;
        }
        $this->call('heartbeat', fn () => $this->http->to($url)->get($url)->throw());
    }

    /**
     * An outgoing call that may fail without stopping the round; the log names the kind of call, never the address.
     */
    private function call(string $kind, callable $request): void
    {
        try {
            $request();
        } catch (PublicUrlRejected $rejected) {
            Log::warning("Bewaking: {$kind} niet aangeroepen. {$rejected->getMessage()}");
        } catch (Throwable $error) {
            Log::warning("Bewaking: {$kind} mislukt (".$error::class.').');
        }
    }
}
