<?php

namespace Tests\Feature\Monitoring;

use App\Domains\Monitoring\AppLogsRule;
use App\Domains\Monitoring\Checks\BackupCheck;
use App\Domains\Monitoring\Checks\DiskCheck;
use App\Domains\Monitoring\Checks\ErrorsCheck;
use App\Domains\Monitoring\Checks\MailCheck;
use App\Domains\Monitoring\Checks\QueueCheck;
use App\Domains\Monitoring\Checks\RetentionCheck;
use App\Domains\Monitoring\Checks\SchedulerCheck;
use App\Domains\Monitoring\Checks\VaultCheck;
use App\Domains\Monitoring\CheckState;
use App\Domains\Retention\RetentionRun;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use App\Support\Net\PublicHttp;
use App\Support\Net\PublicUrlRejected;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Each check of the monitoring on its own, the retention of the log book and the SSRF guard for outgoing calls.
 */
class ChecksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $values
     */
    private function settings(string $group, string $section, array $values): void
    {
        $registry = $this->app->make(SettingsRegistry::class);
        $groupObject = $registry->group($group);
        $target = $groupObject?->section($section);
        $this->assertNotNull($groupObject);
        $this->assertNotNull($target);
        $this->app->make(SettingsService::class)->update($groupObject, $target, $values, null);
    }

    public function test_the_queue_check_sees_a_stopped_worker_and_failed_jobs(): void
    {
        $check = new QueueCheck;
        $this->assertSame(CheckState::Off, $check->run()->state);

        config(['queue.default' => 'database']);
        $this->assertSame(CheckState::Ok, $check->run()->state);
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x']);
        $this->assertSame('1 mislukte taak in de wachtrij (Beheer > Wachtrij).', $check->run()->message);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(20)->getTimestamp(), 'created_at' => now()->subMinutes(20)->getTimestamp()]);
        $this->assertSame(CheckState::Error, $check->run()->state);
    }

    public function test_the_scheduler_check_reads_the_heartbeat(): void
    {
        $check = new SchedulerCheck;
        $this->assertSame(CheckState::Error, $check->run()->state);
        Cache::forever(SchedulerCheck::HEARTBEAT_KEY, now()->subMinutes(11)->getTimestamp());
        $this->assertSame(CheckState::Error, $check->run()->state);
        Cache::forever(SchedulerCheck::HEARTBEAT_KEY, now()->getTimestamp());
        $this->assertSame(CheckState::Ok, $check->run()->state);
    }

    public function test_the_mail_check_warns_without_a_mail_server(): void
    {
        $check = $this->app->make(MailCheck::class);
        $this->assertSame(CheckState::Warn, $check->run()->state);
        $this->settings('e-mail', 'mailserver', ['mail_host' => 'smtp.example.nl', 'mail_from_address' => 'info@example.nl']);
        $this->assertSame(CheckState::Ok, $this->app->make(MailCheck::class)->run()->state);
    }

    public function test_the_backup_check_reads_the_status_of_the_backup_container(): void
    {
        $check = $this->app->make(BackupCheck::class);
        config(['backup.status_dir' => '']);
        $this->assertSame(CheckState::Off, $check->run()->state);

        $directory = sys_get_temp_dir().'/backup-status-'.Str::random(8);
        mkdir($directory);
        config(['backup.status_dir' => $directory]);
        $backup = fn (int $hours, bool $ok = true) => file_put_contents("{$directory}/backup.json", json_encode(['ok' => $ok, 'lastSuccess' => now()->subHours($hours)->toIso8601String()]));
        $test = fn (string $state, int $days = 1) => file_put_contents("{$directory}/restore-test.json", json_encode(['state' => $state, 'finished' => now()->subDays($days)->toIso8601String()]));
        try {
            $this->assertSame(CheckState::Error, $check->run()->state, 'no status at all');
            $backup(2);
            $this->assertSame(CheckState::Warn, $check->run()->state, 'no restore test yet');
            $this->assertStringContainsString('nog geen uitslag van een hersteltest', $check->run()->message);
            $test('geslaagd');
            $this->assertSame(CheckState::Ok, $check->run()->state);
            $test('waarschuwing');
            $this->assertSame(CheckState::Ok, $check->run()->state);
            $test('mislukt');
            $this->assertStringContainsString('hersteltest is mislukt', $check->run()->message);
            $test('geslaagd', 10);
            $this->assertSame(CheckState::Warn, $check->run()->state);
            config(['backup.restore_test_every_days' => 14]);
            $this->assertSame(CheckState::Ok, $check->run()->state, 'the interval of this environment counts');
            $test('geslaagd', 17);
            $this->assertStringContainsString('de test van elke 14 dagen is overgeslagen', $check->run()->message);
            $test('geslaagd');
            $backup(27);
            $this->assertSame(CheckState::Warn, $check->run()->state);
            $backup(20, false);
            $this->assertStringContainsString('laatste poging is mislukt', $check->run()->message);
            $backup(51, false);
            $this->assertSame(CheckState::Error, $check->run()->state);
            file_put_contents("{$directory}/backup.json", 'geen json');
            $this->assertSame(CheckState::Error, $check->run()->state);
        } finally {
            array_map(unlink(...), glob("{$directory}/*") ?: []);
            rmdir($directory);
        }
    }

    public function test_the_vault_check_needs_a_valid_master_key(): void
    {
        config(['vault.key_file' => null]);
        foreach (['' => CheckState::Error, 'te-kort' => CheckState::Error, str_repeat('ab', 32) => CheckState::Ok] as $key => $expected) {
            config(['vault.key' => $key]);
            $this->assertSame($expected, (new VaultCheck)->run()->state);
        }
    }

    public function test_the_disk_check_uses_the_set_minimum(): void
    {
        $settings = $this->app->make(SettingsService::class);
        $disk = fn (?float $free, ?float $total): DiskCheck => new class($settings, $free, $total) extends DiskCheck
        {
            public function __construct(SettingsService $settings, private readonly ?float $free, private readonly ?float $total)
            {
                parent::__construct($settings);
            }

            protected function space(): array
            {
                return [$this->free, $this->total];
            }
        };
        $gigabyte = 1024 ** 3;
        $this->assertSame(CheckState::Ok, $disk(50 * $gigabyte, 100 * $gigabyte)->run()->state);
        $this->assertSame('Weinig ruimte: 15% vrij (15,0 GB van 100,0 GB).', $disk(15 * $gigabyte, 100 * $gigabyte)->run()->message);
        $this->assertSame(CheckState::Error, $disk(5 * $gigabyte, 100 * $gigabyte)->run()->state);
        $this->assertSame(CheckState::Off, $disk(null, null)->run()->state);
        $this->assertNotSame(CheckState::Off, $this->app->make(DiskCheck::class)->run()->state);
    }

    public function test_the_errors_check_counts_the_last_hour(): void
    {
        $this->settings('systeem', 'bewaking', ['monitor_errors_per_hour' => 2]);
        $check = $this->app->make(ErrorsCheck::class);
        foreach ([now()->subMinutes(5), now()->subMinutes(10), now()->subHours(2)] as $moment) {
            DB::table('app_logs')->insert(['id' => (string) Str::uuid(), 'logged_at' => $moment, 'level' => 'error', 'message' => 'x']);
        }
        $this->assertSame('2 fouten in het afgelopen uur (Beheer > Logboek).', $check->run()->message);
        DB::table('app_logs')->where('logged_at', '>=', now()->subMinutes(7))->delete();
        $this->assertSame('1 fout in het afgelopen uur.', $check->run()->message);
        $this->settings('systeem', 'bewaking', ['monitor_errors_per_hour' => 0]);
        $this->assertSame(CheckState::Off, $this->app->make(ErrorsCheck::class)->run()->state);
    }

    public function test_the_retention_check_follows_the_nightly_rounds(): void
    {
        $check = fn (): RetentionCheck => $this->app->make(RetentionCheck::class);
        $this->assertSame(CheckState::Ok, $check()->run()->state);
        // In use for days and still no round: the scheduler does not run.
        DB::table('audit_log')->insert(['id' => (string) Str::uuid(), 'action' => 'auth.login', 'occurred_at' => now()->subDays(3)]);
        $this->assertStringContainsString('nog nooit', $check()->run()->message);
        RetentionRun::create(['trigger' => 'schedule', 'started_at' => now()->subHours(30), 'counts' => []]);
        $this->assertSame(CheckState::Warn, $check()->run()->state);
        RetentionRun::create(['trigger' => 'schedule', 'started_at' => now()->subHour(), 'counts' => [], 'failed' => true]);
        $this->assertStringContainsString('deels mislukt', $check()->run()->message);
        $cutOff = RetentionRun::create(['trigger' => 'schedule', 'started_at' => now()->subMinutes(59), 'counts' => []]);
        $this->assertSame(CheckState::Ok, $check()->run()->state, 'still running');
        $cutOff->update(['started_at' => now()->subMinutes(61)]);
        RetentionRun::query()->whereKeyNot($cutOff->id)->delete();
        $this->assertStringContainsString('niet afgemaakt', $check()->run()->message);
        RetentionRun::create(['trigger' => 'schedule', 'started_at' => now(), 'finished_at' => now(), 'counts' => []]);
        $this->assertSame(CheckState::Ok, $check()->run()->state);
        $this->settings('bewaartermijnen', 'avg', ['retention_enabled' => false]);
        $this->assertSame(CheckState::Warn, $check()->run()->state);
    }

    public function test_the_log_book_and_old_incidents_are_cleaned_up(): void
    {
        $now = CarbonImmutable::now();
        foreach ([$now->subDays(31), $now->subDays(2)] as $moment) {
            DB::table('app_logs')->insert(['id' => (string) Str::uuid(), 'logged_at' => $moment, 'level' => 'warning', 'message' => 'x']);
        }
        foreach ([[$now->subMonths(13), $now->subMonths(13)], [$now->subMonths(13), null], [$now->subDays(3), $now->subDays(2)]] as [$opened, $closed]) {
            DB::table('monitor_incidents')->insert(['id' => (string) Str::uuid(), 'check_key' => (string) Str::uuid(), 'severity' => 'warn', 'message' => 'x', 'opened_at' => $opened, 'closed_at' => $closed]);
        }
        $rule = $this->app->make(AppLogsRule::class);
        $this->assertSame(2, $rule->count($now));
        $this->assertSame(2, $rule->purge($now));
        $this->assertSame(1, DB::table('app_logs')->count());
        $this->assertSame(2, DB::table('monitor_incidents')->count());
    }

    public function test_public_http_allows_only_public_https_addresses(): void
    {
        $http = $this->app->make(PublicHttp::class);
        $this->assertSame('93.184.216.34', $http->publicAddress('93.184.216.34'));
        $this->assertSame('[2606:4700::1]', $http->publicAddress('2606:4700::1'));
        $http->to('https://93.184.216.34:8443/pad');
        foreach (['http://93.184.216.34/', 'https://127.0.0.1/', 'https://[::1]/', 'https://192.168.0.4/', 'ftp://x/', 'https://a:b@93.184.216.34/', 'geen url'] as $url) {
            try {
                $http->to($url);
                $this->fail("{$url} must be refused");
            } catch (PublicUrlRejected) {
                $this->addToAssertionCount(1);
            }
        }
        $unresolvable = new class($this->app->make(Factory::class)) extends PublicHttp
        {
            protected function resolve(string $host): array
            {
                return [];
            }
        };
        $this->expectException(PublicUrlRejected::class);
        $unresolvable->to('https://bestaat-niet.example/');
    }

    public function test_local_development_may_call_private_addresses(): void
    {
        config(['services.public_http.allow_private' => true]);
        $this->app->make(PublicHttp::class)->to('https://127.0.0.1/');
        $this->addToAssertionCount(1);
    }
}
