<?php

namespace Tests\Feature\Retention;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Retention\ExpiredAccountLinksRule;
use App\Domains\Retention\RetentionPartlyFailed;
use App\Domains\Retention\RetentionRule;
use App\Domains\Retention\RetentionRules;
use App\Domains\Retention\RetentionRun;
use App\Domains\Retention\RetentionRunner;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * Retention rounds: the built-in rules, the preview, the nightly command with its switch, rounds by hand over the API
 * and the bookkeeping of rounds.
 */
class RetentionTest extends TestCase
{
    use RefreshDatabase;

    /** The rules for persons, bookings and traveller accounts (PersonalDataRetentionTest): nothing to do here. */
    private const PERSONAL_RULES = ['persons_special' => 0, 'persons_inactive' => 0, 'persons_erased' => 0, 'bookings_expired' => 0,
        'bookings_cancelled' => 0, 'traveller_accounts' => 0];

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function administrator(): User
    {
        return User::factory()->role(Role::Administrator)->create();
    }

    /** One expired and one current row for every built-in rule. */
    private function seedExpiredAndCurrent(): void
    {
        $now = CarbonImmutable::now();
        foreach ([$now->subMinutes(config()->integer('session.lifetime') + 5), $now->subMinutes(5)] as $index => $moment) {
            DB::table('sessions')->insert(['id' => "sessie-{$index}", 'payload' => '', 'last_activity' => $moment->getTimestamp()]);
        }
        DB::table('password_reset_tokens')->insert([
            ['email' => 'oud@example.org', 'token' => 'x', 'created_at' => $now->subHours(73)],
            ['email' => 'herstel@example.org', 'token' => 'y', 'created_at' => $now->subMinutes(50)],
        ]);
        DB::table('invite_tokens')->insert([
            ['email' => 'oud@example.org', 'token' => 'x', 'created_at' => $now->subHours(73)],
            // An invitation of two days old is still valid (72 hours), although a reset link expires after 60 minutes.
            ['email' => 'uitnodiging@example.org', 'token' => 'y', 'created_at' => $now->subHours(48)],
        ]);
        foreach ([$now->subDays(31), $now->subDays(2)] as $moment) {
            DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $moment]);
        }
    }

    public function test_a_round_removes_only_what_is_past_its_term_and_records_the_counts(): void
    {
        $this->seedExpiredAndCurrent();

        $run = $this->app->make(RetentionRunner::class)->run(RetentionRun::TRIGGER_SCHEDULE);

        $this->assertEqualsCanonicalizing(['sessions' => 1, 'account_links' => 2, 'audit_log' => 0, 'failed_jobs' => 1, 'app_logs' => 0, 'contact_messages' => 0] + self::PERSONAL_RULES, $run->counts);
        $this->assertFalse($run->failed);
        $this->assertNotNull($run->finished_at);
        $this->assertSame(['sessie-1'], DB::table('sessions')->pluck('id')->all());
        $this->assertSame(['herstel@example.org'], DB::table('password_reset_tokens')->pluck('email')->all());
        $this->assertSame(['uitnodiging@example.org'], DB::table('invite_tokens')->pluck('email')->all());
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_the_preview_matches_what_a_round_removes(): void
    {
        $this->seedExpiredAndCurrent();
        $preview = collect($this->app->make(RetentionRunner::class)->preview())->pluck('count', 'key')->all();
        $this->assertEqualsCanonicalizing(['sessions' => 1, 'account_links' => 2, 'audit_log' => 0, 'failed_jobs' => 1, 'app_logs' => 0, 'contact_messages' => 0] + self::PERSONAL_RULES, $preview);
    }

    public function test_a_failing_rule_marks_the_round_and_the_others_still_run(): void
    {
        $this->seedExpiredAndCurrent();
        $this->app->make(RetentionRules::class)->add(new class implements RetentionRule
        {
            public function key(): string
            {
                return 'kapot';
            }

            public function label(): string
            {
                return 'Kapot';
            }

            public function count(CarbonImmutable $now): int
            {
                return 0;
            }

            public function purge(CarbonImmutable $now): int
            {
                throw new RuntimeException('mislukt');
            }

            public function alwaysRuns(): bool
            {
                return true;
            }
        });

        $run = $this->app->make(RetentionRunner::class)->run(RetentionRun::TRIGGER_SCHEDULE);
        $this->assertTrue($run->failed);
        $this->assertSame(1, $run->counts['failed_jobs']);
        $this->assertArrayNotHasKey('kapot', $run->counts);
    }

    public function test_a_partly_failed_rule_keeps_its_count_and_marks_the_round(): void
    {
        $this->app->make(RetentionRules::class)->add(new class implements RetentionRule
        {
            public function key(): string
            {
                return 'deels';
            }

            public function label(): string
            {
                return 'Deels';
            }

            public function count(CarbonImmutable $now): int
            {
                return 4;
            }

            public function purge(CarbonImmutable $now): int
            {
                throw new RetentionPartlyFailed(3, 1);
            }

            public function alwaysRuns(): bool
            {
                return false;
            }
        });

        $run = $this->app->make(RetentionRunner::class)->run(RetentionRun::TRIGGER_SCHEDULE);
        $this->assertTrue($run->failed);
        $this->assertSame(3, $run->counts['deels']);
    }

    public function test_a_rule_key_is_registered_once(): void
    {
        $this->expectException(LogicException::class);
        $this->app->make(RetentionRules::class)->add(new ExpiredAccountLinksRule);
    }

    public function test_only_one_round_runs_at_a_time(): void
    {
        $lock = Cache::lock('retention:run', 60);
        $this->assertTrue($lock->get());
        $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)->postJson('/api/bewaartermijnen/opschonen')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Er loopt al een opschoonronde. Probeer het over een paar minuten opnieuw.');
        $this->command('retention:run')->assertSuccessful();
        $lock->release();
        $this->assertSame(0, RetentionRun::query()->count());
    }

    public function test_the_nightly_command_respects_the_switch(): void
    {
        $this->seedExpiredAndCurrent();
        $settings = $this->app->make(SettingsService::class);
        $group = $this->app->make(SettingsRegistry::class)->group('bewaartermijnen');
        $this->assertNotNull($group);
        $section = $group->section('avg');
        $this->assertNotNull($section);
        $settings->update($group, $section, ['retention_enabled' => false], null);
        $paused = new class implements RetentionRule
        {
            public int $purged = 0;

            public function key(): string
            {
                return 'persoonsgegevens';
            }

            public function label(): string
            {
                return 'Persoonsgegevens';
            }

            public function count(CarbonImmutable $now): int
            {
                return 1;
            }

            public function purge(CarbonImmutable $now): int
            {
                return ++$this->purged;
            }

            public function alwaysRuns(): bool
            {
                return false;
            }
        };
        $this->app->make(RetentionRules::class)->add($paused);

        // Switched off: the fixed technical rules still run, the rule with a term from the settings waits.
        $this->command('retention:run', ['--if-enabled' => true])->assertSuccessful();
        $run = RetentionRun::query()->sole();
        $this->assertSame(1, $run->counts['failed_jobs']);
        $this->assertArrayNotHasKey('persoonsgegevens', $run->counts);
        $this->assertSame(0, $paused->purged);

        // Without --if-enabled (and by hand) everything runs.
        $this->command('retention:run')->assertSuccessful();
        $this->assertSame(1, $paused->purged);
        $this->assertSame(2, RetentionRun::query()->count());
    }

    public function test_the_round_is_scheduled_nightly_and_only_if_enabled(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'retention:run'));
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('--if-enabled', (string) $event->command);
        $this->assertSame('15 3 * * *', $event->expression);
        $this->assertSame('Europe/Amsterdam', $event->timezone);
    }

    public function test_the_screen_needs_a_session_and_the_right_systeem(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/bewaartermijnen')->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->postJson('/api/bewaartermijnen/opschonen')->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/bewaartermijnen')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/bewaartermijnen/opschonen')->assertForbidden();
        $this->assertSame(0, RetentionRun::query()->count());
    }

    public function test_a_round_by_hand_shows_up_with_audit_and_counts_only(): void
    {
        $this->seedExpiredAndCurrent();
        $admin = $this->administrator();

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/bewaartermijnen')
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('rules.0', ['key' => 'sessions', 'label' => 'Verlopen sessies (met IP-adres en browser)', 'count' => 1])
            ->assertJsonCount(0, 'runs');

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/bewaartermijnen/opschonen')
            ->assertOk()
            ->assertJsonPath('run.trigger', 'manual')
            ->assertJsonPath('run.total', 4)
            ->assertJsonPath('run.failed', false)
            ->assertJsonFragment(['key' => 'failed_jobs', 'label' => 'Mislukte taken ouder dan 30 dagen', 'count' => 1]);

        $run = RetentionRun::query()->sole();
        $this->assertSame($admin->id, $run->actor_id);
        $entry = AuditEntry::query()->where('action', 'retention.run')->sole();
        $this->assertSame(['total' => 4, 'failed' => false], $entry->metadata);
        $this->assertSame($run->id, $entry->subject_id);
        $this->assertSame($run->id, AuditEntry::query()->where('action', 'retention.started')->sole()->subject_id);

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/bewaartermijnen')
            ->assertJsonCount(1, 'runs')
            ->assertJsonPath('rules.0.count', 0);
    }

    public function test_only_the_newest_rounds_are_kept(): void
    {
        $start = CarbonImmutable::now()->subDays(200);
        for ($day = 0; $day < RetentionRunner::KEEP_RUNS + 5; $day++) {
            RetentionRun::create(['trigger' => 'schedule', 'started_at' => $start->addDays($day), 'counts' => []]);
        }
        $this->app->make(RetentionRunner::class)->run(RetentionRun::TRIGGER_SCHEDULE);
        $this->assertSame(RetentionRunner::KEEP_RUNS, RetentionRun::query()->count());
        $this->assertSame(0, RetentionRun::query()->where('started_at', '<', $start->addDays(6))->count());
    }

    public function test_hand_rounds_are_throttled(): void
    {
        $admin = $this->administrator();
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/bewaartermijnen/opschonen')->assertOk();
        }
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/bewaartermijnen/opschonen')->assertTooManyRequests();
    }

    /**
     * @param  array<string, bool>  $parameters
     */
    private function command(string $name, array $parameters = []): PendingCommand
    {
        $command = $this->artisan($name, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
