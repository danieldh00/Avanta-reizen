<?php

namespace Tests\Feature\Monitoring;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorAlertNotification;
use App\Domains\Monitoring\MonitorCheck;
use App\Domains\Monitoring\MonitorChecks;
use App\Domains\Monitoring\MonitorIncident;
use App\Domains\Monitoring\MonitorRunner;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * Rounds of the monitoring: incidents open, worsen, remind and close; one alert per round by mail and webhook; the
 * heartbeat only without an open error; the screen and its rights.
 */
class MonitorTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const WEBHOOK = 'https://93.184.216.34/hook';

    private const HEARTBEAT = 'https://93.184.216.34/ping';

    private CheckResult $result;

    protected function setUp(): void
    {
        parent::setUp();
        $this->result = CheckResult::ok('Alles goed.');
        $test = $this;
        $this->app->instance(MonitorChecks::class, (new MonitorChecks)->add(new class($test) implements MonitorCheck
        {
            public function __construct(private readonly MonitorTest $test) {}

            public function key(): string
            {
                return 'proef';
            }

            public function label(): string
            {
                return 'Proefcontrole';
            }

            public function run(): CheckResult
            {
                return $this->test->currentResult();
            }
        }));
        Notification::fake();
        Http::fake();
        $this->settings('mailserver', ['mail_host' => 'smtp.example.nl', 'mail_from_address' => 'info@example.nl'], 'e-mail');
    }

    public function currentResult(): CheckResult
    {
        return $this->result;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function settings(string $section, array $values, string $group = 'systeem'): void
    {
        $registry = $this->app->make(SettingsRegistry::class);
        $target = $registry->group($group)?->section($section);
        $this->assertNotNull($target);
        $groupObject = $registry->group($group);
        $this->assertNotNull($groupObject);
        $this->app->make(SettingsService::class)->update($groupObject, $target, $values, null);
    }

    private function round(): void
    {
        $this->app->make(MonitorRunner::class)->run();
    }

    public function test_a_problem_opens_one_incident_alerts_once_and_closing_alerts_again(): void
    {
        $this->settings('bewaking', ['monitor_email' => 'beheer@example.org', 'monitor_webhook_url' => self::WEBHOOK, 'monitor_heartbeat_url' => self::HEARTBEAT]);

        $this->result = CheckResult::warn('Iets klopt niet.');
        $this->round();
        $this->round();
        $this->assertSame(1, MonitorIncident::query()->count());
        Notification::assertSentTimes(MonitorAlertNotification::class, 1);
        Notification::assertSentTo(new AnonymousNotifiable, MonitorAlertNotification::class, function (MonitorAlertNotification $alert, array $channels, AnonymousNotifiable $notifiable): bool {
            return $notifiable->routes['mail'] === 'beheer@example.org' && $alert->lines === ['Waarschuwing: Proefcontrole. Iets klopt niet.'];
        });
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::WEBHOOK && $request['text'] === 'Bewaking Avanta: 1 melding');
        // A warning is no reason to stop the heartbeat.
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::HEARTBEAT);

        $this->result = CheckResult::ok('Weer goed.');
        $this->round();
        $this->assertNotNull(MonitorIncident::query()->sole()->closed_at);
        Notification::assertSentTimes(MonitorAlertNotification::class, 2);
    }

    public function test_a_round_takes_the_round_lock_before_reading_open_incidents(): void
    {
        // A row lock does not cover an incident that does not exist yet; the advisory lock keeps a manual round and
        // the planner from both opening one (unique index monitor_incidents_one_open_per_check).
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->result = CheckResult::warn('Iets klopt niet.');
        $this->round();

        $lock = array_search('SELECT pg_advisory_xact_lock(hashtext(?))', $queries, true);
        $read = array_key_first(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "monitor_incidents"')));
        $this->assertIsInt($lock);
        $this->assertIsInt($read);
        $this->assertLessThan($read, $lock);
        $this->assertSame(1, MonitorIncident::query()->count());
    }

    public function test_an_error_stops_the_heartbeat_and_a_worse_state_alerts(): void
    {
        $this->settings('bewaking', ['monitor_heartbeat_url' => self::HEARTBEAT]);
        $this->settings('meldingen', ['notify_email' => 'kantoor@example.org'], 'e-mail');

        $this->result = CheckResult::warn('Een beetje.');
        $this->round();
        $this->result = CheckResult::error('Nu echt.');
        $this->round();

        $incident = MonitorIncident::query()->sole();
        $this->assertSame('error', $incident->severity);
        $this->assertSame('Nu echt.', $incident->message);
        Notification::assertSentTimes(MonitorAlertNotification::class, 2);
        Notification::assertSentTo(new AnonymousNotifiable, MonitorAlertNotification::class, fn ($alert, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'kantoor@example.org');
        Http::assertSentCount(1);
    }

    public function test_an_error_that_becomes_a_warning_is_a_warning_and_the_heartbeat_returns(): void
    {
        $this->settings('bewaking', ['monitor_heartbeat_url' => self::HEARTBEAT, 'monitor_email' => 'beheer@example.org']);
        $this->result = CheckResult::error('Kapot.');
        $this->round();
        Http::assertNothingSent();

        $this->result = CheckResult::warn('Nog een mislukte taak.');
        $this->round();
        $this->assertSame('warn', MonitorIncident::query()->sole()->severity);
        Http::assertSentCount(1);
        // Less serious is no news: only the first alert.
        Notification::assertSentTimes(MonitorAlertNotification::class, 1);
    }

    public function test_the_alert_does_not_go_through_the_queue_and_a_failing_mail_server_does_not_stop_the_round(): void
    {
        $this->settings('bewaking', ['monitor_email' => 'beheer@example.org', 'monitor_webhook_url' => self::WEBHOOK]);
        Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('geen verbinding'));
        $this->result = CheckResult::error('Worker staat stil.');
        $this->round();
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::WEBHOOK);
        $this->assertSame(1, MonitorIncident::query()->count());
    }

    public function test_an_alert_that_did_not_get_through_is_sent_again_in_the_next_round(): void
    {
        $this->settings('bewaking', ['monitor_email' => 'beheer@example.org', 'monitor_webhook_url' => self::WEBHOOK]);
        $this->settings('mailserver', ['mail_host' => ''], 'e-mail');
        $this->result = CheckResult::error('Schijf vol.');
        $this->round();
        Notification::assertNothingSent();
        Http::assertSentCount(1);

        // The mail server is back: the problem and its solution arrive together, the webhook gets only what is new.
        $this->settings('mailserver', ['mail_host' => 'smtp.example.org'], 'e-mail');
        $this->result = CheckResult::ok('Goed.');
        $this->round();
        Notification::assertSentOnDemand(MonitorAlertNotification::class, fn (MonitorAlertNotification $alert): bool => $alert->lines === ['Probleem: Proefcontrole. Schijf vol.', 'Opgelost: Proefcontrole.']);
        Http::assertSentCount(2);
        $this->round();
        Notification::assertSentTimes(MonitorAlertNotification::class, 1);
    }

    public function test_a_second_round_during_a_failing_attempt_loses_and_doubles_nothing(): void
    {
        $this->assertSame([
            ['Probleem: Proefcontrole. Schijf vol.'],
            ['Probleem: Proefcontrole. Schijf vol.', 'Opgelost: Proefcontrole.'],
        ], $this->attemptsWithASecondRoundDuringTheFirst(fails: true));
    }

    public function test_a_second_round_during_a_successful_attempt_keeps_its_own_news(): void
    {
        $this->assertSame([
            ['Probleem: Proefcontrole. Schijf vol.'],
            ['Opgelost: Proefcontrole.'],
        ], $this->attemptsWithASecondRoundDuringTheFirst(fails: false));
    }

    /**
     * While the first mail is being sent, someone starts a round by hand that has news of its own.
     *
     * @return list<list<string>> the lines per attempt to send a mail
     */
    private function attemptsWithASecondRoundDuringTheFirst(bool $fails): array
    {
        $this->settings('bewaking', ['monitor_email' => 'beheer@example.org']);
        $attempts = [];
        Notification::shouldReceive('sendNow')->andReturnUsing(function (AnonymousNotifiable $notifiable, MonitorAlertNotification $alert) use (&$attempts, $fails): void {
            $attempts[] = $alert->lines;
            if (count($attempts) > 1) {
                return;
            }
            $this->result = CheckResult::ok('Goed.');
            $this->round();
            if ($fails) {
                throw new RuntimeException('geen verbinding');
            }
        });
        $this->result = CheckResult::error('Schijf vol.');
        $this->round();
        $this->round();
        $this->round();

        return $attempts;
    }

    public function test_an_alert_still_arrives_after_a_long_mail_failure_without_reminders(): void
    {
        $this->settings('bewaking', ['monitor_email' => 'beheer@example.org', 'monitor_repeat_hours' => 0]);
        $this->settings('mailserver', ['mail_host' => ''], 'e-mail');
        $this->result = CheckResult::error('Schijf vol.');
        foreach (range(0, 14) as $round) {
            $this->round();
        }
        $this->settings('mailserver', ['mail_host' => 'smtp.example.org'], 'e-mail');
        // After the first hour one attempt per hour: rounds 15 to 23 wait, round 24 sends.
        foreach (range(15, 23) as $round) {
            $this->round();
        }
        Notification::assertNothingSent();
        $this->round();
        $this->round();
        Notification::assertSentTimes(MonitorAlertNotification::class, 1);
    }

    public function test_an_old_round_is_marked_as_outdated(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();
        $this->round();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/systeem')->assertJsonPath('monitoring.outdated', false);
        $this->travel(16)->minutes();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/systeem')->assertJsonPath('monitoring.outdated', true);
    }

    public function test_a_test_alert_goes_to_every_set_channel_and_says_what_failed(): void
    {
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/systeem/testmelding')->assertForbidden();

        $admin = User::factory()->role(Role::Administrator)->create();
        $send = fn () => $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/systeem/testmelding');
        $send()->assertStatus(422)->assertJsonPath('message', 'Er is nog geen kanaal ingesteld: vul onder Instellingen > Systeem een meldadres, webhook of heartbeat in.');

        $this->settings('bewaking', ['monitor_email' => 'beheer@example.org', 'monitor_webhook_url' => self::WEBHOOK]);
        $send()->assertOk()->assertJsonPath('message', 'Testmelding: mail gelukt, webhook gelukt, heartbeat niet ingesteld.');
        Notification::assertSentTimes(MonitorAlertNotification::class, 1);
        $this->assertSame(0, MonitorIncident::query()->count());

        $this->settings('mailserver', ['mail_host' => ''], 'e-mail');
        $send()->assertStatus(422)->assertJsonPath('message', 'Testmelding: mail mislukt, webhook gelukt, heartbeat niet ingesteld. Zie Beheer > Logboek voor de reden.');
        $this->assertSame(3, AuditEntry::query()->where('action', 'monitor.test_alert')->count());
    }

    public function test_an_unusable_webhook_or_heartbeat_address_is_refused_when_saving(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();
        foreach (['http://example.org/hook', 'example.org/hook', 'https://', 'https://naam:geheim@example.org/x', 'https://example.org/met spatie'] as $address) {
            $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
                ->patchJson('/api/instellingen/systeem/bewaking', ['values' => ['monitor_webhook_url' => $address]])
                ->assertStatus(422)->assertJsonValidationErrors(['values.monitor_webhook_url' => 'Vul een volledig https-adres in']);
        }
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/systeem/bewaking', ['values' => ['monitor_webhook_url' => self::WEBHOOK.'?a=1', 'monitor_heartbeat_url' => '']])
            ->assertSuccessful();
    }

    public function test_an_open_incident_is_reminded_after_the_set_hours(): void
    {
        $this->result = CheckResult::warn('Blijft.');
        $this->settings('meldingen', ['notify_email' => 'kantoor@example.org'], 'e-mail');
        $this->round();
        $this->travel(25)->hours();
        $this->round();
        Notification::assertSentTimes(MonitorAlertNotification::class, 2);
        $this->travel(1)->hours();
        $this->round();
        Notification::assertSentTimes(MonitorAlertNotification::class, 2);
    }

    public function test_switched_off_the_round_only_records_the_results(): void
    {
        $this->settings('bewaking', ['monitor_enabled' => false, 'monitor_heartbeat_url' => self::HEARTBEAT]);
        $this->result = CheckResult::error('Kapot.');
        $this->round();
        $this->assertSame(0, MonitorIncident::query()->count());
        Http::assertNothingSent();
        $this->assertSame('error', $this->app->make(MonitorRunner::class)->lastRound()['checks'][0]['state'] ?? null);
    }

    public function test_a_webhook_to_a_private_address_or_without_https_is_never_called(): void
    {
        foreach (['https://10.0.0.8/hook', 'http://93.184.216.34/hook', 'https://gebruiker:geheim@93.184.216.34/hook'] as $url) {
            $this->settings('bewaking', ['monitor_webhook_url' => $url, 'monitor_heartbeat_url' => $url]);
            $this->result = CheckResult::warn("Probleem {$url}");
            $this->round();
            $this->result = CheckResult::ok('Goed.');
            $this->round();
        }
        Http::assertNothingSent();
    }

    public function test_a_check_that_throws_counts_as_an_error(): void
    {
        $this->app->instance(MonitorChecks::class, (new MonitorChecks)->add(new class implements MonitorCheck
        {
            public function key(): string
            {
                return 'stuk';
            }

            public function label(): string
            {
                return 'Stuk';
            }

            public function run(): CheckResult
            {
                throw new RuntimeException('kapot');
            }
        }));
        $this->round();
        $this->assertSame('error', MonitorIncident::query()->sole()->severity);
    }

    public function test_the_rounds_and_heartbeat_are_scheduled(): void
    {
        $events = collect($this->app->make(Schedule::class)->events());
        $monitor = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'monitor:run'));
        $this->assertNotNull($monitor);
        $this->assertSame('*/5 * * * *', $monitor->expression);
        // A lock left behind by a power cut expires within two hours for every task, not after a day.
        foreach ($events->filter(fn (Event $event): bool => $event->withoutOverlapping) as $event) {
            $this->assertLessThanOrEqual(120, $event->expiresAt, (string) $event->command);
        }
        $this->assertNotNull($events->first(fn (Event $event): bool => $event->description === 'monitoring:scheduler-heartbeat'));
    }

    public function test_the_system_screen_needs_the_right_systeem(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/systeem')->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/systeem')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/systeem/bewaking')->assertForbidden();
    }

    public function test_the_system_screen_shows_versions_the_last_round_and_incidents(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/systeem')
            ->assertOk()
            ->assertJsonPath('monitoring', null)
            ->assertJsonPath('php', PHP_VERSION)
            ->assertJsonPath('incidents.open', []);

        $this->result = CheckResult::warn('Let op.');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/systeem/bewaking')
            ->assertOk()
            ->assertJsonPath('monitoring.checks.0', ['key' => 'proef', 'label' => 'Proefcontrole', 'state' => 'warn', 'message' => 'Let op.'])
            ->assertJsonPath('incidents.open.0.check', 'Proefcontrole');
        $this->assertSame(1, AuditEntry::query()->where('action', 'monitor.checked')->count());

        $response = $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/systeem')->assertOk();
        $this->assertIsString($response->json('last_migration'));
        $this->assertIsString($response->json('database'));
    }
}
