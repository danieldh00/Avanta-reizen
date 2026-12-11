<?php

namespace Tests\Feature\Audit;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * The audit log is append-only: the database itself refuses UPDATE, DELETE and TRUNCATE.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_stores_actor_subject_ip_and_metadata(): void
    {
        $user = User::factory()->create();

        $entry = app(AuditLog::class)->record('test.action', $user->id, $user, ['reason' => 'x']);

        $fresh = AuditEntry::query()->findOrFail($entry->id);
        $this->assertSame('test.action', $fresh->action);
        $this->assertSame($user->id, $fresh->actor_id);
        $this->assertSame($user->getMorphClass(), $fresh->subject_type);
        $this->assertSame($user->id, $fresh->subject_id);
        $this->assertSame('127.0.0.0', $fresh->ip);
        $this->assertSame(['reason' => 'x'], $fresh->metadata);
        $this->assertLessThanOrEqual(now()->addSecond()->getTimestamp(), $fresh->occurred_at->getTimestamp());
    }

    public function test_ip_addresses_are_stored_shortened(): void
    {
        $this->app->instance('request', Request::create('/', 'GET', server: ['REMOTE_ADDR' => '203.0.113.77']));
        $this->assertSame('203.0.113.0', app(AuditLog::class)->record('a')->ip);

        $this->app->instance('request', Request::create('/', 'GET', server: ['REMOTE_ADDR' => '2001:db8:85a3:8d3:1319:8a2e:370:7348']));
        $this->assertSame('2001:db8:85a3::', app(AuditLog::class)->record('b')->ip);
    }

    public function test_an_entry_cannot_be_updated(): void
    {
        $entry = app(AuditLog::class)->record('test.action');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('append-only');
        DB::table('audit_log')->where('id', $entry->id)->update(['action' => 'changed']);
    }

    public function test_an_entry_cannot_be_deleted(): void
    {
        $entry = app(AuditLog::class)->record('test.action');

        $this->expectException(QueryException::class);
        DB::table('audit_log')->where('id', $entry->id)->delete();
    }

    public function test_the_table_cannot_be_truncated(): void
    {
        $this->expectException(QueryException::class);
        DB::statement('TRUNCATE audit_log');
    }

    public function test_purge_removes_only_entries_past_the_retention_period(): void
    {
        $old = $this->entryAt(now()->subMonths(AuditLog::RETENTION_MONTHS)->subDay());
        $recent = $this->entryAt(now()->subMonths(AuditLog::RETENTION_MONTHS)->addDay());

        $this->assertSame(1, app(AuditLog::class)->purgeExpired());

        $this->assertFalse(DB::table('audit_log')->where('id', $old)->exists());
        $this->assertTrue(DB::table('audit_log')->where('id', $recent)->exists());
    }

    public function test_the_purge_setting_does_not_allow_deleting_recent_entries(): void
    {
        $entry = app(AuditLog::class)->record('test.action');

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($entry): void {
            DB::statement("SELECT set_config('avanta.audit_purge', 'on', true)");
            DB::table('audit_log')->where('id', $entry->id)->delete();
        });
    }

    public function test_old_entries_cannot_be_deleted_without_the_purge_setting(): void
    {
        $old = $this->entryAt(now()->subMonths(AuditLog::RETENTION_MONTHS + 1));

        $this->expectException(QueryException::class);
        DB::table('audit_log')->where('id', $old)->delete();
    }

    public function test_the_purge_command_reports_the_number_removed(): void
    {
        $this->entryAt(now()->subMonths(AuditLog::RETENTION_MONTHS + 2));

        $command = $this->artisan('audit:purge');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutput('Verwijderd: 1')->assertSuccessful();
    }

    public function test_a_user_with_audit_entries_can_still_be_deleted(): void
    {
        $user = User::factory()->create();
        $entry = app(AuditLog::class)->record('test.action', $user->id, $user);

        $user->delete();

        $this->assertSame($user->id, AuditEntry::query()->findOrFail($entry->id)->actor_id);
    }

    private function entryAt(\DateTimeInterface $moment): string
    {
        $id = (string) Str::uuid();
        DB::table('audit_log')->insert(['id' => $id, 'occurred_at' => $moment, 'action' => 'test.old']);

        return $id;
    }
}
