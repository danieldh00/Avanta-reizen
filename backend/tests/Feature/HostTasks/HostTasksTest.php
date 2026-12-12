<?php

namespace Tests\Feature\HostTasks;

use App\Domains\Audit\AuditEntry;
use App\Domains\HostTasks\HostTaskList;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * Beheer > Servertaken: the list against the host script, the state from the host and by hand, rights and limits.
 */
class HostTasksTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private string $statusDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statusDir = sys_get_temp_dir().'/avanta-host-status-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->statusDir);
        config(['host-tasks.status_dir' => $this->statusDir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->statusDir);
        parent::tearDown();
    }

    private function administrator(): User
    {
        return User::factory()->role(Role::Administrator)->create();
    }

    /**
     * @return list<string>
     */
    private function configuredIds(): array
    {
        return array_column(app(HostTaskList::class)->definitions(), 'id');
    }

    public function test_every_task_has_a_function_in_the_host_script_and_matches_the_old_app(): void
    {
        $script = (string) file_get_contents(base_path('../deploy/apps01/servertaken.sh'));
        preg_match_all('/^hosttask_([0-9]{3}_[a-z0-9_]+)\(\)/m', $script, $functions);
        $this->assertSame(
            array_map(fn (string $id): string => str_replace('-', '_', $id), $this->configuredIds()),
            $functions[1],
        );

        $oldApp = (string) file_get_contents(base_path('../app/src/system/host-tasks.js'));
        preg_match_all("/id: '([0-9]{3}-[a-z0-9-]+)'/", $oldApp, $oldIds);
        $this->assertSame($oldIds[1], $this->configuredIds());
        foreach ($this->configuredIds() as $id) {
            $this->assertMatchesRegularExpression(HostTaskList::TASK_ID, $id);
        }
        $this->assertStringContainsString('commits/main)', config()->string('host-tasks.command'));
        $this->assertStringEndsWith('TASKS_REF="$REF" bash "$T" openstaand', config()->string('host-tasks.command'));
    }

    public function test_the_list_shows_what_the_host_did_and_what_was_ticked_off_by_hand(): void
    {
        [$first, $second] = $this->configuredIds();
        $total = count($this->configuredIds());
        file_put_contents($this->statusDir.'/host-tasks.json', json_encode([
            'done' => [$first => '2026-12-12T09:00:00+01:00'],
            'checkedAt' => '2026-12-12T09:05:00+01:00',
        ]));
        $admin = $this->administrator();

        $response = $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')
            ->assertOk()
            ->assertJsonPath('pending', $total - 1)
            ->assertJsonPath('checked_at', '2026-12-12T08:05:00Z')
            ->assertJsonPath('tasks.0.done_by', 'server')
            ->assertJsonPath('tasks.0.done_at', '2026-12-12T08:00:00Z')
            ->assertJsonPath('tasks.1.done', false)
            ->assertJsonPath('tasks.1.done_by', null);
        ApiContract::assertMatches($response, 'host-tasks.index');

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson("/api/beheer/servertaken/{$second}", ['done' => true])
            ->assertOk()
            ->assertJsonPath('pending', $total - 2)
            ->assertJsonPath('tasks.1.done_by', 'handmatig');
        $entry = AuditEntry::query()->where('action', 'host_task.done')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame(['task' => $second], $entry->metadata);

        // Ticking off again changes nothing and writes no second entry; opening again does.
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson("/api/beheer/servertaken/{$second}", ['done' => true])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'host_task.done')->count());
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson("/api/beheer/servertaken/{$second}", ['done' => false])
            ->assertOk()
            ->assertJsonPath('pending', $total - 1);
        $this->assertSame(1, AuditEntry::query()->where('action', 'host_task.reopened')->count());
        $this->assertSame('', app(SettingsService::class)->get(HostTaskList::DONE_SETTING));
    }

    public function test_a_missing_broken_or_linked_ledger_counts_as_nothing_done(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')
            ->assertOk()->assertJsonPath('checked_at', null)->assertJsonPath('pending', count($this->configuredIds()));

        file_put_contents($this->statusDir.'/host-tasks.json', '{kapot');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')->assertJsonPath('pending', count($this->configuredIds()));

        file_put_contents($this->statusDir.'/host-tasks.json', json_encode(['done' => [$this->configuredIds()[0] => 'geen tijd'], 'checkedAt' => str_repeat('9', 50)]));
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')
            ->assertJsonPath('pending', count($this->configuredIds()))->assertJsonPath('checked_at', null);

        $elsewhere = $this->statusDir.'/elders.json';
        file_put_contents($elsewhere, json_encode(['done' => [$this->configuredIds()[0] => '2026-12-12T08:00:00Z']]));
        unlink($this->statusDir.'/host-tasks.json');
        symlink($elsewhere, $this->statusDir.'/host-tasks.json');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')->assertJsonPath('pending', count($this->configuredIds()));

        config(['host-tasks.status_dir' => '']);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')->assertJsonPath('pending', count($this->configuredIds()));
    }

    public function test_two_admins_ticking_off_at_the_same_time_keep_both_ticks(): void
    {
        [$first, $second] = $this->configuredIds();
        // Two requests: each with its own settings, both read before either one saves.
        $one = app(HostTaskList::class);
        $one->view();
        app()->forgetScopedInstances();
        $other = app(HostTaskList::class);
        $other->view();

        $this->assertTrue($other->mark($first, true, null));
        $this->assertTrue($one->mark($second, true, null));

        app()->forgetScopedInstances();
        $this->assertSame("{$first},{$second}", app(SettingsService::class)->get(HostTaskList::DONE_SETTING));
    }

    public function test_a_stale_cached_value_does_not_undo_an_earlier_tick(): void
    {
        [$first, $second] = $this->configuredIds();
        app(HostTaskList::class)->mark($first, true, null);
        // A reader that loaded the settings before that save puts the old values back in the shared cache.
        Cache::forever('settings.values', []);
        app()->forgetScopedInstances();

        app(HostTaskList::class)->mark($second, true, null);

        $this->assertSame("{$first},{$second}", app(SettingsService::class)->fresh(HostTaskList::DONE_SETTING));
    }

    public function test_a_change_while_another_one_is_busy_is_refused_with_409(): void
    {
        $lock = Cache::lock(HostTaskList::DONE_SETTING.'.lock', 10);
        $this->assertTrue($lock->get());
        try {
            $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)
                ->patchJson('/api/beheer/servertaken/'.$this->configuredIds()[0], ['done' => true])
                ->assertStatus(409);
        } finally {
            $lock->release();
        }
        $this->assertSame(0, AuditEntry::query()->count());
    }

    public function test_unknown_tasks_and_bad_input_are_refused(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/beheer/servertaken/999-bestaat-niet', ['done' => true])->assertNotFound();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/beheer/servertaken/geen-id', ['done' => true])->assertNotFound();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/beheer/servertaken/'.$this->configuredIds()[0], ['done' => 'misschien'])
            ->assertUnprocessable()->assertJsonValidationErrors(['done']);
        $this->assertSame(0, AuditEntry::query()->count());
    }

    public function test_the_internal_setting_is_not_on_the_settings_screen_and_only_changes_through_its_domain(): void
    {
        $registry = app(SettingsRegistry::class);
        $this->assertTrue($registry->isInternal(HostTaskList::DONE_SETTING));
        foreach ($registry->groups() as $group) {
            foreach ($group->sections as $section) {
                $this->assertNull($section->field(HostTaskList::DONE_SETTING));
            }
        }
        $this->expectException(InvalidArgumentException::class);
        app(SettingsService::class)->updateInternal('contact_phone', '0118 000000', null, 'x');
    }

    public function test_rights_and_the_limit(): void
    {
        $id = $this->configuredIds()[0];
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->patchJson("/api/beheer/servertaken/{$id}", ['done' => true])->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/servertaken')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson("/api/beheer/servertaken/{$id}", ['done' => true])->assertForbidden();

        $admin = $this->administrator();
        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson("/api/beheer/servertaken/{$id}", ['done' => $i % 2 === 0])->assertOk();
        }
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson("/api/beheer/servertaken/{$id}", ['done' => true])->assertTooManyRequests();
    }

    public function test_open_tasks_are_a_line_in_the_go_live_check(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')
            ->assertJsonPath('groups.0.title', 'Server')
            ->assertJsonPath('groups.0.checks.0.detail', 'Er staan '.count($this->configuredIds()).' servertaken open.');
        foreach (array_slice($this->configuredIds(), 0, count($this->configuredIds()) - 1) as $id) {
            app(HostTaskList::class)->mark($id, true, null);
        }
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')
            ->assertJsonPath('groups.0.checks.0.detail', 'Er staat 1 servertaak open.');
        app(HostTaskList::class)->mark(array_slice($this->configuredIds(), -1)[0], true, null);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')
            ->assertJsonPath('groups.0.checks.0.state', 'klaar');
    }
}
